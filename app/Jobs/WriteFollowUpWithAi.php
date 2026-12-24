<?php

namespace App\Jobs;

use App\Models\EmailFollowUp;
use App\Models\User;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Exceptions\AiNotConfiguredException;
use App\Services\Ai\Exceptions\AiProviderException;
use App\Services\Ai\Exceptions\AiQuotaExceededException;
use App\Services\EmailTracking\FollowUpBulkWriter;
use App\Services\EmailTracking\FollowUpDraftService;
use App\Services\Outreach\FollowUpCampaignService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Bulk follow-ups: AI writes the email of ONE reminder. Saves a draft only; never sends. */
class WriteFollowUpWithAi implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 170;
    public bool $failOnTimeout = true;

    public function __construct(public readonly int $followUpId, public readonly int $userId)
    {
        $this->tries = (int) config('ai.analysis.job_tries', 3);
        $this->timeout = (int) config('ai.analysis.job_timeout', 170);
    }

    public function handle(FollowUpDraftService $drafts): void
    {
        $followUp = EmailFollowUp::with(['lead', 'email.draft'])->find($this->followUpId);
        if (!$followUp || $followUp->ai_status !== EmailFollowUp::AI_QUEUED) {
            return; // stopped by the user, or already written
        }

        // Closed, replied, being sent, or written by hand while it waited: do not spend an AI email
        $user = User::find($this->userId);
        if (!$user || (int) $user->getAccountOwner()->id !== (int) $followUp->owner_user_id || !$followUp->lead
            || FollowUpCampaignService::blockedReason($followUp) !== null
            || isset(FollowUpCampaignService::waitingIds($followUp->owner_user_id)[$followUp->id])
            || !FollowUpBulkWriter::needsWriting($drafts->draftFor($followUp))) {
            $this->finish(null);

            return;
        }

        try {
            $drafts->ai($user, $followUp);
        } catch (AiQuotaExceededException | AiNotConfiguredException $e) {
            // The same for every waiting reminder of this account: end them all now
            EmailFollowUp::where('owner_user_id', $followUp->owner_user_id)->where('ai_status', EmailFollowUp::AI_QUEUED)
                ->update(['ai_status' => EmailFollowUp::AI_FAILED, 'ai_error' => mb_substr($e->getMessage(), 0, 255), 'updated_at' => now()]);

            return;
        } catch (AiException $e) {
            if ($e instanceof AiProviderException && $e->isRetryable() && $this->attempts() < $this->tries) {
                $this->release($this->attempts() === 1 ? 30 : 120);

                return;
            }
            $this->finish($e->getMessage());

            return;
        } catch (Throwable $e) {
            Log::error('Bulk follow-up writing crashed', ['follow_up_id' => $followUp->id, 'exception' => get_class($e)]);
            $this->finish('Something went wrong. Please try again.');

            return;
        }

        $this->finish(null);
    }

    public function failed(?Throwable $e): void
    {
        $this->finish('The AI took too long to answer. Please try again.');
    }

    private function finish(?string $error): void
    {
        EmailFollowUp::whereKey($this->followUpId)->where('ai_status', EmailFollowUp::AI_QUEUED)->update([
            'ai_status' => $error === null ? null : EmailFollowUp::AI_FAILED,
            'ai_error' => $error === null ? null : mb_substr($error, 0, 255),
            'updated_at' => now(),
        ]);
    }
}
