<?php

namespace Tests\Feature\EmailTracking;

use App\Models\AiEmailDraft;
use App\Models\EmailFollowUp;
use App\Models\EmailReplyRecord;
use App\Models\LeadFolderSend;
use App\Models\LeadFolderSendItem;
use App\Models\OutboundEmail;
use App\Models\User;
use App\Services\EmailTracking\FollowUpDraftService;

/** Follow-up campaign: many reminders reviewed once, then sent one per interval. */
class FollowUpCampaignTest extends TrackingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['email_tracking.auto_follow_up_days' => 3]);
    }

    /** Two leads emailed 4 days ago, so both reminders are overdue. @return array{User, EmailFollowUp, EmailFollowUp} */
    private function twoDue(): array
    {
        $user = $this->trackingSender();
        $this->connect($user, ['token_expires_at' => now()->addMonth()]);
        $out = [$user];
        foreach (['Alpha Dental' => 'a@alpha.example', 'Beta Dental' => 'b@beta.example'] as $name => $address) {
            $this->gmailAccepts();
            $draft = $this->draftFor($user, [], ['name' => $name, 'email' => $address]);
            $this->actingAs($user)->post("/user/email-sending/drafts/{$draft->id}/send", $this->sendPayload(['recipient' => $address]))->assertSessionHasNoErrors();
            $email = OutboundEmail::where('draft_id', $draft->id)->sole();
            $this->runJob($email->id);
            $out[] = EmailFollowUp::where('outbound_email_id', $email->id)->sole();
        }
        $this->travel(4)->days();

        return $out;
    }

    private function start(User $user, array $followUps, array $extra = [])
    {
        return $this->actingAs($user)->post('/user/email-follow-ups/campaign', array_merge([
            'follow_ups' => array_map(fn ($f) => $f->id, $followUps), 'provider' => 'gmail', 'interval' => 3, 'message' => 'template', 'confirm' => '1',
        ], $extra));
    }

    public function test_due_follow_ups_go_out_one_per_interval_and_close_their_reminders(): void
    {
        [$user, $a, $b] = $this->twoDue();
        $this->actingAs($user)->get('/user/email-follow-ups')->assertOk()->assertSee('data-testid="follow-up-campaign"', false);
        $this->actingAs($user)->get('/user/email-follow-ups/campaign')->assertOk()
            ->assertSee('2 ready')->assertSee('Alpha Dental')->assertSee('Re: A quick idea for your clinic');
        $this->assertSame(0, AiEmailDraft::where('prompt_version', FollowUpDraftService::VERSION_TEMPLATE)->count(), 'Review saves nothing');

        $this->start($user, [$a, $b])->assertSessionHasNoErrors()->assertRedirect();
        $send = LeadFolderSend::sole();
        $this->assertTrue($send->isFollowUp());
        $this->assertSame(2, OutboundEmail::count(), 'Only the two first emails so far');

        // A second campaign cannot take the same reminders
        $this->start($user, [$a, $b])->assertSessionHasErrors('follow_ups');
        $this->assertSame(1, LeadFolderSend::count());

        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame(3, OutboundEmail::count(), 'The second one waits for its interval');
        $this->assertSame('completed', $a->fresh()->status);
        $this->assertSame('open', $b->fresh()->status);

        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame('completed', $b->fresh()->status);
        $this->assertSame(LeadFolderSend::COMPLETED, $send->fresh()->status);

        $this->actingAs($user)->get('/user/campaigns/folder-sends/' . $send->id)->assertOk()->assertSee('Follow-up emails');
        $this->actingAs($user)->get('/user/email-follow-ups')->assertOk()->assertSee('data-testid="follow-up-campaigns"', false);
    }

    public function test_a_lead_that_replies_or_a_closed_reminder_is_skipped_on_its_turn(): void
    {
        [$user, $a, $b] = $this->twoDue();
        $this->start($user, [$a, $b])->assertSessionHasNoErrors();

        EmailReplyRecord::create(['owner_user_id' => $user->id, 'outbound_email_id' => $a->outbound_email_id, 'saved_lead_id' => $a->saved_lead_id,
            'source' => 'gmail_inbox', 'recorded_by_user_id' => $user->id, 'reply_status' => 'replied', 'reply_received_at' => now()]);
        $this->actingAs($user)->post("/user/email-follow-ups/{$b->id}/cancel")->assertSessionHas('success');

        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends')->assertSuccessful();

        $this->assertSame(2, OutboundEmail::count(), 'No follow-up was sent');
        $this->assertSame(['This lead replied. Answer them personally.', 'This reminder is already closed.'], LeadFolderSendItem::orderBy('id')->pluck('reason')->all());
        $this->assertSame(LeadFolderSend::COMPLETED, LeadFolderSend::sole()->status);
    }

    public function test_one_message_for_everyone_and_an_already_written_email(): void
    {
        [$user, $a, $b] = $this->twoDue();
        $written = app(FollowUpDraftService::class)->template($user, $a);
        $written->forceFill(['body' => 'My own words'])->save();
        $this->actingAs($user)->get('/user/email-follow-ups/campaign')->assertOk()->assertSee('My own words')->assertSee('Your written email');

        $this->start($user, [$a])->assertSessionHasNoErrors();
        $this->assertSame($written->id, LeadFolderSendItem::sole()->draft_id);
        $this->assertSame('approved', $written->fresh()->review_status);

        $this->start($user, [$b], ['message' => 'custom'])->assertSessionHasErrors('body');
        $this->start($user, [$b], ['message' => 'custom', 'body' => 'Hi {{business_name}}, any thoughts?'])->assertSessionHasNoErrors();
        $draft = AiEmailDraft::where('prompt_version', FollowUpDraftService::VERSION_CUSTOM)->sole();
        $this->assertSame(['Re: A quick idea for your clinic', 'Hi Beta Dental, any thoughts?'], [$draft->subject, $draft->body]);

        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame(['completed', 'completed'], [$a->fresh()->status, $b->fresh()->status]);
    }

    public function test_schedule_upcoming_scope_confirmation_and_other_accounts(): void
    {
        [$user, $a, $b] = $this->twoDue();
        $this->start($user, [$a], ['confirm' => null])->assertSessionHasErrors('confirm');
        $this->start($user, [$a], ['start_mode' => 'schedule', 'start_at' => now()->subHour()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertSessionHasErrors('start_at');

        $other = $this->trackingSender();
        $this->connect($other);
        $this->start($other, [$a])->assertSessionHasErrors('follow_ups');
        $this->assertSame(0, LeadFolderSend::count());

        // Not due yet: only in "All open follow-ups"
        $b->update(['due_date' => now()->addDays(5)]);
        $this->actingAs($user)->get('/user/email-follow-ups/campaign')->assertSee('1 ready')->assertDontSee('Beta Dental');
        $this->actingAs($user)->get('/user/email-follow-ups/campaign?scope=all')->assertSee('2 ready')->assertSee('Beta Dental');

        $this->start($user, [$a], ['start_mode' => 'schedule', 'start_at' => now()->addHours(2)->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertSessionHasNoErrors();
        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame(2, OutboundEmail::count(), 'Nothing goes before the start time');

        // Stop: the reminder stays open and can be used again
        $this->actingAs($user)->post('/user/campaigns/folder-sends/' . LeadFolderSend::sole()->id . '/cancel')->assertSessionHas('success');
        $this->assertSame('open', $a->fresh()->status);
        $this->start($user, [$a])->assertSessionHasNoErrors();
    }
}
