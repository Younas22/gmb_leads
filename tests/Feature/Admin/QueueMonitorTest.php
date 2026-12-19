<?php

namespace Tests\Feature\Admin;

use App\Jobs\AuditLeadWebsite;
use App\Services\Admin\QueueMonitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Tests\Feature\Security\SecurityTestCase;

class QueueMonitorTest extends SecurityTestCase
{
    protected function tearDown(): void
    {
        @unlink(QueueMonitor::heartbeatPath());
        parent::tearDown();
    }

    private function job(string $queue, string $name, array $extra = []): void
    {
        DB::table('jobs')->insert(array_merge([
            'queue' => $queue,
            'payload' => json_encode(['displayName' => $name, 'data' => ['command' => '']]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => time() - 60,
            'created_at' => time() - 3600,
        ], $extra));
    }

    public function test_only_admins_can_see_or_use_the_queue_tools(): void
    {
        $user = $this->makeSubscribedUser();
        $this->actingAs($user)->getJson(route('admin.settings.queues.status'))->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.settings.queues.process'), ['group' => 'ai'])->assertForbidden();
        $this->actingAs($user)->postJson(route('admin.settings.queues.retry'))->assertForbidden();
    }

    public function test_status_counts_jobs_per_queue_and_flags_a_dead_scheduler(): void
    {
        $this->job('ai', AuditLeadWebsite::class);
        $this->job('ai', AuditLeadWebsite::class);
        $this->job('ai', 'App\\Jobs\\AnalyzeLeadOpportunity', ['reserved_at' => time(), 'attempts' => 1]);
        $this->job('mail', 'App\\Jobs\\SendGmailMessage', ['available_at' => time() + 120]);
        $this->job('default', 'App\\Jobs\\SomethingOld');
        DB::table('failed_jobs')->insert(['uuid' => 'u1', 'connection' => 'ai_database', 'queue' => 'ai', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $d = $this->actingAs($this->makeAdmin())->getJson(route('admin.settings.queues.status'))->assertOk()->json();
        $ai = collect($d['queues'])->firstWhere('name', 'ai');
        $this->assertSame([2, 1, 0, 1], [$ai['pending'], $ai['running'], $ai['delayed'], $ai['failed']]);
        $this->assertSame(['AuditLeadWebsite' => 2, 'AnalyzeLeadOpportunity' => 1], $ai['jobs']);
        $this->assertGreaterThanOrEqual(3600, $ai['oldest_seconds']);
        $mail = collect($d['queues'])->firstWhere('name', 'mail');
        $this->assertSame(1, $mail['delayed']);
        $this->assertFalse(collect($d['queues'])->firstWhere('name', 'default')['auto']);

        $this->assertFalse($d['scheduler']['ok']);
        $this->assertStringContainsString(base_path('artisan') . ' schedule:run', $d['scheduler']['command']);
        $this->assertNotEmpty($d['problems']);
        $this->assertSame(1, $d['failed_total']);
    }

    public function test_heartbeat_marks_the_scheduler_as_running_and_is_scheduled_first(): void
    {
        QueueMonitor::beat();
        $d = app(QueueMonitor::class)->status();
        $this->assertTrue($d['scheduler']['ok']);

        $events = Schedule::events();
        $this->assertSame('scheduler-heartbeat', $events[0]->description);
    }

    public function test_process_now_runs_the_chosen_queue_and_rejects_unknown_groups(): void
    {
        config(['ai.analysis.connection' => 'ai_database']);   // tests run AI jobs with "sync"
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.settings.queues.process'), ['group' => 'default'])->assertStatus(422);

        // An AI job for an analysis that no longer exists: the worker runs it and it finishes as a no-op
        DB::table('jobs')->insert([
            'queue' => 'ai',
            'payload' => json_encode([
                'uuid' => 'x1', 'displayName' => AuditLeadWebsite::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => 3, 'timeout' => 60, 'data' => ['commandName' => AuditLeadWebsite::class, 'command' => serialize(new AuditLeadWebsite(999999))],
            ]),
            'attempts' => 0, 'reserved_at' => null, 'available_at' => time() - 5, 'created_at' => time() - 5,
        ]);

        $r = $this->actingAs($admin)->postJson(route('admin.settings.queues.process'), ['group' => 'ai'])->assertOk()->json();
        $this->assertTrue($r['success']);
        $this->assertStringContainsString('Processed 1 job', $r['message']);
        $this->assertSame(0, DB::table('jobs')->where('queue', 'ai')->count());
    }

    public function test_retry_failed_puts_jobs_back(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => 'f1', 'connection' => 'ai_database', 'queue' => 'ai',
            'payload' => json_encode(['uuid' => 'f1', 'displayName' => AuditLeadWebsite::class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => AuditLeadWebsite::class, 'command' => serialize(new AuditLeadWebsite(1))]]),
            'exception' => 'boom', 'failed_at' => now(),
        ]);

        $r = $this->actingAs($this->makeAdmin())->postJson(route('admin.settings.queues.retry'))->assertOk()->json();
        $this->assertStringContainsString('1 failed job', $r['message']);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'ai')->count());
    }

    public function test_settings_page_has_the_queues_tab(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.settings.index'))->assertOk()
            ->assertSee('data-testid="tab-queues"', false)->assertSee('Process now')->assertSee('window.loadQueues', false);
    }
}
