<?php

namespace App\Services\Outreach;

use App\Models\AiEmailDraft;
use App\Models\EmailAuditLog;
use App\Models\EmailFollowUp;
use App\Models\EmailReplyRecord;
use App\Models\EmailSuppression;
use App\Models\LeadFolderSend;
use App\Models\LeadFolderSendItem;
use App\Models\OutboundEmail;
use App\Models\User;
use App\Services\Ai\SalesProfileContext;
use App\Services\EmailTracking\FollowUpDraftService;
use App\Services\Gmail\OutboundEmailService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Follow-up campaign: many follow-up reminders answered in one go. The user reviews and
 * confirms the list once; the emails then go out one per interval through the folder-send
 * runner (FolderSendService::processDue), which checks each reminder again on its turn.
 */
class FollowUpCampaignService
{
    public const SCOPES = ['due' => 'Due now (overdue + today)', 'all' => 'All open follow-ups'];

    /** Not sendable until the AI is done, so the template never goes out by mistake. */
    public const WRITING = 'AI is writing this email';

    public const MESSAGE_TEMPLATE = 'template';
    public const MESSAGES = [
        self::MESSAGE_TEMPLATE => 'Personal: AI / your written email, else template',
        FolderSendService::MESSAGE_CUSTOM => 'One message for everyone',
    ];

    public function __construct(
        private readonly FolderSendService $sends,
        private readonly FollowUpDraftService $drafts,
        private readonly SalesProfileContext $profiles,
    ) {
    }

    /**
     * Open reminders with the email each one would get, and why some cannot be sent.
     * @param list<int>|null $ids only these reminders
     * @return list<array{follow_up: EmailFollowUp, draft: ?AiEmailDraft, subject: string, body: string, recipient: string, ready: bool, reason: ?string}>
     */
    public function plan(User $user, string $scope, string $provider, string $message, ?int $senderId = null, ?array $ids = null): array
    {
        $owner = $user->getAccountOwner();
        $followUps = EmailFollowUp::active($owner)
            ->when($scope === 'due', fn ($q) => $q->where('due_date', '<=', today()->toDateString()))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->with(['lead', 'contact', 'email.draft'])
            ->orderBy('due_date')->orderBy('id')->limit(FolderSendService::MAX_LEADS)->get();
        $waiting = self::waitingIds($owner->id);
        $context = $this->profiles->forUser($user);

        $rows = [];
        $leads = [];
        foreach ($followUps as $f) {
            $recipient = EmailSuppression::normalize((string) ($f->lead?->email ?? $f->contact?->email ?? ''));
            $draft = $f->lead && $message === self::MESSAGE_TEMPLATE ? $this->drafts->draftFor($f) : null;
            $reason = match (true) {
                !$f->lead => 'A contact, not a saved lead',
                !OutboundEmailService::validRecipient($recipient) => $recipient === '' ? 'No email address' : 'Email address is not valid',
                isset($waiting[$f->id]) => 'Already waiting in another follow-up campaign',
                $message === self::MESSAGE_TEMPLATE && $f->ai_status === EmailFollowUp::AI_QUEUED => self::WRITING,
                isset($leads[$f->saved_lead_id]) => 'This lead has an earlier reminder in this list',
                default => self::blockedReason($f)
                    ?? (EmailSuppression::isSuppressed($owner->id, $recipient) ? 'On your do-not-email list' : null)
                    ?? ($draft && OutboundEmail::where('draft_lock', (string) $draft->id)->exists() ? 'Its follow-up email was already sent' : null)
                    ?? ($provider === 'resend' && !$this->sends->resendAllowsRecipient($owner, $senderId, $recipient) ? 'Not an opted-in contact and Resend emails to leads are off' : null),
            };
            if ($reason === null) {
                $leads[$f->saved_lead_id] = true;
            }
            $text = $draft
                ? ['subject' => (string) $draft->subject, 'body' => (string) $draft->body]
                : ($f->lead ? $this->drafts->templateText($f, $context) : ['subject' => '', 'body' => '']);
            $rows[] = ['follow_up' => $f, 'draft' => $draft, 'recipient' => $recipient, 'ready' => $reason === null, 'reason' => $reason] + $text;
        }

        return $rows;
    }

    /**
     * Approve and schedule the chosen reminders, one per interval.
     * @param list<int> $ids
     * @param array{subject: string, body: string}|null $custom one message for everyone (blank subject = "Re: earlier subject")
     * @return ?LeadFolderSend null when any chosen reminder can no longer be sent (review again)
     */
    public function start(User $user, array $ids, string $provider, ?int $senderId, int $intervalMinutes, ?array $custom, ?\DateTimeInterface $startAt = null): ?LeadFolderSend
    {
        $owner = $user->getAccountOwner();

        // One start at a time per account: a double click must not create two campaigns
        return Cache::lock('follow-up-campaign:' . $owner->id, 120)->block(10, function () use ($user, $owner, $ids, $provider, $senderId, $intervalMinutes, $custom, $startAt) {
            $message = $custom ? FolderSendService::MESSAGE_CUSTOM : self::MESSAGE_TEMPLATE;
            $rows = array_values(array_filter($this->plan($user, 'all', $provider, $message, $senderId, $ids), fn ($r) => $r['ready']));
            if ($rows === [] || count($rows) !== count($ids)) {
                return null;
            }
            $first = $startAt ? Carbon::instance($startAt) : now();

            return DB::transaction(function () use ($user, $owner, $rows, $provider, $senderId, $intervalMinutes, $custom, $message, $first, $startAt) {
                $send = LeadFolderSend::create([
                    'owner_user_id' => $owner->id, 'user_id' => $user->id, 'kind' => LeadFolderSend::KIND_FOLLOW_UP,
                    'folder_id' => null, 'folder_name' => 'Follow-up campaign',
                    'provider' => $provider, 'resend_sender_id' => $provider === 'resend' ? $senderId : null,
                    'interval_seconds' => $intervalMinutes * 60, 'status' => LeadFolderSend::RUNNING, 'total' => count($rows),
                    'message' => $message, 'custom_subject' => $custom['subject'] ?? null, 'custom_body' => $custom['body'] ?? null,
                ]);
                foreach ($rows as $slot => $row) {
                    $lead = $row['follow_up']->lead;
                    $draft = $row['draft'];
                    if ($custom) {
                        $subject = $custom['subject'] !== '' ? FolderSendService::personalize($custom['subject'], $lead->name) : $row['subject'];
                        $draft = $this->drafts->customMessage($user, $row['follow_up'], $subject, FolderSendService::personalize($custom['body'], $lead->name));
                    }
                    $draft ??= $this->drafts->template($user, $row['follow_up']);
                    $draft->forceFill(['review_status' => AiEmailDraft::REVIEW_APPROVED, 'approved_at' => now(), 'approved_by_user_id' => $user->id])->save();

                    LeadFolderSendItem::create([
                        'send_id' => $send->id, 'saved_lead_id' => $lead->id, 'draft_id' => $draft->id, 'follow_up_id' => $row['follow_up']->id,
                        'lead_name' => mb_substr((string) $lead->name, 0, 255), 'recipient' => $row['recipient'],
                        'status' => LeadFolderSendItem::PENDING, 'due_at' => $first->copy()->addMinutes($intervalMinutes * $slot),
                    ]);
                }
                EmailAuditLog::record($owner->id, $user->id, 'follow_up_campaign_started', null, [
                    'send_id' => $send->id, 'provider' => $provider, 'ready' => count($rows), 'interval_minutes' => $intervalMinutes,
                    'starts_at' => $startAt ? $first->toIso8601String() : null, 'message' => $message,
                ]);

                return $send;
            });
        });
    }

    /** Why this reminder should not be emailed (any more), or null. Checked at review AND when its turn comes. */
    public static function blockedReason(?EmailFollowUp $followUp): ?string
    {
        if (!$followUp || $followUp->status !== EmailFollowUp::OPEN) {
            return 'This reminder is already closed.';
        }
        // A reply that arrived after the reminder was set: the user should answer it personally.
        // (A reminder set BECAUSE of a reply is newer than that reply, so it is still sent.)
        $replies = EmailReplyRecord::where('owner_user_id', $followUp->owner_user_id)->where('saved_lead_id', $followUp->saved_lead_id);
        if ((clone $replies)->where('created_at', '>', $followUp->created_at)->exists()) {
            return 'This lead replied. Answer them personally.';
        }
        if ($replies->where('reply_status', 'not_interested')->exists()) {
            return 'This lead is not interested.';
        }
        if ($followUp->lead?->isFinished()) {
            return 'This lead is converted, closed or not interested.';
        }
        if ($blocked = EmailFollowUp::blockedAddresses($followUp->owner_user_id, [(string) ($followUp->lead?->email ?? $followUp->contact?->email)])) {
            return reset($blocked);
        }
        if (OutboundEmail::where('owner_user_id', $followUp->owner_user_id)->where('saved_lead_id', $followUp->saved_lead_id)
            ->whereIn('status', [OutboundEmail::STATUS_PENDING, OutboundEmail::STATUS_SENDING])->exists()) {
            return 'Another email to this lead is being sent right now.';
        }

        return null;
    }

    /** @return array<int, int> reminder ids waiting in a running campaign, as keys */
    public static function waitingIds(int $ownerId): array
    {
        return LeadFolderSendItem::whereNotNull('follow_up_id')->where('status', LeadFolderSendItem::PENDING)
            ->whereIn('send_id', LeadFolderSend::where('owner_user_id', $ownerId)->where('status', LeadFolderSend::RUNNING)->select('id'))
            ->pluck('follow_up_id')->flip()->all();
    }
}
