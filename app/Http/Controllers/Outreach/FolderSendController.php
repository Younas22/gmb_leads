<?php

namespace App\Http\Controllers\Outreach;

use App\Http\Controllers\Controller;
use App\Models\LeadFolderSend;
use App\Models\LeadFolderSendItem;
use App\Models\ResendIntegration;
use App\Models\ResendSender;
use App\Services\Outreach\FolderSendService;
use App\Services\PlanFeatures;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Campaigns → "Send to a lead folder": review every lead's own AI email, choose Gmail or
 * Resend and the pause between emails, confirm once, then watch the progress.
 */
class FolderSendController extends Controller
{
    public function __construct(private readonly FolderSendService $service)
    {
    }

    public function create(Request $request)
    {
        $user = $request->user();
        $this->authorizeSending($request);
        $data = $request->validate([
            'folder_id' => ['nullable', 'integer'],
            'provider' => ['nullable', Rule::in(array_keys(LeadFolderSend::PROVIDERS))],
            'sender_id' => ['nullable', 'integer'],
            'message' => ['nullable', Rule::in(array_keys(FolderSendService::MESSAGES))],
        ]);
        $message = $data['message'] ?? FolderSendService::MESSAGE_AI;
        $providers = $this->providers($request);
        $provider = $data['provider'] ?? array_key_first($providers) ?? 'gmail';
        $senders = ResendSender::where('owner_user_id', $user->getAccountOwner()->id)->with('domain')->get()->filter(fn ($s) => $s->canSend())->values();
        $senderId = (int) ($data['sender_id'] ?? $senders->first()?->id);
        $folder = !empty($data['folder_id']) ? $this->service->folder($user, (int) $data['folder_id']) : null;
        $rows = $folder ? $this->service->plan($user, $folder, $provider, $message) : [];

        return view('user.campaigns.folder-send', [
            'folders' => $this->service->folders($user),
            'folder' => $folder,
            'rows' => $rows,
            'provider' => $provider,
            'providers' => $providers,
            'senders' => $senders,
            'senderId' => $senderId,
            'problems' => $folder ? $this->service->providerProblems($user, $provider, $senderId) : [],
            'intervals' => FolderSendService::INTERVALS,
            'message' => $message,
            'messages' => FolderSendService::MESSAGES,
            'leadOutreach' => (bool) ResendIntegration::forOwner($user->getAccountOwner())?->allowsLeadOutreach(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->authorizeSending($request);
        $data = $request->validate([
            'folder_id' => ['required', 'integer'],
            'provider' => ['required', Rule::in(array_keys($this->providers($request)))],
            'sender_id' => ['nullable', 'integer'],
            'interval' => ['required', 'integer', Rule::in(FolderSendService::INTERVALS)],
            'expected_ready' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', Rule::in(array_keys(FolderSendService::MESSAGES))],
            'subject' => ['nullable', 'required_if:message,' . FolderSendService::MESSAGE_CUSTOM, 'string', 'max:200'],
            'body' => ['nullable', 'required_if:message,' . FolderSendService::MESSAGE_CUSTOM, 'string', 'max:10000'],
            'confirm' => ['accepted'],
            'start_mode' => ['nullable', Rule::in(['now', 'schedule'])],
            'start_at' => ['nullable', 'required_if:start_mode,schedule', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['nullable', 'timezone:all'],
        ], [
            'start_at.required_if' => 'Pick the date and time to start sending.',
            'start_at.date_format' => 'Pick a valid start date and time.',
            'subject.required_if' => 'Write a subject for your message.',
            'body.required_if' => 'Write the message you want to send to everyone.',
            'confirm.accepted' => 'Confirm that you reviewed these emails and want them approved and sent.',
            'provider.in' => 'This sending method is not available for your account.',
        ]);
        $message = $data['message'] ?? FolderSendService::MESSAGE_AI;
        $custom = $message === FolderSendService::MESSAGE_CUSTOM ? ['subject' => trim($data['subject']), 'body' => trim($data['body'])] : null;
        $folder = $this->service->folder($user, (int) $data['folder_id']);
        // "Schedule": the time is in the user's own timezone (sent by the browser)
        $startAt = null;
        if (($data['start_mode'] ?? 'now') === 'schedule') {
            $startAt = \Illuminate\Support\Carbon::createFromFormat('Y-m-d\TH:i', $data['start_at'], $data['timezone'] ?? config('app.timezone'))->utc();
        }
        $back = redirect()->route('user.folder-sends.create', ['folder_id' => $folder->id, 'provider' => $data['provider'], 'sender_id' => $data['sender_id'] ?? null, 'message' => $message]);

        if ($problems = $this->service->providerProblems($user, $data['provider'], $data['sender_id'] ?? null)) {
            return $back->withErrors(['provider' => implode(' ', $problems)])->withInput();
        }
        if ($startAt && $startAt->lt(now()->addMinutes(2))) {
            return $back->withErrors(['start_at' => 'The start time is in the past. Pick a later time or choose "Start now".'])->withInput();
        }
        if ($startAt && $startAt->gt(now()->addDays(60))) {
            return $back->withErrors(['start_at' => 'You can schedule up to 60 days ahead.'])->withInput();
        }
        $ready = count(array_filter($this->service->plan($user, $folder, $data['provider'], $message), fn ($r) => $r['ready']));
        if ($ready !== (int) $data['expected_ready']) {
            return $back->withErrors(['folder_id' => "The folder changed since you reviewed it ({$data['expected_ready']} → {$ready} ready). Please review again."])->withInput();
        }

        $send = $this->service->start($user, $folder, $data['provider'], isset($data['sender_id']) ? (int) $data['sender_id'] : null, (int) $data['interval'], $custom, $startAt);

        $when = $startAt ? ' starting ' . $startAt->copy()->setTimezone($data['timezone'] ?? config('app.timezone'))->format('M j, Y g:i A') : '';

        return redirect()->route('user.folder-sends.show', $send->id)
            ->with('success', "{$ready} email(s) approved and scheduled{$when}: one every {$data['interval']} minute(s) through " . LeadFolderSend::PROVIDERS[$data['provider']] . '.');
    }

    public function show(Request $request, int $send)
    {
        $model = $this->find($request, $send);
        // Leads added to the folder or analysed since the run started show up here (as skipped)
        $readySkipped = \Illuminate\Support\Facades\Cache::remember("folder-send-sync:{$model->id}", 30, fn () => $this->service->sync($request->user(), $model));

        return view('user.campaigns.folder-send-show', [
            'readySkipped' => $readySkipped,
            'send' => $model,
            'items' => $model->items()->with('email:id,status,delivery_status,error_message')->orderByRaw('due_at IS NULL')->orderBy('due_at')->orderBy('id')->paginate(50),
            'counts' => $model->counts(),
        ]);
    }

    public function cancel(Request $request, int $send)
    {
        $model = $this->find($request, $send);
        $n = $this->service->cancel($request->user(), $model);

        return back()->with('success', "Stopped. {$n} email(s) that had not been sent yet were cancelled.");
    }

    public function retry(Request $request, int $send)
    {
        $this->authorizeSending($request);
        $model = $this->find($request, $send);
        $n = $this->service->retryFailed($request->user(), $model);

        return back()->with('success', $n
            ? "{$n} email(s) that were not sent are back in the queue, one every " . max(1, intdiv((int) $model->interval_seconds, 60)) . ' minute(s). Each is checked again before sending.'
            : 'There are no "Not sent" emails to retry.');
    }

    public function startSkipped(Request $request, int $send)
    {
        $this->authorizeSending($request);
        $model = $this->find($request, $send);
        if ($problems = $this->service->providerProblems($request->user(), $model->provider, $model->resend_sender_id)) {
            return back()->withErrors(['provider' => implode(' ', $problems)]);
        }
        $n = $this->service->startSkipped($request->user(), $model);
        \Illuminate\Support\Facades\Cache::forget("folder-send-sync:{$model->id}");

        return back()->with('success', $n
            ? "{$n} skipped lead(s) approved and added to the queue, one every " . max(1, intdiv((int) $model->interval_seconds, 60)) . ' minute(s).'
            : 'No skipped leads are ready yet. Analyse them in AI Outreach first, then come back.');
    }

    /** gmail / resend → label, only what this account can use. */
    private function providers(Request $request): array
    {
        $user = $request->user();
        $out = [];
        if (PlanFeatures::enabled($user, 'gmail_sending_enabled')) {
            $out['gmail'] = 'Gmail';
        }
        if (PlanFeatures::enabled($user, 'resend_single_sending_enabled') && ResendIntegration::forOwner($user->getAccountOwner())?->isUsable()) {
            $out['resend'] = 'Resend';
        }

        return $out;
    }

    private function authorizeSending(Request $request): void
    {
        abort_if($this->providers($request) === [] && !PlanFeatures::enabled($request->user(), 'gmail_sending_enabled'), 403, 'Your plan does not include email sending.');
    }

    private function find(Request $request, int $id): LeadFolderSend
    {
        return LeadFolderSend::where('owner_user_id', $request->user()->getAccountOwner()->id)->findOrFail($id);
    }
}
