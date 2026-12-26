<?php

namespace Tests\Feature\EmailTracking;

use App\Models\EmailFollowUp;
use App\Models\LeadCenterLead;
use App\Models\LeadFolderSendItem;
use App\Models\OutboundEmail;
use App\Models\SavedLead;
use App\Models\User;
use App\Services\EmailTracking\EmailAnalytics;
use App\Services\EmailTracking\FollowUpService;
use App\Services\EmailTracking\FollowUpStages;

/** Follow-up 1-4 boxes (My Leads Auto + Follow-ups) and "no follow-ups for finished leads". */
class FollowUpStagesTest extends TrackingTestCase
{
    /** A lead with $done finished follow-ups and an open one due in $dueIn days (null = none). */
    private function lead(User $user, string $name, int $done, ?int $dueIn, string $status = 'contacted'): SavedLead
    {
        $lead = SavedLead::create(['user_id' => $user->id, 'name' => $name, 'email' => strtolower($name) . '@lead.example', 'address' => $name, 'found_via_api' => 'google_places', 'contact_status' => 'contacted']);
        $lead->forceFill(['contact_status' => $status])->save();
        $base = ['owner_user_id' => $user->id, 'saved_lead_id' => $lead->id];
        for ($i = $done; $i > 0; $i--) {
            EmailFollowUp::create($base + ['due_date' => today()->subDays($i), 'status' => 'completed', 'completed_at' => now()->subDays($i)]);
        }
        if ($dueIn !== null) {
            EmailFollowUp::create($base + ['due_date' => today()->addDays($dueIn), 'status' => 'open']);
        }

        return $lead;
    }

    public function test_boxes_count_ready_upcoming_and_done_and_open_on_both_pages(): void
    {
        $user = $this->trackingSender();
        $this->lead($user, 'Firstready', 0, 0);
        $this->lead($user, 'Secondready', 1, -2);
        $this->lead($user, 'Thirdsoon', 2, 3);
        $this->lead($user, 'Sixthready', 5, 0);
        $this->lead($user, 'Wonlead', 1, -1, 'converted');
        $this->lead($this->trackingSender(), 'Foreign', 1, 0);

        $this->assertSame([
            1 => ['ready' => 1, 'upcoming' => 0, 'done' => 4],
            2 => ['ready' => 1, 'upcoming' => 0, 'done' => 2],
            3 => ['ready' => 0, 'upcoming' => 1, 'done' => 1],
            4 => ['ready' => 1, 'upcoming' => 0, 'done' => 1],
        ], FollowUpStages::counts(app(FollowUpStages::class)->people($user)));

        $names = fn ($r) => $r->viewData('leads')->pluck('name')->sort()->values()->all();
        $page = $this->actingAs($user)->get('/user/leads?mode=auto')->assertOk()
            ->assertSee('data-testid="follow-up-stage-1"', false)->assertSee('data-testid="follow-up-stage-4"', false)->assertSee('Follow-up 2 ready');
        $this->assertCount(5, $names($page));
        $this->assertSame(['Secondready'], $names($this->get('/user/leads?mode=auto&follow_up=2_ready')->assertOk()));
        $this->assertSame(['Sixthready', 'Thirdsoon'], $names($this->get('/user/leads?mode=auto&follow_up=2_done')->assertOk()));
        $this->assertSame(['Sixthready'], $names($this->get('/user/leads?mode=auto&follow_up=4_ready')->assertOk()));
        $this->assertCount(5, $names($this->get('/user/leads?mode=auto&follow_up=9_x')->assertOk()));
        // The boxes follow the other filters
        $this->assertSame(1, $this->get('/user/leads?mode=auto&search=Secondready')->viewData('followUpStages')[2]['ready']);
        $this->assertSame(0, $this->get('/user/leads?mode=auto&search=Firstready')->viewData('followUpStages')[2]['ready']);
        $this->get('/user/leads?mode=manual')->assertOk()->assertDontSee('data-testid="follow-up-stages"', false);

        $this->get('/user/email-follow-ups')->assertOk()->assertSee('Ready (3)')->assertSee('Upcoming (1)')->assertSee('Done (9)')
            ->assertSee('1 reminder(s) hidden')->assertDontSee('Foreign');
        $this->get('/user/email-follow-ups?stage=2&show=ready')->assertOk()->assertSee('Ready (1)')->assertSee('Secondready')->assertDontSee('Firstready')->assertDontSee('Done (');
        $this->get('/user/email-follow-ups?stage=2&show=done')->assertOk()->assertSee('Done (2)')->assertSee('Thirdsoon')->assertDontSee('Secondready');
        $this->get('/user/email-follow-ups?stage=3&show=ready')->assertOk()->assertSee('Ready (0)');
        $this->get('/user/email-follow-ups?stage=x&show=y')->assertOk()->assertSee('Ready (3)');

        $noPlan = $this->trackingSender(['email_followups_enabled' => '0']);
        $this->actingAs($noPlan)->get('/user/leads?mode=auto')->assertOk()->assertDontSee('data-testid="follow-up-stages"', false);
    }

    public function test_finished_leads_leave_every_follow_up_list_and_come_back(): void
    {
        $user = $this->trackingSender();
        $lead = $this->lead($user, 'Alpha', 0, 0);
        $ready = fn () => EmailFollowUp::ownedBy($user)->active()->count();
        foreach (['converted', 'closed', 'not_interested'] as $status) {
            $lead->forceFill(['contact_status' => $status])->save();
            $this->assertSame(0, $ready(), $status);
            $this->assertSame(0, app(EmailAnalytics::class)->followUpCounts($user)['today']);
            $this->assertStringContainsString('converted, closed', app(FollowUpService::class)->blockedReason($lead));
        }
        $this->actingAs($user)->post('/user/email-follow-ups', ['saved_lead_id' => $lead->id, 'due_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('follow_up');

        $lead->forceFill(['contact_status' => 'responded'])->save();
        $this->assertSame(1, $ready(), 'The reminder was only hidden');

        // Closed in Lead Center: the same account's row counts, another account's does not
        $row = fn (User $u) => LeadCenterLead::forceCreate(['user_id' => $u->id, 'saved_lead_id' => $lead->id, 'company_name' => 'Alpha', 'dedupe_key' => 'alpha', 'status' => 'closed']);
        $row($this->trackingSender());
        $this->assertSame(1, $ready());
        $row($user);
        $this->assertSame(0, $ready());
    }

    public function test_a_lead_converted_after_the_campaign_started_gets_no_follow_up(): void
    {
        config(['email_tracking.auto_follow_up_days' => 3]);
        $user = $this->trackingSender();
        $this->connect($user, ['token_expires_at' => now()->addMonth()]);
        $email = $this->sendDraft($user, $this->draftFor($user));
        $this->travel(4)->days();
        $f = EmailFollowUp::sole();
        $this->actingAs($user)->post('/user/email-follow-ups/campaign', ['follow_ups' => [$f->id], 'provider' => 'gmail', 'interval' => 3, 'message' => 'template', 'confirm' => '1'])->assertSessionHasNoErrors();

        $email->lead->forceFill(['contact_status' => 'converted'])->save();
        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame('This lead is converted, closed or not interested.', LeadFolderSendItem::sole()->reason);
        $this->assertSame(1, OutboundEmail::count());
        $this->get('/user/email-follow-ups/campaign')->assertOk()->assertSee('0 ready');

        // An email to a finished lead does not start a new reminder
        $f->update(['status' => 'cancelled']);
        $this->assertNull(app(FollowUpService::class)->autoScheduleAfterSend($email->fresh()));
    }
}
