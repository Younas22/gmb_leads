<?php

namespace App\Http\Controllers\AiSalesProfile;

use App\Http\Controllers\Controller;
use App\Models\UserOffer;
use App\Models\UserSalesProfile;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiQuotaExceededException;
use App\Services\SalesProfile\ProfileAiExtractor;
use App\Services\SalesProfile\ProfileDocument;
use App\Services\SalesProfile\ProfileImport;
use App\Services\SalesProfile\ProfileTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * AI Sales Profile as a file:
 *  - export: the whole profile (business, audience, outreach, skills, services, offers) as Word or text;
 *  - upload: our file (read directly, free) or any business document (read by AI, one quota unit);
 *  - preview: what will change, nothing saved yet;
 *  - apply: saves it.
 * The values waiting for confirmation live in the session, tied to the account owner.
 */
class SalesProfileImportController extends Controller
{
    private const SESSION = 'ai_profile_import';
    public const MAX_KB = 5120;

    public function export(Request $request, string $format)
    {
        $owner = $request->user()->getAccountOwner();
        $profile = UserSalesProfile::forOwner($owner);
        $items = UserOffer::ownedBy($owner)->ordered()->get();

        $name = 'AI-Sales-Profile' . (filled($profile->company_name) ? '-' . Str::slug(Str::limit($profile->company_name, 40, '')) : '');
        $lines = ProfileTemplate::lines($profile, $items);

        if ($format === 'docx') {
            return response(ProfileDocument::docx($lines), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'Content-Disposition' => 'attachment; filename="' . $name . '.docx"',
                'Cache-Control' => 'no-store',
            ]);
        }

        return response("\xEF\xBB\xBF" . ProfileTemplate::toText($profile, $items), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $name . '.txt"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function upload(Request $request, ProfileAiExtractor $extractor)
    {
        Gate::authorize('manage-sales-profile');
        $back = redirect()->route('user.ai-profile.index');

        $request->validate([
            'profile_file' => ['required', 'file', 'max:' . self::MAX_KB],
        ], [
            'profile_file.required' => 'Choose a Word (.docx) or text (.txt) file to upload.',
            'profile_file.max' => 'The file is too large (max ' . (self::MAX_KB / 1024) . ' MB).',
        ]);

        $file = $request->file('profile_file');
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if ($ext === 'doc') {
            return $back->with('error', 'Old Word files (.doc) cannot be read. In Word choose File → Save As → Word Document (.docx) and upload that.');
        }
        if (!in_array($ext, ProfileDocument::EXTENSIONS, true)) {
            return $back->with('error', 'Please upload a Word (.docx) or text (.txt) file.');
        }

        try {
            $text = ProfileDocument::toText($file->getRealPath(), $ext);
        } catch (\RuntimeException $e) {
            return $back->with('error', $e->getMessage());
        }

        if (ProfileTemplate::looksLikeTemplate($text)) {
            $mode = ProfileImport::MODE_TEMPLATE;
            $raw = ProfileTemplate::parse($text);
        } else {
            $mode = ProfileImport::MODE_AI;
            try {
                $raw = $extractor->extract($request->user(), $text);
            } catch (AiNotConfiguredException) {
                return $back->with('error', 'This file is not in the AI Sales Profile format, and AI is not set up yet to read other documents. Download the template, fill it in and upload it.');
            } catch (AiQuotaExceededException $e) {
                return $back->with('error', $e->getMessage() . ' You can still upload the filled-in template (that does not use AI).');
            } catch (AiException) {
                return $back->with('error', 'AI could not read this document right now. Please try again in a minute, or fill in the template instead.');
            }
        }

        $clean = ProfileImport::clean($raw, $mode);
        $request->session()->put(self::SESSION, [
            'owner_id' => $request->user()->getAccountOwner()->id,
            'mode' => $mode,
            'file' => Str::limit($file->getClientOriginalName(), 80),
            'clean' => $clean,
        ]);

        return redirect()->route('user.ai-profile.import.preview');
    }

    public function preview(Request $request)
    {
        Gate::authorize('manage-sales-profile');
        $pending = $this->pending($request);
        if (!$pending) {
            return redirect()->route('user.ai-profile.index');
        }

        $owner = $request->user()->getAccountOwner();
        $remove = $request->has('remove') ? $request->boolean('remove') : $pending['mode'] === ProfileImport::MODE_TEMPLATE;
        $plan = ProfileImport::plan($owner, $pending['clean'], $remove);

        return view('user.ai-sales-profile.import-preview', [
            'pending' => $pending,
            'plan' => $plan,
            'remove' => $remove,
            'labels' => ProfileImport::PROFILE_LABELS,
            'languages' => config('ai.languages'),
            'tones' => config('ai.tones'),
            'warnings' => array_values(array_unique(array_merge($pending['clean']['warnings'], $plan['warnings']))),
        ]);
    }

    public function apply(Request $request)
    {
        Gate::authorize('manage-sales-profile');
        $pending = $this->pending($request);
        if (!$pending) {
            return redirect()->route('user.ai-profile.index')->with('error', 'Nothing to import any more. Please upload the file again.');
        }

        try {
            $plan = ProfileImport::apply($request->user()->getAccountOwner(), $request->user(), $pending['clean'], $request->boolean('remove'));
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('user.ai-profile.import.preview')->with('error', $e->getMessage());
        }
        $request->session()->forget(self::SESSION);

        return redirect()->route('user.ai-profile.index')->with('success', $plan['changes'] > 0
            ? 'Your AI Sales Profile was updated from "' . $pending['file'] . '".'
            : 'Nothing changed: the file matches your current profile.');
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(self::SESSION);

        return redirect()->route('user.ai-profile.index');
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION);
        if (!is_array($pending) || ($pending['owner_id'] ?? null) !== $request->user()->getAccountOwner()->id) {
            return null;
        }

        return $pending;
    }
}
