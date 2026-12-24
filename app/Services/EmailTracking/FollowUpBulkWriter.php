<?php

namespace App\Services\EmailTracking;

use App\Jobs\WriteFollowUpWithAi;
use App\Models\AiEmailDraft;
use App\Models\EmailFollowUp;
use App\Models\User;
use App\Services\Ai\AiService;
use App\Services\Ai\Outreach\EmailDraftWriter;

/**
 * Bulk "Write with AI" for follow-up reminders: one background job per reminder on the AI
 * queue. Only drafts are written; the user reviews and sends them from the campaign page.
 */
class FollowUpBulkWriter
{
    public function __construct(private readonly AiService $ai, private readonly FollowUpDraftService $drafts)
    {
    }

    /** AI emails that can still be queued now: monthly quota and the per-account queue cap. */
    public function capacity(User $user): int
    {
        $open = $this->waiting($user);
        $room = max(0, (int) config('ai.analysis.max_open_items', 100) - $open);
        $remaining = $this->ai->quota()->remaining($user, EmailDraftWriter::FEATURE);

        return $remaining === null ? $room : min($room, max(0, $remaining - $open));
    }

    public function waiting(User $user): int
    {
        return EmailFollowUp::ownedBy($user->getAccountOwner())->open()->where('ai_status', EmailFollowUp::AI_QUEUED)->count();
    }

    /** Emails the user edited, or that AI already wrote, are kept (no second AI charge). */
    public static function needsWriting(?AiEmailDraft $draft): bool
    {
        return !$draft || ($draft->prompt_version === FollowUpDraftService::VERSION_TEMPLATE && !$draft->user_edited);
    }

    /**
     * @param list<EmailFollowUp> $followUps reminders that can be sent
     * @return array{queued: int, kept: int, left: int} left = did not fit in the allowance
     */
    public function queue(User $user, array $followUps): array
    {
        $capacity = $this->capacity($user);
        $out = ['queued' => 0, 'kept' => 0, 'left' => 0];
        foreach ($followUps as $f) {
            if (!self::needsWriting($this->drafts->draftFor($f))) {
                $out['kept']++;
            } elseif ($out['queued'] >= $capacity) {
                $out['left']++;
            } elseif (EmailFollowUp::whereKey($f->id)->open()->where(fn ($q) => $q->whereNull('ai_status')->orWhere('ai_status', '!=', EmailFollowUp::AI_QUEUED))
                ->update(['ai_status' => EmailFollowUp::AI_QUEUED, 'ai_error' => null, 'updated_at' => now()])) {
                // The update above claims the reminder, so a double click never queues it twice
                WriteFollowUpWithAi::dispatch($f->id, $user->id)
                    ->onConnection(config('ai.analysis.connection', 'ai_database'))
                    ->onQueue(config('ai.analysis.queue', 'ai'));
                $out['queued']++;
            }
        }

        return $out;
    }

    /** Reminders not written yet leave the queue; their jobs then do nothing. */
    public function stop(User $user): int
    {
        return EmailFollowUp::ownedBy($user->getAccountOwner())->where('ai_status', EmailFollowUp::AI_QUEUED)
            ->update(['ai_status' => null, 'ai_error' => null, 'updated_at' => now()]);
    }
}
