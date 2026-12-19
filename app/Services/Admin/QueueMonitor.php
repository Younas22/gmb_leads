<?php

namespace App\Services\Admin;

use App\Models\AiLeadAnalysis;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin view of the background work: queued / running / failed jobs per queue, AI analysis
 * progress and whether the Laravel scheduler (the cron that starts the workers) is alive.
 * Shared hosting has no daemon: the scheduler starts a short worker every minute, so a dead
 * cron = nothing is processed. The admin can also process a queue from the browser.
 */
class QueueMonitor
{
    /** Scheduler counts as stopped when its heartbeat is older than this. */
    public const STALE_AFTER = 180;

    /** Jobs waiting longer than this (with a live scheduler) are flagged. */
    public const SLOW_AFTER = 600;

    public static function heartbeatPath(): string
    {
        return storage_path('framework/scheduler-heartbeat');
    }

    /** Called every minute by the scheduler (routes/console.php). */
    public static function beat(): void
    {
        @file_put_contents(self::heartbeatPath(), (string) time());
    }

    /** Queues the app uses: name => [label, connection, processed by the scheduler, group]. */
    public static function queues(): array
    {
        return [
            (string) config('ai.analysis.queue', 'ai') => ['AI analysis & email drafts', (string) config('ai.analysis.connection', 'ai_database'), true, 'ai'],
            (string) config('gmail.queue.name', 'mail') => ['Gmail sending', (string) config('gmail.queue.connection', 'mail_database'), true, 'mail'],
            (string) config('resend_user.queue.send', 'resend') => ['Business email (Resend) sending', (string) config('gmail.queue.connection', 'mail_database'), true, 'mail'],
            (string) config('resend_user.queue.webhook', 'webhook') => ['Resend webhooks (delivered / opened / bounced)', (string) config('gmail.queue.connection', 'mail_database'), true, 'mail'],
            'default' => ['Other jobs (default queue)', (string) config('queue.default', 'database'), false, null],
        ];
    }

    /** Worker groups the admin can run from the browser: group => [connection, queue list, timeout]. */
    public static function groups(): array
    {
        $mailQueues = [];
        foreach (self::queues() as $name => [, , , $group]) {
            if ($group === 'mail') {
                $mailQueues[] = $name;
            }
        }

        return [
            'ai' => [(string) config('ai.analysis.connection', 'ai_database'), (string) config('ai.analysis.queue', 'ai'), (int) config('ai.analysis.job_timeout', 170), (int) config('ai.analysis.job_tries', 3)],
            'mail' => [(string) config('gmail.queue.connection', 'mail_database'), implode(',', $mailQueues), (int) config('gmail.queue.timeout', 60), (int) config('gmail.queue.tries', 3)],
        ];
    }

    public function status(): array
    {
        $now = time();
        $known = self::queues();

        // Jobs table: one pass, grouped in PHP (a few thousand rows at most on this app)
        $rows = [];
        if (Schema::hasTable('jobs')) {
            foreach (DB::table('jobs')->select('queue', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at')->orderBy('id')->limit(20000)->cursor() as $job) {
                $q = (string) $job->queue;
                $r = &$rows[$q];
                $r ??= ['pending' => 0, 'delayed' => 0, 'running' => 0, 'retrying' => 0, 'oldest' => null, 'jobs' => []];
                if ($job->reserved_at !== null) {
                    $r['running']++;
                } elseif ((int) $job->available_at > $now) {
                    $r['delayed']++;
                } else {
                    $r['pending']++;
                    $r['oldest'] = $r['oldest'] === null ? (int) $job->created_at : min($r['oldest'], (int) $job->created_at);
                }
                if ((int) $job->attempts > 0) {
                    $r['retrying']++;
                }
                $name = class_basename((string) (json_decode($job->payload, true)['displayName'] ?? 'Unknown'));
                $r['jobs'][$name] = ($r['jobs'][$name] ?? 0) + 1;
                unset($r);
            }
        }

        $failed = [];
        $failedTotal = 0;
        $lastFailure = null;
        if (Schema::hasTable('failed_jobs')) {
            foreach (DB::table('failed_jobs')->selectRaw('queue, count(*) as c, max(failed_at) as last')->groupBy('queue')->get() as $f) {
                $failed[(string) $f->queue] = (int) $f->c;
                $failedTotal += (int) $f->c;
                $lastFailure = max($lastFailure, $f->last);
            }
        }

        $queues = [];
        foreach (array_unique(array_merge(array_keys($known), array_keys($rows), array_keys($failed))) as $name) {
            $r = $rows[$name] ?? ['pending' => 0, 'delayed' => 0, 'running' => 0, 'retrying' => 0, 'oldest' => null, 'jobs' => []];
            arsort($r['jobs']);
            [$label, , $auto, $group] = $known[$name] ?? ['Queue "' . $name . '"', null, false, null];
            $queues[] = [
                'name' => $name,
                'label' => $label,
                'auto' => $auto,
                'group' => $group,
                'pending' => $r['pending'],
                'delayed' => $r['delayed'],
                'running' => $r['running'],
                'retrying' => $r['retrying'],
                'failed' => $failed[$name] ?? 0,
                'oldest_seconds' => $r['oldest'] ? max(0, $now - $r['oldest']) : null,
                'jobs' => array_slice($r['jobs'], 0, 5, true),
            ];
        }

        $beat = is_file(self::heartbeatPath()) ? (int) @file_get_contents(self::heartbeatPath()) : null;
        $beatAge = $beat ? max(0, $now - $beat) : null;
        $schedulerOk = $beatAge !== null && $beatAge <= self::STALE_AFTER;

        $problems = [];
        if (!$schedulerOk) {
            $problems[] = $beat === null
                ? 'The scheduler has not run yet (or not since this check was added). Make sure the cron job below exists.'
                : 'The scheduler stopped ' . self::ago($beatAge) . ' ago: queued work (AI analysis, emails) is not processed.';
        }
        foreach ($queues as $q) {
            if ($q['auto'] && $schedulerOk && ($q['oldest_seconds'] ?? 0) > self::SLOW_AFTER) {
                $problems[] = "{$q['label']}: the oldest job has waited " . self::ago($q['oldest_seconds']) . '.';
            }
        }
        if ($failedTotal > 0) {
            $problems[] = "{$failedTotal} failed job(s). You can retry them below.";
        }

        return [
            'checked_at' => now()->toIso8601String(),
            'scheduler' => [
                'ok' => $schedulerOk,
                'last_run_seconds' => $beatAge,
                'last_run_text' => $beatAge === null ? 'never' : self::ago($beatAge) . ' ago',
                'command' => '/usr/bin/php ' . base_path('artisan') . ' schedule:run >> /dev/null 2>&1',
            ],
            'queues' => $queues,
            'failed_total' => $failedTotal,
            'last_failure' => $lastFailure,
            'analyses' => $this->analyses(),
            'problems' => $problems,
        ];
    }

    private function analyses(): ?array
    {
        if (!Schema::hasTable('ai_lead_analyses')) {
            return null;
        }
        $counts = AiLeadAnalysis::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $stuckBefore = now()->subMinutes(15);

        return [
            'pending' => (int) ($counts[AiLeadAnalysis::STATUS_PENDING] ?? 0),
            'analyzing' => (int) ($counts[AiLeadAnalysis::STATUS_ANALYZING] ?? 0),
            'completed' => (int) ($counts[AiLeadAnalysis::STATUS_COMPLETED] ?? 0),
            'failed' => (int) ($counts[AiLeadAnalysis::STATUS_FAILED] ?? 0) + (int) ($counts[AiLeadAnalysis::STATUS_QUOTA_EXHAUSTED] ?? 0),
            'completed_today' => AiLeadAnalysis::where('status', AiLeadAnalysis::STATUS_COMPLETED)->where('updated_at', '>=', now()->startOfDay())->count(),
            'stuck' => AiLeadAnalysis::whereIn('status', AiLeadAnalysis::OPEN_STATUSES)->where('updated_at', '<', $stuckBefore)->count(),
            'last_completed' => optional(AiLeadAnalysis::where('status', AiLeadAnalysis::STATUS_COMPLETED)->max('updated_at'), fn ($d) => \Illuminate\Support\Carbon::parse($d)->diffForHumans()),
        ];
    }

    /**
     * Work one group for up to $seconds in this request (same options as the scheduler).
     * @return array{processed: int, remaining: int, seconds: float}
     */
    public function process(string $group, int $seconds = 90): array
    {
        [$connection, $queues, $timeout, $tries] = self::groups()[$group];
        $names = explode(',', $queues);
        $count = fn () => DB::table('jobs')->whereIn('queue', $names)->whereNull('reserved_at')->where('available_at', '<=', time())->count();

        // max_execution_time on Hostinger is 300s. --max-time is checked between jobs and one AI job
        // can take up to its own timeout (170s): 90 + 170 < 290.
        @set_time_limit($seconds + 200);
        $before = $count();
        $start = microtime(true);
        Artisan::call('queue:work', [
            'connection' => $connection,
            '--queue' => $queues,
            '--stop-when-empty' => true,
            '--max-time' => $seconds,
            '--tries' => $tries,
            '--timeout' => $timeout,
            '--sleep' => 1,
        ]);
        $after = $count();

        return ['processed' => max(0, $before - $after), 'remaining' => $after, 'seconds' => round(microtime(true) - $start, 1)];
    }

    public function retryFailed(): int
    {
        $n = DB::table('failed_jobs')->count();
        if ($n > 0) {
            Artisan::call('queue:retry', ['id' => ['all']]);
        }

        return $n;
    }

    /** Closes AI analyses / emails whose worker died, so users can retry them. */
    public function recoverStuck(): string
    {
        $out = [];
        foreach (['ai:recover-stuck', 'email:recover-stuck'] as $cmd) {
            if (array_key_exists($cmd, Artisan::all())) {
                Artisan::call($cmd);
                $out[] = trim(Artisan::output());
            }
        }

        return trim(implode(' ', array_filter($out))) ?: 'Done.';
    }

    public static function ago(int $seconds): string
    {
        return match (true) {
            $seconds < 90 => $seconds . ' sec',
            $seconds < 5400 => round($seconds / 60) . ' min',
            $seconds < 172800 => round($seconds / 3600) . ' hours',
            default => round($seconds / 86400) . ' days',
        };
    }
}
