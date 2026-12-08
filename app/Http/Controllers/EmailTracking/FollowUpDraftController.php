<?php

namespace App\Http\Controllers\EmailTracking;

use App\Http\Controllers\Controller;
use App\Models\AiEmailDraft;
use App\Models\EmailFollowUp;
use App\Models\OutboundEmail;
use App\Services\Ai\AiService;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiQuotaExceededException;
use App\Services\Ai\Exceptions\AiException;
use App\Services\EmailTracking\FollowUpDraftService;
use App\Services\Gmail\OutboundEmailService;
use App\Services\PlanFeatures;
use Illuminate\Http\Request;

/**
 * "Send follow-up" for one reminder: write the email (A: with AI, B: from a template),
 * edit and approve it, then send it through the usual Gmail / Resend review screens.
 * Nothing is sent without the user's confirmation; the reminder closes once it is sent.
 */
class FollowUpDraftController extends Controller
{
    public function __construct(private readonly FollowUpDraftService $drafts)
    {
    }

    public function show(Request $request, int $followUp)
    {
        $item = $this->find($request, $followUp);
        $user = $request->user();
        $draft = $this->drafts->draftFor($item);
        $draft?->setRelation('lead', $item->lead);
        $previous = $this->drafts->previousEmail($item);

        $outbound = collect();
        $sendPreview = null;
        $resendPreview = null;
        $resendSenders = collect();
        if ($draft) {
            $outbound = OutboundEmail::where('owner_user_id', $item->owner_user_id)->where('draft_id', $draft->id)->latest('id')->limit(5)->get();
            $approved = $draft->review_status === AiEmailDraft::REVIEW_APPROVED;
            if ($approved && PlanFeatures::enabled($user, 'gmail_sending_enabled')) {
                $sendPreview = app(OutboundEmailService::class)->preview($user, $draft);
            }
            if ($approved && PlanFeatures::enabled($user, 'resend_single_sending_enabled')) {
                $resendPreview = app(\App\Services\Resend\ResendSendService::class)->preview($user, $draft);
                $resendSenders = \App\Services\Resend\ResendDomainService::usableSenders($user->getAccountOwner());
            }
        }

        return view('user.email-follow-ups.compose', [
            'followUp' => $item,
            'draft' => $draft,
            'previous' => $previous,
            'previousBody' => FollowUpDraftService::previousBody($previous),
            'aiReason' => $this->aiUnavailableReason($request),
            'canSend' => PlanFeatures::enabled($user, 'gmail_sending_enabled') || PlanFeatures::enabled($user, 'resend_single_sending_enabled'),
            'outbound' => $outbound,
            'sendPreview' => $sendPreview,
            'resendPreview' => $resendPreview,
            'resendSenders' => $resendSenders,
        ]);
    }

    /** Write (or rewrite) the follow-up email: mode=ai (A) or mode=template (B). */
    public function write(Request $request, int $followUp)
    {
        $data = $request->validate(['mode' => ['required', 'in:ai,template']]);
        $item = $this->find($request, $followUp);
        abort_unless($item->status === EmailFollowUp::OPEN, 404);

        if ($data['mode'] === 'template') {
            $this->drafts->template($request->user(), $item);

            return redirect()->route('user.email-follow-ups.compose', $item->id)->with('success', 'Follow-up email ready from the template. Edit it if you like, then approve and send.');
        }

        if ($reason = $this->aiUnavailableReason($request)) {
            return redirect()->route('user.email-follow-ups.compose', $item->id)->with('error', $reason);
        }

        try {
            $this->drafts->ai($request->user(), $item);
        } catch (AiQuotaExceededException) {
            return redirect()->route('user.email-follow-ups.compose', $item->id)->with('error', 'Your AI email drafts for this month are used up. Use the template instead, or add more AI with an add-on.');
        } catch (AiNotConfiguredException) {
            return redirect()->route('user.email-follow-ups.compose', $item->id)->with('error', 'AI writing is not available right now. Please use the template.');
        } catch (AiException) {
            return redirect()->route('user.email-follow-ups.compose', $item->id)->with('error', 'AI could not write the follow-up this time. Please try again or use the template.');
        }

        return redirect()->route('user.email-follow-ups.compose', $item->id)->with('success', 'AI wrote your follow-up email. Check it, edit if needed, then approve and send.');
    }

    /** Save the text and approve it in one step, so it can be sent. */
    public function save(Request $request, int $followUp)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $item = $this->find($request, $followUp);
        $draft = $this->drafts->draftFor($item);
        abort_unless($draft, 404);

        if (OutboundEmail::where('draft_lock', (string) $draft->id)->exists()) {
            return back()->with('error', 'This follow-up email was already sent.');
        }

        $changed = trim($data['subject']) !== (string) $draft->subject || str_replace("\r\n", "\n", $data['body']) !== (string) $draft->body;
        $draft->fill(['subject' => trim($data['subject']), 'body' => str_replace("\r\n", "\n", $data['body'])]);
        $draft->forceFill([
            'user_edited' => $draft->user_edited || $changed,
            'review_status' => AiEmailDraft::REVIEW_APPROVED,
            'approved_by_user_id' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        return redirect()->route('user.email-follow-ups.compose', $item->id)->with('success', 'Saved and approved. Now choose how to send it below.');
    }

    private function aiUnavailableReason(Request $request): ?string
    {
        if (!PlanFeatures::enabled($request->user(), 'ai_sales_profile_enabled')) {
            return 'AI writing needs the AI Outreach add-on. Use the template, or add AI Outreach on the Subscription page.';
        }
        if (!app(AiService::class)->isAvailable()) {
            return 'AI writing is not available right now. Please use the template.';
        }

        return null;
    }

    private function find(Request $request, int $id): EmailFollowUp
    {
        // Follow-ups for saved leads only (a draft always belongs to a lead)
        return EmailFollowUp::ownedBy($request->user()->getAccountOwner())
            ->whereNotNull('saved_lead_id')
            ->with(['lead', 'email.draft'])
            ->findOrFail($id);
    }
}
