<?php

namespace App\Services\Outreach;

use App\Models\AiEmailDraft;
use App\Models\EmailAuditLog;
use App\Models\EmailSuppression;
use App\Models\LeadFolder;
use App\Models\LeadFolderSend;
use App\Models\LeadFolderSendItem;
use App\Models\MarketingContact;
use App\Models\OutboundEmail;
use App\Models\ResendIntegration;
use App\Models\ResendSender;
use App\Models\User;
use App\Models\UserSalesProfile;
use App\Services\Gmail\OutboundEmailService;
use App\Services\PlanFeatures;
use App\Services\Resend\ResendSendService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Send to a lead folder": each lead in a folder receives ITS OWN AI email draft, one at a
 * time with a pause in between, through Gmail or (when allowed) Resend.
 *
 * The run only schedules; every email still goes through the normal single-send pipeline
 * (OutboundEmailService / ResendSendService::queue) when its turn comes, so all existing
 * checks apply at that moment: do-not-email list, plan limits, footer + unsubscribe link,
 * one email per draft.
 */
class FolderSendService
{
    public const INTERVALS = [1, 2, 3, 5, 10, 15]; // minutes between two emails
    public const MAX_LEADS = 500;

    /** Message modes: each lead's own AI email, or one message the user wrote for the whole folder. */
    public const MESSAGE_AI = 'ai';
    public const MESSAGE_CUSTOM = 'custom';
    public const MESSAGES = [self::MESSAGE_AI => "Each lead's own AI email", self::MESSAGE_CUSTOM => 'One message for everyone'];

    public function __construct(private readonly OutboundEmailService $gmail, private readonly ResendSendService $resend)
    {
    }

    /** Folders of the account, with how many leads have an AI draft ready. */
    public function folders(User $user): Collection
    {
        $owner = $user->getAccountOwner();

        return LeadFolder::where('user_id', $owner->id)->withCount('leads')->orderBy('name')->get()
            ->each(function (LeadFolder $f) use ($owner) {
                $f->ready_count = AiEmailDraft::where('owner_user_id', $owner->id)->where('is_current', true)
                    ->where('generation_status', AiEmailDraft::GENERATION_GENERATED)
                    ->where('review_status', '!=', AiEmailDraft::REVIEW_DISCARDED)
                    ->whereIn('saved_lead_id', DB::table('lead_folder_items')->where('folder_id', $f->id)->select('lead_id'))
                    ->count();
            });
    }

    public function folder(User $user, int $folderId): LeadFolder
    {
        return LeadFolder::where('user_id', $user->getAccountOwner()->id)->findOrFail($folderId);
    }

    /** gmail / resend → label, only what this account can use. */
    public function providers(User $user): array
    {
        $out = [];
        if (PlanFeatures::enabled($user, 'gmail_sending_enabled')) {
            $out['gmail'] = 'Gmail';
        }
        if (PlanFeatures::enabled($user, 'resend_single_sending_enabled') && ResendIntegration::forOwner($user->getAccountOwner())?->isUsable()) {
            $out['resend'] = 'Resend';
        }

        return $out;
    }

    /**
     * "Schedule for later": the time is in the user's own timezone (sent by the browser).
     * @return array{0: ?\Illuminate\Support\Carbon, 1: ?string} start in UTC (null = now), problem
     */
    public static function startTime(array $data): array
    {
        if (($data['start_mode'] ?? 'now') !== 'schedule') {
            return [null, null];
        }
        $startAt = \Illuminate\Support\Carbon::createFromFormat('Y-m-d\TH:i', $data['start_at'], $data['timezone'] ?? config('app.timezone'))->utc();

        return [$startAt, match (true) {
            $startAt->lt(now()->addMinutes(2)) => 'The start time is in the past. Pick a later time or choose "Start now".',
            $startAt->gt(now()->addDays(60)) => 'You can schedule up to 60 days ahead.',
            default => null,
        }];
    }

    /** Problems that stop the whole run for this provider (empty = ready). */
    public function providerProblems(User $user, string $provider, ?int $senderId): array
    {
        $owner = $user->getAccountOwner();
        $profile = UserSalesProfile::where('owner_user_id', $owner->id)->first();
        $problems = [];
        if (!$profile || blank($profile->sender_name) || blank($profile->sender_postal_address)) {
            $problems[] = 'Add your sender name and business postal address in your AI Sales Profile (required in every email).';
        }
        if ($provider === 'gmail') {
            if (!PlanFeatures::enabled($user, 'gmail_sending_enabled')) {
                $problems[] = 'Your plan does not include Gmail sending.';
            }
            if ($this->gmail->account($user)?->status !== 'active') {
                $problems[] = 'Connect your Gmail account first (Email Sending → Gmail).';
            }
        } elseif ($provider === 'resend') {
            $sender = $senderId ? ResendSender::where('owner_user_id', $owner->id)->with('domain.integration')->find($senderId) : null;
            $integration = ResendIntegration::forSender($sender, $owner);
            if (!PlanFeatures::enabled($user, 'resend_single_sending_enabled')) {
                $problems[] = 'Your plan does not include sending through Resend.';
            }
            if (!$integration || !$integration->isUsable()) {
                $problems[] = 'Connect a working Resend account first.';
            }
            if (!$sender || !$sender->canSend()) {
                $problems[] = 'Choose a sender on a verified Resend domain.';
            }
        } else {
            $problems[] = 'Choose Gmail or Resend.';
        }

        return $problems;
    }

    /**
     * Every lead of the folder with its own draft and whether it can be sent.
     * @return list<array{lead: \App\Models\SavedLead, draft: ?AiEmailDraft, recipient: string, ready: bool, reason: ?string, needs_approval: bool}>
     */
    public function plan(User $user, LeadFolder $folder, string $provider, string $message = self::MESSAGE_AI, ?int $senderId = null): array
    {
        $custom = $message === self::MESSAGE_CUSTOM;
        $owner = $user->getAccountOwner();
        $allowedUserIds = $owner->isCompany() ? array_merge([$owner->id], $owner->teamMembers()->pluck('id')->all()) : [$owner->id];
        $leads = $folder->leads()->whereIn('saved_leads.user_id', $allowedUserIds)->orderBy('saved_leads.id')->limit(self::MAX_LEADS)->get();
        $drafts = AiEmailDraft::where('owner_user_id', $owner->id)->where('is_current', true)
            ->whereIn('saved_lead_id', $leads->pluck('id'))->get()->keyBy('saved_lead_id');
        // Lead outreach is allowed per Resend account: use the chosen sender's account
        $integration = ResendIntegration::forSender($senderId ? ResendSender::where('owner_user_id', $owner->id)->with('domain.integration')->find($senderId) : null, $owner);

        $rows = [];
        foreach ($leads as $lead) {
            $draft = $drafts->get($lead->id);
            $recipient = EmailSuppression::normalize((string) ($lead->email ?? ''));
            $reason = match (true) {
                !OutboundEmailService::validRecipient($recipient) => $recipient === '' ? 'No email address' : 'Email address is not valid',
                // One message for everyone: the AI email is not used, so only address checks apply
                $custom && EmailSuppression::isSuppressed($owner->id, $recipient) => 'On your do-not-email list',
                $custom && $provider === 'resend' && !$this->resendAllows($owner, $integration, $recipient) => 'Not an opted-in contact and Resend emails to leads are off',
                $custom => null,
                !$draft => 'No AI email yet (analyse this lead in AI Outreach)',
                $draft->generation_status !== AiEmailDraft::GENERATION_GENERATED => 'AI email could not be written',
                $draft->review_status === AiEmailDraft::REVIEW_DISCARDED => 'You discarded this email',
                OutboundEmail::where('draft_lock', (string) $draft->id)->exists()
                    || OutboundEmail::where('draft_id', $draft->id)->whereIn('status', [OutboundEmail::STATUS_SENT, OutboundEmail::STATUS_PENDING])->exists() => 'Already sent',
                EmailSuppression::isSuppressed($owner->id, $recipient) => 'On your do-not-email list',
                $provider === 'resend' && !$this->resendAllows($owner, $integration, $recipient) => 'Not an opted-in contact and Resend emails to leads are off',
                default => null,
            };
            $rows[] = [
                'lead' => $lead, 'draft' => $custom ? null : $draft, 'recipient' => $recipient, 'ready' => $reason === null, 'reason' => $reason,
                'needs_approval' => !$custom && $reason === null && $draft->review_status !== AiEmailDraft::REVIEW_APPROVED,
            ];
        }

        return $rows;
    }

    /** May this address be emailed through the chosen Resend sender (opted in, or lead outreach is on)? */
    public function resendAllowsRecipient(User $owner, ?int $senderId, string $recipient): bool
    {
        $sender = $senderId ? ResendSender::where('owner_user_id', $owner->id)->with('domain.integration')->find($senderId) : null;

        return $this->resendAllows($owner, ResendIntegration::forSender($sender, $owner), $recipient);
    }

    private function resendAllows(User $owner, ?ResendIntegration $integration, string $recipient): bool
    {
        $contact = MarketingContact::where('owner_user_id', $owner->id)->where('email_hash', MarketingContact::hashFor($recipient))->first();

        return $contact ? $contact->isSendable() : (bool) $integration?->allowsLeadOutreach();
    }

    /**
     * Approve the ready drafts (the user confirmed them) and schedule one email per interval,
     * starting now or at $startAt (a time the user picked).
     */
    public function start(User $user, LeadFolder $folder, string $provider, ?int $senderId, int $intervalMinutes, ?array $custom = null, ?\DateTimeInterface $startAt = null): LeadFolderSend
    {
        $owner = $user->getAccountOwner();
        $rows = $this->plan($user, $folder, $provider, $custom ? self::MESSAGE_CUSTOM : self::MESSAGE_AI, $senderId);
        $first = $startAt ? \Illuminate\Support\Carbon::instance($startAt) : now();

        return DB::transaction(function () use ($user, $owner, $folder, $provider, $senderId, $intervalMinutes, $rows, $custom, $first, $startAt) {
            $send = LeadFolderSend::create([
                'owner_user_id' => $owner->id, 'user_id' => $user->id, 'folder_id' => $folder->id, 'folder_name' => mb_substr($folder->name, 0, 150),
                'provider' => $provider, 'resend_sender_id' => $provider === 'resend' ? $senderId : null,
                'interval_seconds' => $intervalMinutes * 60, 'status' => LeadFolderSend::RUNNING, 'total' => count($rows),
                'message' => $custom ? self::MESSAGE_CUSTOM : self::MESSAGE_AI,
                'custom_subject' => $custom['subject'] ?? null, 'custom_body' => $custom['body'] ?? null,
            ]);

            $slot = 0;
            foreach ($rows as $row) {
                // One message for everyone: a separate, already-approved draft per lead (never the
                // lead's current AI draft), so the normal send pipeline and its checks are reused
                if ($custom && $row['ready']) {
                    $row['draft'] = $this->customDraft($user, $owner, $row['lead'], $custom['subject'], $custom['body']);
                }
                if ($row['ready'] && $row['needs_approval']) {
                    $row['draft']->forceFill(['review_status' => AiEmailDraft::REVIEW_APPROVED, 'approved_at' => now(), 'approved_by_user_id' => $user->id])->save();
                }
                LeadFolderSendItem::create([
                    'send_id' => $send->id, 'saved_lead_id' => $row['lead']->id, 'draft_id' => $row['draft']?->id,
                    'lead_name' => mb_substr((string) $row['lead']->name, 0, 255), 'recipient' => $row['recipient'] ?: null,
                    'status' => $row['ready'] ? LeadFolderSendItem::PENDING : LeadFolderSendItem::SKIPPED,
                    'reason' => $row['reason'],
                    'due_at' => $row['ready'] ? $first->copy()->addMinutes($intervalMinutes * $slot++) : null,
                ]);
            }
            if ($slot === 0) {
                $send->forceFill(['status' => LeadFolderSend::COMPLETED, 'finished_at' => now()])->save();
            }
            EmailAuditLog::record($owner->id, $user->id, 'folder_send_started', null, [
                'send_id' => $send->id, 'folder_id' => $folder->id, 'provider' => $provider, 'ready' => $slot, 'interval_minutes' => $intervalMinutes,
                'starts_at' => $startAt ? $first->toIso8601String() : null,
                'message' => $custom ? self::MESSAGE_CUSTOM : self::MESSAGE_AI,
            ]);

            return $send;
        });
    }

    /** {{business_name}} / {{business_name|fallback}} → the lead's name. */
    public static function personalize(string $text, ?string $businessName): string
    {
        return (string) preg_replace_callback('/\{\{\s*business_name\s*(?:\|([^}]*))?\}\}/i', function ($m) use ($businessName) {
            $name = trim((string) $businessName);

            return $name !== '' ? $name : trim($m[1] ?? '');
        }, $text);
    }

    private function customDraft(User $user, User $owner, \App\Models\SavedLead $lead, string $subject, string $body): AiEmailDraft
    {
        $draft = new AiEmailDraft();
        $draft->forceFill([
            'owner_user_id' => $owner->id,
            'created_by_user_id' => $user->id,
            'saved_lead_id' => $lead->id,
            'subject' => mb_substr(self::personalize($subject, $lead->name), 0, 200),
            'body' => self::personalize($body, $lead->name),
            'generation_status' => AiEmailDraft::GENERATION_GENERATED,
            'review_status' => AiEmailDraft::REVIEW_APPROVED,
            'is_current' => false, // the lead's own AI email stays its current draft
            'personalization_level' => 'generic',
            'model' => 'user-written',
            'prompt_version' => 'folder-custom',
            'user_edited' => true,
            'approved_by_user_id' => $user->id,
            'approved_at' => now(),
        ])->save();
        $draft->setRelation('lead', $lead);

        return $draft;
    }

    public function cancel(User $user, LeadFolderSend $send): int
    {
        $n = $send->items()->where('status', LeadFolderSendItem::PENDING)
            ->update(['status' => LeadFolderSendItem::CANCELLED, 'reason' => 'Stopped by ' . $user->name, 'processed_at' => now(), 'updated_at' => now()]);
        if ($send->status === LeadFolderSend::RUNNING) {
            $send->forceFill(['status' => LeadFolderSend::CANCELLED, 'finished_at' => now()])->save();
        }
        EmailAuditLog::record($send->owner_user_id, $user->id, 'folder_send_cancelled', null, ['send_id' => $send->id, 'stopped' => $n]);

        return $n;
    }

    /**
     * Called every minute: hands at most ONE due email per run to the send pipeline, so
     * emails stay spaced even if the scheduler was late.
     * @return int emails handed over
     */
    public function processDue(): int
    {
        $handled = 0;
        foreach (LeadFolderSend::where('status', LeadFolderSend::RUNNING)->get() as $send) {
            $item = $send->items()->where('status', LeadFolderSendItem::PENDING)->where('due_at', '<=', now())->orderBy('due_at')->orderBy('id')->first();
            if ($item) {
                $this->sendItem($send, $item);
                $handled++;
            }
            if (!$send->items()->where('status', LeadFolderSendItem::PENDING)->exists()) {
                $send->forceFill(['status' => LeadFolderSend::COMPLETED, 'finished_at' => now()])->save();
            }
        }

        return $handled;
    }

    public const READY_REASON = 'Ready now. Use "Start skipped" to send it.';

    /** ai | custom for this run; older runs did not store it, so look at their drafts. */
    public function messageMode(LeadFolderSend $send): string
    {
        if ($send->message) {
            return $send->message;
        }
        $draftIds = $send->items()->whereNotNull('draft_id')->limit(20)->pluck('draft_id');

        return $draftIds->isNotEmpty() && AiEmailDraft::whereIn('id', $draftIds)->where('prompt_version', 'folder-custom')->exists()
            ? self::MESSAGE_CUSTOM : self::MESSAGE_AI;
    }

    /** A "one message for everyone" run from before the message was stored cannot add new leads. */
    public function canAddLeads(LeadFolderSend $send): bool
    {
        return $this->messageMode($send) === self::MESSAGE_AI || filled($send->custom_body);
    }

    /**
     * Bring the run up to date with its folder: leads added to the folder later appear here as
     * skipped, and every skipped lead gets its current reason ("ready now" once it was analysed).
     * Nothing is sent. @return int skipped leads that are ready now
     */
    public function sync(User $user, LeadFolderSend $send): int
    {
        $folder = $send->folder_id ? LeadFolder::where('user_id', $send->owner_user_id)->find($send->folder_id) : null;
        if (!$folder) {
            return 0;
        }
        $mode = $this->messageMode($send);
        $canStart = $this->canAddLeads($send);
        $existing = $send->items()->get()->keyBy('saved_lead_id');
        $ready = 0;
        foreach ($this->plan($user, $folder, $send->provider, $mode, $send->resend_sender_id) as $row) {
            $item = $existing->get($row['lead']->id);
            if ($item && $item->status !== LeadFolderSendItem::SKIPPED) {
                continue; // already sent, waiting, failed or stopped: handled elsewhere
            }
            $isReady = $row['ready'] && $canStart;
            $reason = $row['ready'] ? ($canStart ? self::READY_REASON : 'Your message for this run was not saved, so new leads cannot be added. Start a new folder send.') : $row['reason'];
            $values = [
                'lead_name' => mb_substr((string) $row['lead']->name, 0, 255), 'recipient' => $row['recipient'] ?: null,
                'draft_id' => $row['draft']?->id, 'reason' => mb_substr((string) $reason, 0, 255),
            ];
            if ($item) {
                $item->forceFill($values)->save();
            } else {
                LeadFolderSendItem::insertOrIgnore([array_merge($values, [
                    'send_id' => $send->id, 'saved_lead_id' => $row['lead']->id, 'status' => LeadFolderSendItem::SKIPPED,
                    'created_at' => now(), 'updated_at' => now(),
                ])]);
            }
            $ready += $isReady ? 1 : 0;
        }
        $send->forceFill(['total' => $send->items()->count()])->save();

        return $ready;
    }

    /**
     * Skipped leads that can be sent now join the queue, one per interval after anything waiting.
     * The user confirmed, so their AI emails are approved (as when the run was started).
     */
    public function startSkipped(User $user, LeadFolderSend $send): int
    {
        $this->sync($user, $send);
        if (!$this->canAddLeads($send)) {
            return 0;
        }
        $folder = LeadFolder::where('user_id', $send->owner_user_id)->find($send->folder_id);
        if (!$folder) {
            return 0;
        }
        $owner = $user->getAccountOwner();
        $mode = $this->messageMode($send);
        $rows = collect($this->plan($user, $folder, $send->provider, $mode, $send->resend_sender_id))->filter(fn ($r) => $r['ready'])->keyBy(fn ($r) => $r['lead']->id);

        return DB::transaction(function () use ($user, $owner, $send, $rows, $mode) {
            $items = $send->items()->where('status', LeadFolderSendItem::SKIPPED)->whereIn('saved_lead_id', $rows->keys())->orderBy('id')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                return 0;
            }
            $gap = max(60, (int) $send->interval_seconds);
            $lastWaiting = $send->items()->where('status', LeadFolderSendItem::PENDING)->max('due_at');
            $next = $lastWaiting ? \Illuminate\Support\Carbon::parse($lastWaiting)->addSeconds($gap) : now();
            if ($next->lt(now())) {
                $next = now();
            }
            foreach ($items as $item) {
                $row = $rows->get($item->saved_lead_id);
                $draft = $mode === self::MESSAGE_CUSTOM
                    ? $this->customDraft($user, $owner, $row['lead'], (string) $send->custom_subject, (string) $send->custom_body)
                    : $row['draft'];
                if ($mode !== self::MESSAGE_CUSTOM && $row['needs_approval']) {
                    $draft->forceFill(['review_status' => AiEmailDraft::REVIEW_APPROVED, 'approved_at' => now(), 'approved_by_user_id' => $user->id])->save();
                }
                $item->forceFill([
                    'status' => LeadFolderSendItem::PENDING, 'draft_id' => $draft->id, 'recipient' => $row['recipient'],
                    'due_at' => $next->copy(), 'processed_at' => null, 'reason' => null,
                ])->save();
                $next->addSeconds($gap);
            }
            $send->forceFill(['status' => LeadFolderSend::RUNNING, 'finished_at' => null])->save();
            EmailAuditLog::record($send->owner_user_id, $user->id, 'folder_send_skipped_started', null, ['send_id' => $send->id, 'started' => $items->count()]);

            return $items->count();
        });
    }

    /** True when the only reason is today's sending allowance (Resend per-day or Gmail daily limit). */
    public static function isDailyLimit(array $problems): bool
    {
        if ($problems === []) {
            return false;
        }
        foreach ($problems as $p) {
            if (!str_contains($p, 'per day') && !str_contains($p, "today's sending limit")) {
                return false;
            }
        }

        return true;
    }

    /** Put $item and every later waiting email of the run on tomorrow, keeping the interval. */
    private function postponeToTomorrow(LeadFolderSend $send, LeadFolderSendItem $item): void
    {
        $start = now()->addDay()->startOfDay()->addMinutes(5);
        $gap = max(60, (int) $send->interval_seconds);
        $reason = 'Daily sending limit reached. Rescheduled for tomorrow.';

        // The claim set it to queued with a query, so write the status back the same way
        LeadFolderSendItem::whereKey($item->id)->update(['status' => LeadFolderSendItem::PENDING, 'processed_at' => null, 'updated_at' => now()]);
        $item->refresh();
        // Re-space every waiting email: item first, then the rest in order; never earlier than planned
        $waiting = $send->items()->where('status', LeadFolderSendItem::PENDING)->whereKeyNot($item->id)->orderBy('due_at')->orderBy('id')->get()->prepend($item);
        $next = $start->copy();
        $slot = 0;
        foreach ($waiting as $w) {
            $due = $w->due_at && $w->due_at->gt($next) ? $w->due_at->copy() : $next->copy();
            $w->forceFill(['due_at' => $due, 'reason' => $due->eq($w->due_at) && $w->id !== $item->id ? $w->reason : $reason])->save();
            $next = $due->copy()->addSeconds($gap);
            $slot++;
        }
        EmailAuditLog::record($send->owner_user_id, $send->user_id, 'folder_send_postponed', null, ['send_id' => $send->id, 'moved' => $slot, 'until' => $start->toIso8601String()]);
    }

    /**
     * "Not sent" emails go back in the queue, one per interval after anything still waiting.
     * Each one is checked again when its turn comes (do-not-email, limits, already sent).
     */
    public function retryFailed(User $user, LeadFolderSend $send): int
    {
        return DB::transaction(function () use ($user, $send) {
            $failed = $send->items()->where('status', LeadFolderSendItem::FAILED)->orderBy('due_at')->orderBy('id')->lockForUpdate()->get();
            if ($failed->isEmpty()) {
                return 0;
            }
            $gap = max(60, (int) $send->interval_seconds);
            $lastWaiting = $send->items()->where('status', LeadFolderSendItem::PENDING)->max('due_at');
            $next = $lastWaiting ? \Illuminate\Support\Carbon::parse($lastWaiting)->addSeconds($gap) : now();
            if ($next->lt(now())) {
                $next = now();
            }
            foreach ($failed as $i) {
                $i->forceFill(['status' => LeadFolderSendItem::PENDING, 'due_at' => $next->copy(), 'processed_at' => null, 'reason' => 'Retrying']);
                $i->save();
                $next->addSeconds($gap);
            }
            $send->forceFill(['status' => LeadFolderSend::RUNNING, 'finished_at' => null])->save();
            EmailAuditLog::record($send->owner_user_id, $user->id, 'folder_send_retried', null, ['send_id' => $send->id, 'retried' => $failed->count()]);

            return $failed->count();
        });
    }

    private function sendItem(LeadFolderSend $send, LeadFolderSendItem $item): void
    {
        // Claim first so two workers can never send the same item
        if (!LeadFolderSendItem::whereKey($item->id)->where('status', LeadFolderSendItem::PENDING)->update(['status' => LeadFolderSendItem::QUEUED, 'processed_at' => now(), 'updated_at' => now()])) {
            return;
        }

        // Follow-up campaign: the lead may have replied, or the reminder may be closed, since the start
        if ($item->follow_up_id && ($reason = FollowUpCampaignService::blockedReason($item->followUp))) {
            LeadFolderSendItem::whereKey($item->id)->update(['status' => LeadFolderSendItem::SKIPPED, 'reason' => $reason, 'updated_at' => now()]);

            return;
        }

        $user = User::find($send->user_id);
        $draft = $item->draft_id ? AiEmailDraft::with('lead')->where('owner_user_id', $send->owner_user_id)->find($item->draft_id) : null;
        $problems = [];
        $email = null;
        if (!$user || !$draft || !$item->recipient) {
            $problems[] = 'The user, AI email or address no longer exists.';
        } else {
            try {
                $key = 'folder-' . $send->id . '-' . $item->id;
                if ($send->provider === 'gmail') {
                    $preview = $this->gmail->preview($user, $draft, $item->recipient);
                    $result = $this->gmail->queue($user, $draft, $item->recipient, $key, (bool) ($preview['tracking']['enabled'] ?? false));
                } else {
                    $result = $this->resend->queue($user, $draft, $send->resend_sender_id, $item->recipient, $key);
                }
                $problems = $result['problems'];
                $email = $result['email'];
            } catch (Throwable $e) {
                report($e);
                $problems[] = 'Could not be queued (unexpected error).';
            }
        }

        // Daily plan limit: not a real failure. Move this email and the rest of the run to
        // tomorrow (same spacing) so they go out automatically when the allowance resets.
        if (!$email && self::isDailyLimit($problems)) {
            $this->postponeToTomorrow($send, $item);

            return;
        }

        $item->forceFill($email && $problems === []
            ? ['status' => LeadFolderSendItem::QUEUED, 'outbound_email_id' => $email->id, 'reason' => null]
            : ['status' => LeadFolderSendItem::FAILED, 'reason' => mb_substr(implode(' ', $problems) ?: 'Not sent.', 0, 255)])->save();
    }
}
