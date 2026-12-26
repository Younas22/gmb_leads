<?php

namespace Tests\Feature\EmailTracking;

use App\Models\AiLeadAnalysis;
use App\Models\EmailFollowUp;
use App\Models\EmailReplyRecord;
use App\Models\EmailTrackingEvent;
use App\Models\LeadStatusChange;
use App\Models\OutboundEmail;
use App\Models\SavedLead;
use App\Services\EmailTracking\FollowUpDraftService;
use App\Services\EmailTracking\FollowUpService;

/** My Leads: click a lead to see everything that happened to it. */
class LeadActivityTest extends TrackingTestCase
{
    public function test_the_whole_story_of_a_converted_lead_in_order(): void
    {
        config(['email_tracking.auto_follow_up_days' => 3]);
        $user = $this->trackingSender();
        $this->connect($user, ['token_expires_at' => now()->addMonths(2)]);
        $draft = $this->draftFor($user, ['model' => 'test-model'], ['search_query' => 'dentist', 'search_location' => 'Lahore']);
        $lead = $draft->lead;
        AiLeadAnalysis::create(['owner_user_id' => $user->id, 'created_by_user_id' => $user->id, 'saved_lead_id' => $lead->id, 'status' => 'completed', 'stage' => 'done',
            'website_status' => 'no_website', 'business_summary' => 'A family clinic.', 'match_reason' => 'They have no website.', 'likely_needs' => [['need' => 'Online booking', 'basis' => ['x']]], 'finished_at' => now()]);

        $this->travel(1)->hours();
        $first = $this->sendDraft($user, $draft);
        foreach ([[EmailTrackingEvent::OPENED, EmailTrackingEvent::HUMAN], [EmailTrackingEvent::OPENED, EmailTrackingEvent::HUMAN], [EmailTrackingEvent::LINK_CLICK, EmailTrackingEvent::SCANNER]] as [$type, $class]) {
            EmailTrackingEvent::create(['owner_user_id' => $user->id, 'outbound_email_id' => $first->id, 'saved_lead_id' => $lead->id, 'event_type' => $type,
                'event_source' => 'open_pixel', 'classification' => $class, 'occurred_at' => now()]);
        }

        // Follow-up 1 by email from the reminder, 2 by hand
        $this->travel(4)->days();
        $f1 = EmailFollowUp::sole();
        $text = app(FollowUpDraftService::class)->template($user, $f1);
        $text->forceFill(['body' => 'Second message <b>text</b>', 'review_status' => 'approved', 'approved_at' => now()])->save();
        $this->sendDraft($user, $text, null, '18c0fff0');
        $this->travel(3)->days();
        app(FollowUpService::class)->complete($user, EmailFollowUp::ownedBy($user)->open()->sole(), 'Called them, they want a quote');
        $this->travel(1)->days();
        EmailReplyRecord::create(['owner_user_id' => $user->id, 'outbound_email_id' => $first->id, 'saved_lead_id' => $lead->id, 'source' => 'manual', 'recorded_by_user_id' => $user->id,
            'reply_status' => 'interested', 'reply_received_at' => now(), 'notes' => 'Asked for the price']);
        $this->travel(2)->days();
        $this->actingAs($user)->postJson("/user/leads/{$lead->id}/status", ['status' => 'converted'])->assertOk();

        $page = $this->get("/user/leads/{$lead->id}/activity")->assertOk()->assertSeeInOrder([
            'Converted after 10 days', '2 emails sent, 2 follow-ups done',
            'Lead found', 'Search: dentist in Lahore',
            'Analysed by AI', 'A family clinic.',
            'Opportunity found', 'They have no website.', 'Need: Online booking',
            'First email sent', 'Written by AI', 'Opened 2 times', 'A quick idea for your clinic', 'I noticed your clinic',
            'Follow-up 1 sent', 'Template', 'Second message',
            'Follow-up 2 marked as done', 'Called them, they want a quote',
            'Reply: Interested', 'Asked for the price',
            'Lead converted', 'Was: ',
        ]);
        $page->assertDontSee('<b>text</b>', false)->assertDontSee('Clicked')->assertDontSee('The date was not recorded');
        $this->get('/user/leads')->assertOk()->assertSee('data-testid="lead-activity-modal"', false)->assertSee('data-testid="lead-activity-button"', false);
    }

    public function test_new_lead_next_follow_up_old_outcome_and_other_accounts(): void
    {
        $user = $this->trackingSender();
        $lead = $this->leadFor($user);
        $this->actingAs($user)->get("/user/leads/{$lead->id}/activity")->assertOk()->assertSee('0 emails sent')->assertSee('Lead found')->assertDontSee('First email');

        EmailFollowUp::create(['owner_user_id' => $user->id, 'saved_lead_id' => $lead->id, 'due_date' => today(), 'status' => 'open']);
        $this->get("/user/leads/{$lead->id}/activity")->assertSee('Next: follow-up 1 is ready to send');

        // An outcome set before the history was kept
        SavedLead::whereKey($lead->id)->update(['contact_status' => 'converted']);
        $this->get("/user/leads/{$lead->id}/activity")->assertOk()->assertSee('Lead converted')->assertSee('The date was not recorded')->assertDontSee('Next: follow-up');

        $this->actingAs($this->trackingSender())->get("/user/leads/{$lead->id}/activity")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get("/user/leads/{$lead->id}/activity")->assertRedirect();
    }

    public function test_status_changes_are_kept_for_single_and_bulk_updates(): void
    {
        $user = $this->trackingSender();
        $a = $this->leadFor($user);
        $b = $this->leadFor($user, ['name' => 'Second']);
        $this->actingAs($user)->postJson('/user/leads/bulk', ['action' => 'update_status', 'lead_ids' => [$a->id, $b->id], 'status' => 'contacted'])->assertOk();
        $this->postJson("/user/leads/{$a->id}/status", ['status' => 'closed'])->assertOk();
        $this->postJson("/user/leads/{$a->id}/status", ['status' => 'closed'])->assertOk();

        $this->assertSame(['contacted', 'closed'], LeadStatusChange::where('saved_lead_id', $a->id)->orderBy('id')->pluck('to_status')->all());
        $this->assertSame(['contacted'], LeadStatusChange::where('saved_lead_id', $b->id)->pluck('to_status')->all());
        $this->assertSame([$user->id], LeadStatusChange::pluck('user_id')->unique()->all());
        $this->assertSame('contacted', $b->fresh()->contact_status);
    }
}
