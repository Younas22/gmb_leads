<?php

namespace Tests\Feature\Outreach;

use App\Models\AiEmailDraft;
use App\Models\AiLeadAnalysis;
use App\Models\EmailSuppression;
use App\Models\LeadFolder;
use App\Models\LeadFolderSend;
use App\Models\LeadFolderSendItem;
use App\Models\OutboundEmail;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Resend\ResendTestCase;

/** Lead folders in AI Outreach + "send to a lead folder" (each lead's own AI email, spaced out). */
class FolderSendTest extends ResendTestCase
{
    private const GMAIL_SEND = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    /** A lead with its own analysis and current AI draft. */
    private function analysed(User $owner, string $name, ?string $email, array $draft = []): AiEmailDraft
    {
        $d = $this->draftFor($owner, array_merge(['review_status' => 'draft', 'approved_at' => null, 'subject' => "Idea for {$name}"], $draft), ['name' => $name, 'email' => $email]);
        $a = new AiLeadAnalysis();
        $a->forceFill(['owner_user_id' => $owner->id, 'saved_lead_id' => $d->saved_lead_id, 'status' => 'completed'])->save();
        $d->forceFill(['analysis_id' => $a->id])->save();

        return $d->fresh();
    }

    private function folderWith(User $owner, array $drafts, string $name = 'Dubai travel'): LeadFolder
    {
        $f = LeadFolder::create(['user_id' => $owner->id, 'name' => $name, 'color' => 'blue']);
        $f->leads()->attach(collect($drafts)->pluck('saved_lead_id')->all());

        return $f;
    }

    private function start(User $user, LeadFolder $f, array $extra = [])
    {
        return $this->actingAs($user)->post('/user/campaigns/folder-send', array_merge([
            'folder_id' => $f->id, 'provider' => 'gmail', 'interval' => 3, 'expected_ready' => 2, 'confirm' => '1',
        ], $extra));
    }

    public function test_leads_analysed_by_the_users_own_agent_can_be_sent_as_a_campaign(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $lead = $this->makeLead($user, ['name' => 'Agent Travel', 'email' => 'a@agent.example']);

        $page = $this->actingAs($user)->followingRedirects()->post('/user/ai-outreach/external', ['folder_name' => 'Agent leads', 'items' => [$lead->id => [
            'business_summary' => 'A travel agency.', 'opportunity' => 'No online booking.', 'subject' => 'Written by my agent',
            'message' => "Hi there,\n\nI looked at your travel pages and have one idea for bookings.",
        ]]])->assertOk();
        $folder = LeadFolder::sole();
        $page->assertSee('Set up campaign')->assertSee('folder_id=' . $folder->id);

        $this->get('/user/campaigns/folder-send?folder_id=' . $folder->id)->assertOk()->assertSee('Written by my agent');
        $draft = AiEmailDraft::sole();
        $this->assertNotSame('approved', $draft->review_status, 'Saving alone approves nothing');
        $this->start($user, $folder, ['expected_ready' => 1])->assertSessionHasNoErrors();
        $this->assertSame('approved', $draft->fresh()->review_status);
        $this->assertSame(1, \App\Models\LeadFolderSend::sole()->total);
    }

    public function test_analysed_leads_can_be_put_into_folders_and_filtered(): void
    {
        $user = $this->resendUser();
        $a = $this->analysed($user, 'Alpha Travel', 'a@alpha.example');
        $b = $this->analysed($user, 'Beta Tours', 'b@beta.example');
        $other = $this->resendUser([], ['email' => 'other@agency.example']);
        $foreign = $this->analysed($other, 'Not Mine', 'x@x.example');

        $this->actingAs($user)->post('/user/ai-outreach/folders/add', [
            'analysis_ids' => [$a->analysis_id, $foreign->analysis_id], 'new_folder' => 'Dubai travel',
        ])->assertSessionHas('success');

        $folder = LeadFolder::where('user_id', $user->id)->sole();
        $this->assertSame([$a->saved_lead_id], $folder->leads()->pluck('saved_leads.id')->all(), 'Only my own leads');

        $this->actingAs($user)->get('/user/ai-outreach?folder=' . $folder->id)->assertOk()
            ->assertSee('Alpha Travel')->assertDontSee('Beta Tours')->assertSee('Add to folder');
        $this->actingAs($user)->get('/user/campaigns/create')->assertOk()->assertSee('data-testid="campaign-folder-picker"', false)->assertSee('Dubai travel')->assertSee('1 AI email ready');
    }

    public function test_review_shows_each_leads_own_email_and_why_others_are_skipped(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $ok = $this->analysed($user, 'Alpha Travel', 'a@alpha.example');
        $noEmail = $this->analysed($user, 'No Mail Co', null);
        $discarded = $this->analysed($user, 'Gone Ltd', 'g@gone.example', ['review_status' => 'discarded']);
        $f = $this->folderWith($user, [$ok, $noEmail, $discarded]);

        $this->actingAs($user)->get('/user/campaigns/folder-send?folder_id=' . $f->id . '&provider=gmail')->assertOk()
            ->assertSee('1 ready')->assertSee('2 skipped')->assertSee('Idea for Alpha Travel')
            ->assertSee('Skip: No email address')->assertSee('Skip: You discarded this email')
            ->assertSee('Approve &amp; start sending</span> 1 email(s)', false);
    }

    public function test_start_approves_drafts_and_sends_one_email_per_interval_through_gmail(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $this->gmailAccepts('18c0ffee', '18c0ffee');
        $a = $this->analysed($user, 'Alpha Travel', 'a@alpha.example');
        $b = $this->analysed($user, 'Beta Tours', 'b@beta.example');
        $f = $this->folderWith($user, [$a, $b]);

        $this->start($user, $f)->assertRedirect()->assertSessionHas('success');
        $send = LeadFolderSend::sole();
        $this->assertSame([AiEmailDraft::REVIEW_APPROVED, AiEmailDraft::REVIEW_APPROVED], [$a->fresh()->review_status, $b->fresh()->review_status]);
        $this->assertSame(0, OutboundEmail::count(), 'Nothing is sent by the click itself');

        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->artisan('outreach:folder-sends')->assertSuccessful(); // same minute: the 2nd is not due yet
        $this->assertSame(1, OutboundEmail::count());
        $this->assertSame(['a@alpha.example'], OutboundEmail::pluck('to_email')->all());
        $this->assertCount(1, $this->requestsTo(self::GMAIL_SEND));

        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame(2, OutboundEmail::where('provider', 'gmail')->where('status', 'sent')->count());
        $this->assertSame(LeadFolderSend::COMPLETED, $send->fresh()->status);
        $this->assertSame(2, $send->items()->where('status', LeadFolderSendItem::QUEUED)->count());

        $this->actingAs($user)->get('/user/campaigns/folder-sends/' . $send->id)->assertOk()->assertSee('Sent to queue');
    }

    public function test_a_scheduled_send_waits_until_its_start_time_in_the_users_timezone(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-21 10:00:00', 'UTC'));
        $user = $this->resendUser();
        $this->connect($user);
        $this->gmailAccepts('18c0ffee', '18c0ffee');
        $a = $this->analysed($user, 'Alpha Travel', 'a@alpha.example');
        $b = $this->analysed($user, 'Beta Tours', 'b@beta.example');
        $f = $this->folderWith($user, [$a, $b]);

        $this->actingAs($user)->get('/user/campaigns/folder-send?folder_id=' . $f->id . '&provider=gmail')->assertOk()
            ->assertSee('data-testid="start-schedule"', false)->assertSee('Schedule for later');

        // Past or missing time is refused, nothing is created
        $this->start($user, $f, ['start_mode' => 'schedule'])->assertSessionHasErrors('start_at');
        $this->start($user, $f, ['start_mode' => 'schedule', 'start_at' => '2026-12-21T14:00', 'timezone' => 'Asia/Karachi'])->assertSessionHasErrors('start_at'); // 09:00 UTC
        $this->assertSame(0, LeadFolderSend::count());

        // 18:00 in Karachi = 13:00 UTC
        $this->start($user, $f, ['start_mode' => 'schedule', 'start_at' => '2026-12-21T18:00', 'timezone' => 'Asia/Karachi'])->assertSessionHas('success');
        $send = LeadFolderSend::sole();
        $this->assertSame(['2026-12-21 13:00:00', '2026-12-21 13:03:00'], $send->items()->orderBy('due_at')->pluck('due_at')->map(fn ($d) => (string) $d)->all());
        $this->assertSame('2026-12-21 13:00:00', (string) $send->scheduledStart());

        $this->actingAs($user)->get('/user/campaigns/folder-sends/' . $send->id)->assertOk()->assertSee('data-testid="scheduled-start"', false);
        $this->actingAs($user)->get('/user/campaigns')->assertOk()->assertSee('Scheduled · Dec 21, 13:00 UTC');

        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame(0, OutboundEmail::count(), 'Nothing goes before the start time');

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-21 13:00:30', 'UTC'));
        $this->artisan('outreach:folder-sends')->assertSuccessful();
        $this->assertSame(['a@alpha.example'], OutboundEmail::pluck('to_email')->all());
        $this->assertNull($send->fresh()->scheduledStart());
    }

    public function test_nothing_starts_when_the_folder_changed_or_gmail_is_not_connected(): void
    {
        $user = $this->resendUser();
        $f = $this->folderWith($user, [$this->analysed($user, 'Alpha Travel', 'a@alpha.example'), $this->analysed($user, 'Beta Tours', 'b@beta.example')]);

        $this->start($user, $f)->assertSessionHasErrors('provider'); // Gmail not connected
        $this->connect($user);
        $this->start($user, $f, ['expected_ready' => 5])->assertSessionHasErrors('folder_id');
        $this->start($user, $f, ['confirm' => null])->assertSessionHasErrors('confirm');

        $this->assertSame(0, LeadFolderSend::count());
        $this->assertSame(0, AiEmailDraft::where('review_status', 'approved')->count(), 'Nothing approved');
    }

    public function test_stop_cancels_emails_not_sent_yet(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $f = $this->folderWith($user, [$this->analysed($user, 'Alpha Travel', 'a@alpha.example'), $this->analysed($user, 'Beta Tours', 'b@beta.example')]);
        $this->start($user, $f);
        $send = LeadFolderSend::sole();

        $this->actingAs($user)->post("/user/campaigns/folder-sends/{$send->id}/cancel")->assertSessionHas('success');
        $this->artisan('outreach:folder-sends');

        $this->assertSame(LeadFolderSend::CANCELLED, $send->fresh()->status);
        $this->assertSame(2, $send->items()->where('status', LeadFolderSendItem::CANCELLED)->count());
        $this->assertSame(0, OutboundEmail::count());
    }

    public function test_an_address_suppressed_after_start_is_not_emailed(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $this->gmailAccepts();
        $f = $this->folderWith($user, [$this->analysed($user, 'Alpha Travel', 'a@alpha.example'), $this->analysed($user, 'Beta Tours', 'b@beta.example')]);
        $this->start($user, $f);
        EmailSuppression::suppress($user->id, 'a@alpha.example', EmailSuppression::REASON_UNSUBSCRIBED);

        $this->artisan('outreach:folder-sends');

        $item = LeadFolderSendItem::where('recipient', 'a@alpha.example')->sole();
        $this->assertSame(LeadFolderSendItem::FAILED, $item->status);
        $this->assertStringContainsString('unsubscribed', strtolower($item->reason));
        $this->assertSame(0, OutboundEmail::where('to_email', 'a@alpha.example')->count());
    }

    public function test_resend_needs_lead_outreach_for_leads_that_did_not_opt_in(): void
    {
        $user = $this->resendUser();
        [, , $sender] = $this->connectResend($user);
        $this->respondWith(self::API . '/emails', fn () => Http::response(['id' => 're_folder_1']));
        $d = $this->analysed($user, 'Alpha Travel', 'a@alpha.example');
        $f = $this->folderWith($user, [$d]);
        $url = '/user/campaigns/folder-send?folder_id=' . $f->id . '&provider=resend&sender_id=' . $sender->id;

        $this->actingAs($user)->get($url)->assertOk()->assertSee('Skip: Not an opted-in contact and Resend emails to leads are off');

        $this->actingAs($user)->put('/user/email-sending/resend/lead-outreach', ['enabled' => '1', 'acknowledge' => '1']);
        $this->actingAs($user)->get($url)->assertOk()->assertSee('1 ready');
        $this->start($user, $f, ['provider' => 'resend', 'sender_id' => $sender->id, 'expected_ready' => 1])->assertSessionHas('success');
        $this->artisan('outreach:folder-sends');

        $email = OutboundEmail::sole();
        $this->assertSame(['resend', 'sent', 'a@alpha.example'], [$email->provider, $email->status, $email->to_email]);
        $this->assertCount(1, $this->resendCalls('POST', '/emails'));
    }

    public function test_other_accounts_folders_and_sends_are_not_reachable(): void
    {
        $user = $this->resendUser();
        $other = $this->resendUser([], ['email' => 'other@agency.example']);
        $f = $this->folderWith($other, [$this->analysed($other, 'Not Mine', 'x@x.example')]);
        $this->connect($other);
        $this->start($other, $f, ['expected_ready' => 1]);
        $send = LeadFolderSend::sole();

        $this->actingAs($user)->get('/user/campaigns/folder-send?folder_id=' . $f->id)->assertNotFound();
        $this->actingAs($user)->get('/user/campaigns/folder-sends/' . $send->id)->assertNotFound();
        $this->actingAs($user)->post("/user/campaigns/folder-sends/{$send->id}/cancel")->assertNotFound();
    }

    public function test_daily_limit_moves_the_rest_to_tomorrow_instead_of_failing(): void
    {
        $user = $this->resendUser(['resend_emails_daily' => '1']);
        [, , $sender] = $this->connectResend($user);
        $this->actingAs($user)->put('/user/email-sending/resend/lead-outreach', ['enabled' => '1', 'acknowledge' => '1']);
        $this->respondWith(self::API . '/emails', fn () => Http::response(['id' => 're_lim_1']));
        $f = $this->folderWith($user, [$this->analysed($user, 'Alpha Travel', 'a@alpha.example'), $this->analysed($user, 'Beta Tours', 'b@beta.example'), $this->analysed($user, 'Gamma Trips', 'c@gamma.example')]);
        $this->start($user, $f, ['provider' => 'resend', 'sender_id' => $sender->id, 'expected_ready' => 3])->assertSessionHas('success');
        $send = LeadFolderSend::sole();

        $this->artisan('outreach:folder-sends');          // 1st: sent (1 of 1 used)
        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends');          // 2nd: limit -> postponed, not failed

        $this->assertSame(0, $send->items()->where('status', LeadFolderSendItem::FAILED)->count());
        $this->assertSame(2, $send->items()->where('status', LeadFolderSendItem::PENDING)->count());
        $this->assertSame(LeadFolderSend::RUNNING, $send->fresh()->status);
        $waiting = $send->items()->where('status', LeadFolderSendItem::PENDING)->orderBy('due_at')->get();
        $this->assertTrue($waiting[0]->due_at->isTomorrow());
        $this->assertSame(180, (int) $waiting[0]->due_at->diffInSeconds($waiting[1]->due_at), 'Interval kept');
        $this->assertStringContainsString('tomorrow', $waiting[0]->reason);

        $this->travelTo($waiting[0]->due_at->copy()->addMinute());
        $this->artisan('outreach:folder-sends');
        $this->assertSame(2, OutboundEmail::where('status', 'sent')->count(), 'Goes out once the allowance resets');
    }

    public function test_not_sent_emails_can_be_retried_from_the_send_page(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $this->gmailAccepts();
        $f = $this->folderWith($user, [$this->analysed($user, 'Alpha Travel', 'a@alpha.example'), $this->analysed($user, 'Beta Tours', 'b@beta.example')]);
        $this->start($user, $f);
        $send = LeadFolderSend::sole();
        $send->items()->update(['status' => LeadFolderSendItem::FAILED, 'reason' => 'This would exceed your plan limit for Resend emails per day (50 of 50 used).']);
        $send->forceFill(['status' => LeadFolderSend::COMPLETED, 'finished_at' => now()])->save();

        $this->actingAs($user)->get("/user/campaigns/folder-sends/{$send->id}")->assertOk()->assertSee('Retry 2 not sent');
        $this->actingAs($user)->post("/user/campaigns/folder-sends/{$send->id}/retry")->assertSessionHas('success');

        $this->assertSame(LeadFolderSend::RUNNING, $send->fresh()->status);
        $this->assertSame(2, $send->items()->where('status', LeadFolderSendItem::PENDING)->count());
        $this->artisan('outreach:folder-sends');
        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends');
        $this->assertSame(2, OutboundEmail::where('status', 'sent')->count());
        $this->assertSame(LeadFolderSend::COMPLETED, $send->fresh()->status);

        $other = $this->resendUser();
        $this->actingAs($other)->post("/user/campaigns/folder-sends/{$send->id}/retry")->assertNotFound();
    }

    public function test_skipped_leads_analysed_later_and_new_folder_leads_can_be_started(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $this->gmailAccepts();
        $a = $this->analysed($user, 'Alpha Travel', 'a@alpha.example');
        $b = $this->analysed($user, 'Beta Tours', 'b@beta.example');
        $f = $this->folderWith($user, [$a, $b]);
        $b->forceFill(['is_current' => false])->save();   // Beta has no AI email yet
        $this->start($user, $f, ['expected_ready' => 1])->assertSessionHas('success');
        $send = LeadFolderSend::sole();
        $this->artisan('outreach:folder-sends');
        $this->assertSame(LeadFolderSend::COMPLETED, $send->fresh()->status);
        $this->assertSame('No AI email yet (analyse this lead in AI Outreach)', LeadFolderSendItem::where('recipient', 'b@beta.example')->value('reason'));

        // Later: Beta gets analysed, and a new analysed lead is added to the folder
        $b->forceFill(['is_current' => true])->save();
        $c = $this->analysed($user, 'Gamma Trips', 'c@gamma.example');
        $f->leads()->attach($c->saved_lead_id);
        \Illuminate\Support\Facades\Cache::flush();

        $this->actingAs($user)->get("/user/campaigns/folder-sends/{$send->id}")->assertOk()->assertSee('Start 2 skipped')->assertSee('Gamma Trips');
        $this->assertSame(3, $send->fresh()->total);
        $this->actingAs($user)->post("/user/campaigns/folder-sends/{$send->id}/start-skipped")->assertSessionHas('success');

        $this->assertSame(LeadFolderSend::RUNNING, $send->fresh()->status);
        $this->assertSame(AiEmailDraft::REVIEW_APPROVED, $c->fresh()->review_status);
        $this->artisan('outreach:folder-sends');
        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends');
        $this->assertEqualsCanonicalizing(['a@alpha.example', 'b@beta.example', 'c@gamma.example'], OutboundEmail::where('status', 'sent')->pluck('to_email')->all());

        // Nothing is sent twice
        $this->actingAs($user)->post("/user/campaigns/folder-sends/{$send->id}/start-skipped")->assertSessionHas('success');
        $this->assertSame(0, $send->items()->where('status', LeadFolderSendItem::PENDING)->count());
        $this->assertSame(3, OutboundEmail::count());
    }

    public function test_one_message_runs_send_the_same_message_to_leads_added_later(): void
    {
        $user = $this->resendUser();
        $this->connect($user);
        $this->gmailAccepts();
        $f = $this->folderWith($user, [$this->analysed($user, 'Alpha Travel', 'a@alpha.example')]);
        $this->start($user, $f, ['expected_ready' => 1, 'message' => 'custom', 'subject' => 'Hi {{business_name}}', 'body' => 'Hello {{business_name}}, quick idea.']);
        $send = LeadFolderSend::sole();
        $this->artisan('outreach:folder-sends');

        $c = $this->draftFor($user, [], ['name' => 'Gamma Trips', 'email' => 'c@gamma.example']); // not analysed: fine for one message
        $f->leads()->attach($c->saved_lead_id);
        \Illuminate\Support\Facades\Cache::flush();
        $this->actingAs($user)->get("/user/campaigns/folder-sends/{$send->id}")->assertSee('Start 1 skipped');
        $this->actingAs($user)->post("/user/campaigns/folder-sends/{$send->id}/start-skipped");
        $this->travel(3)->minutes();
        $this->artisan('outreach:folder-sends');

        $email = OutboundEmail::where('to_email', 'c@gamma.example')->sole();
        $this->assertSame('Hi Gamma Trips', $email->subject);
    }
}
