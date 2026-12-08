<?php

namespace Tests\Feature\EmailTracking;

use App\Models\AiEmailDraft;
use App\Models\EmailFollowUp;
use App\Services\Ai\AiRequest;
use App\Services\EmailTracking\FollowUpDraftService;

/** "Send follow-up" from a reminder: A) AI writes it, B) template; approve; send; reminder closes. */
class FollowUpSendTest extends TrackingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['email_tracking.auto_follow_up_days' => 3]);
    }

    /** A first email sent from the app, which creates the reminder automatically. */
    private function reminder(array $features = []): array
    {
        $user = $this->trackingSender(array_merge(['ai_sales_profile_enabled' => '1'], $features));
        $this->connect($user);
        $first = $this->sendDraft($user, $this->draftFor($user));
        $followUp = EmailFollowUp::where('outbound_email_id', $first->id)->sole();

        return [$user, $first, $followUp];
    }

    public function test_template_follow_up_is_approved_sent_and_closes_the_reminder(): void
    {
        [$user, $first, $followUp] = $this->reminder();

        $this->actingAs($user)->get(route('user.email-follow-ups.index'))->assertOk()
            ->assertSee('data-testid="send-follow-up"', false);
        $this->actingAs($user)->get(route('user.email-follow-ups.compose', $followUp->id))->assertOk()
            ->assertSee('A · Write with AI')->assertSee('B · Use a template')->assertSee($first->subject);

        // B: template
        $this->actingAs($user)->post(route('user.email-follow-ups.compose.write', $followUp->id), ['mode' => 'template'])
            ->assertRedirect(route('user.email-follow-ups.compose', $followUp->id));
        $draft = AiEmailDraft::where('prompt_version', FollowUpDraftService::VERSION_TEMPLATE)->sole();
        $this->assertSame('Re: A quick idea for your clinic', $draft->subject);
        $this->assertFalse($draft->is_current);
        $this->assertSame('draft', $draft->review_status);
        $this->assertStringContainsString('follow up on the email I sent', $draft->body);

        // The lead's main AI Outreach draft is untouched
        $this->assertTrue(AiEmailDraft::find($first->draft_id)->is_current);

        // Edit + approve in one step
        $this->actingAs($user)->put(route('user.email-follow-ups.compose.save', $followUp->id), [
            'subject' => 'Re: A quick idea for your clinic',
            'body' => "Hi there,\n\nJust checking in on my last email. Would a short call help?\n\nAyesha",
        ])->assertRedirect();
        $draft->refresh();
        $this->assertSame('approved', $draft->review_status);
        $this->assertTrue($draft->user_edited);

        $this->actingAs($user)->get(route('user.email-follow-ups.compose', $followUp->id))->assertOk()->assertSee('Review & send', false);

        // Send through the normal Gmail flow: the reminder is done, and a new one is set for later
        $this->sendDraft($user, $draft, null, '18c0ffe2');
        $this->assertSame('completed', $followUp->fresh()->status);
        $this->assertStringContainsString('Follow-up email sent', $followUp->fresh()->notes);
        $this->assertSame(1, EmailFollowUp::where('status', 'open')->count());
    }

    public function test_ai_writes_the_follow_up_from_the_earlier_email(): void
    {
        [$user, $first, $followUp] = $this->reminder();
        $this->fakeAi(fn (AiRequest $r) => json_encode([
            'subject' => 'Re: A quick idea for your clinic',
            'greeting' => 'Hi Smile Dental team,',
            'body' => 'I wanted to check if you saw my note about family care bookings. If it helps, I can share a short example. If now is not a good time, just let me know.',
        ]));

        $this->actingAs($user)->post(route('user.email-follow-ups.compose.write', $followUp->id), ['mode' => 'ai'])
            ->assertRedirect(route('user.email-follow-ups.compose', $followUp->id))->assertSessionHas('success');

        $draft = AiEmailDraft::where('prompt_version', FollowUpDraftService::VERSION_AI)->sole();
        $this->assertStringStartsWith('Hi Smile Dental team,', $draft->body);
        $this->assertSame($followUp->id, $draft->evidence_snapshot['follow_up_id']);
        // The prompt carried the earlier email
        $prompt = json_encode(end($this->aiRequests)->messages);
        $this->assertStringContainsString('A quick idea for your clinic', $prompt);
        $this->assertStringContainsString('family care', $prompt);

        // Writing again with the template replaces the unsent AI draft
        $this->actingAs($user)->post(route('user.email-follow-ups.compose.write', $followUp->id), ['mode' => 'template']);
        $this->assertSame('discarded', $draft->fresh()->review_status);
        $this->assertSame(FollowUpDraftService::VERSION_TEMPLATE, app(FollowUpDraftService::class)->draftFor($followUp)->prompt_version);
    }

    public function test_without_the_ai_add_on_only_the_template_is_offered(): void
    {
        [$user, , $followUp] = $this->reminder(['ai_sales_profile_enabled' => '0']);

        $this->actingAs($user)->get(route('user.email-follow-ups.compose', $followUp->id))->assertOk()
            ->assertSee('AI writing needs the AI Outreach add-on')->assertDontSee('data-testid="follow-up-ai"', false);
        $this->actingAs($user)->post(route('user.email-follow-ups.compose.write', $followUp->id), ['mode' => 'ai'])->assertSessionHas('error');
        $this->assertSame(0, AiEmailDraft::where('prompt_version', FollowUpDraftService::VERSION_AI)->count());
    }

    public function test_another_account_cannot_open_the_reminder(): void
    {
        [, , $followUp] = $this->reminder();
        $other = $this->trackingSender();

        $this->actingAs($other)->get(route('user.email-follow-ups.compose', $followUp->id))->assertNotFound();
        $this->actingAs($other)->post(route('user.email-follow-ups.compose.write', $followUp->id), ['mode' => 'template'])->assertNotFound();
    }
}
