<?php

namespace Tests\Feature\AiOutreach;

use App\Models\AiAnalysisBatch;
use App\Models\AiEmailDraft;
use App\Models\AiLeadAnalysis;
use App\Models\LeadFolder;
use App\Models\User;
use App\Services\Ai\Outreach\ExternalAnalysis;

/** Analysis and emails written by the user's own AI agent, saved like a built-in analysis. */
class ExternalAnalysisTest extends OutreachTestCase
{
    private function entry(array $over = []): array
    {
        return array_merge([
            'business_summary' => 'A family dental clinic.',
            'opportunity' => 'They only take bookings by phone.',
            'needs' => "Online booking\nMore reviews",
            'offer_id' => 0,
            'subject' => 'Online booking for your clinic',
            'message' => "Hi there,\n\nI saw that your clinic takes bookings by phone only. Would a short call help?",
        ], $over);
    }

    private function save(User $user, array $data)
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        return $this->actingAs($user)->from(route('user.ai-outreach.external'))->post(route('user.ai-outreach.external.store'), $data);
    }

    private function assertNothingSaved(): void
    {
        $this->assertSame([0, 0, 0, 0], [AiAnalysisBatch::count(), AiLeadAnalysis::count(), AiEmailDraft::count(), LeadFolder::count()]);
    }

    public function test_page_shows_leads_without_an_analysis_and_the_instructions(): void
    {
        $user = $this->seller();
        $offer = $this->offerFor($user);
        $lead = $this->leadFor($user, ['name' => 'Smile Dental', 'website' => 'https://smile.example']);
        $this->leadFor($user, ['name' => 'Won Already', 'contact_status' => 'converted']);
        $done = $this->leadFor($user, ['name' => 'Done Before']);
        AiLeadAnalysis::create(['owner_user_id' => $user->id, 'created_by_user_id' => $user->id, 'saved_lead_id' => $done->id, 'status' => 'completed', 'stage' => 'done']);

        $this->actingAs($user)->get(route('user.ai-outreach.external'))->assertOk()
            ->assertSee('Smile Dental')->assertSee('https://smile.example')->assertSee("offer_id {$offer->id}")->assertSee('Pixel Studio')
            ->assertDontSee('Won Already')->assertDontSee('Done Before');
        // Chosen leads are always shown, also when analysed before
        $this->get(route('user.ai-outreach.external', ['leads' => $done->id]))->assertOk()->assertSee('Done Before')->assertDontSee('Smile Dental');

        $this->get(route('user.leads'))->assertOk()->assertSee('data-testid="own-agent"', false);
        $this->get(route('user.ai-outreach.index'))->assertOk()->assertSee(route('user.ai-outreach.external'));
    }

    public function test_form_save_gives_the_same_label_and_a_draft_without_using_our_ai(): void
    {
        $user = $this->seller(['ai_audits_monthly' => '0', 'ai_email_drafts_monthly' => '0']);
        $offer = $this->offerFor($user);
        $lead = $this->leadFor($user, ['email' => null, 'website' => 'https://smile.example']);
        $blank = $this->leadFor($user, ['name' => 'Left Empty']);

        $response = $this->save($user, ['folder_name' => 'Clinics', 'items' => [
            $lead->id => $this->entry(['offer_id' => $offer->id, 'email' => 'Info@Smile.example']),
            $blank->id => ['business_summary' => '', 'offer_id' => '0', 'message' => ''],
        ]]);
        $batch = AiAnalysisBatch::sole();
        $response->assertRedirect(route('user.ai-outreach.batch', $batch->id));

        $analysis = AiLeadAnalysis::sole();
        $this->assertSame(['completed', $lead->id, $offer->id], [$analysis->status, $analysis->saved_lead_id, $analysis->recommended_offer_id]);
        $this->assertSame(['Online booking', 'More reviews'], array_column($analysis->likely_needs, 'need'));
        $draft = AiEmailDraft::sole();
        $this->assertTrue((bool) $draft->is_current);
        $this->assertSame('draft', $draft->review_status);
        $this->assertStringEndsWith("Ayesha Khan\nPixel Studio", $draft->body);
        $this->assertSame('info@smile.example', $lead->fresh()->email);
        $this->assertSame([$lead->id], LeadFolder::sole()->leads()->pluck('saved_leads.id')->all());
        $this->assertSame([], $this->aiRequests);

        $this->get(route('user.ai-outreach.batch', $batch->id))->assertOk()->assertSee('These leads are in the folder')
            ->assertDontSee('Set up campaign'); // this plan has no email sending
        $this->get(route('user.ai-outreach.analysis', $analysis->id))->assertOk()->assertSee('They only take bookings by phone.')->assertSee('Analysed by your AI agent');
        $leads = $this->get(route('user.leads'))->assertOk();
        $this->assertSame(1, substr_count($leads->getContent(), 'data-testid="ai-analyzed-badge"'));
    }

    public function test_pasted_json_replaces_the_old_draft_and_does_not_sign_twice(): void
    {
        $user = $this->seller();
        $lead = $this->leadFor($user, ['email' => 'old@smile.example']);
        $this->save($user, ['items' => [$lead->id => $this->entry()]])->assertSessionHasNoErrors();

        $json = json_encode([$this->entry(['lead_id' => $lead->id, 'needs' => ['A', 'B'], 'email' => 'new@smile.example',
            'message' => "Hi there,\n\nA second and better message for you.\n\nRegards,\nAyesha Khan"])]);
        $this->save($user, ['answer' => "Here you go:\n```json\n{$json}\n```"])->assertSessionHasNoErrors();

        $draft = AiEmailDraft::where('is_current', true)->sole();
        $this->assertStringContainsString('second and better', $draft->body);
        $this->assertSame(1, substr_count($draft->body, 'Ayesha Khan'));
        $this->assertSame('old@smile.example', $lead->fresh()->email, 'a known address is never replaced');
    }

    public function test_answer_formats(): void
    {
        $one = ['lead_id' => 5, 'needs' => ['a', 'b']];
        $j = json_encode($one);
        foreach (["[$j]", $j, "```json\n$j\n```", "Sure!\n{\"leads\": [$j]}\nDone", "```\n[$j]\n```"] as $answer) {
            $this->assertSame([$one], ExternalAnalysis::parse($answer), $answer);
        }
        foreach (['', 'no json', '[]', '["a"]', '{"a":1}', '[{"lead_id": 5'] as $answer) {
            $this->assertNull(ExternalAnalysis::parse($answer), $answer);
        }
    }

    public function test_any_problem_saves_nothing_and_names_the_lead(): void
    {
        $user = $this->seller();
        $good = $this->leadFor($user);
        $bad = $this->leadFor($user, ['name' => 'Bad Entry']);
        $foreign = $this->leadFor($this->seller(), ['name' => 'Secret Lead']);
        $foreignOffer = $this->offerFor(User::find($foreign->user_id));

        foreach ([['message' => 'Hi [Name], here is a longer message for you.'], ['subject' => ''], ['business_summary' => ''], ['opportunity' => ''],
            ['message' => 'short'], ['offer_id' => $foreignOffer->id], ['email' => 'nope'], ['message' => ['x']]] as $over) {
            $this->save($user, ['folder_name' => 'F', 'items' => [$good->id => $this->entry(), $bad->id => $this->entry($over)]])->assertSessionHasErrors('items');
            $this->assertStringContainsString('Bad Entry', implode(' ', session('errors')->all()));
            $this->assertNothingSaved();
        }

        $this->save($user, ['items' => [$foreign->id => $this->entry()]])->assertSessionHasErrors('items');
        $this->assertStringNotContainsString('Secret Lead', implode(' ', session('errors')->all()));
        $twice = $this->entry(['lead_id' => $good->id]);
        $this->save($user, ['answer' => json_encode([$twice, $twice])])->assertSessionHasErrors('items');
        $this->save($user, ['answer' => 'sorry, I cannot'])->assertSessionHasErrors('answer');
        $this->save($user, [])->assertSessionHasErrors('items');
        $this->assertNothingSaved();
        $this->get(route('user.ai-outreach.external', ['leads' => $foreign->id]))->assertOk()->assertDontSee('Secret Lead');
    }

    public function test_lead_being_analysed_is_refused(): void
    {
        $user = $this->seller();
        $lead = $this->leadFor($user);
        AiLeadAnalysis::create(['owner_user_id' => $user->id, 'created_by_user_id' => $user->id, 'saved_lead_id' => $lead->id, 'status' => 'analyzing']);
        $this->save($user, ['items' => [$lead->id => $this->entry()]])->assertSessionHasErrors('items');
        $this->assertSame(0, AiEmailDraft::count());
    }

    public function test_plan_without_ai_outreach_is_refused_and_text_is_escaped(): void
    {
        $blocked = $this->seller(['ai_sales_profile_enabled' => 'false']);
        $lead = $this->leadFor($blocked);
        $this->assertNotSame(200, $this->actingAs($blocked)->get(route('user.ai-outreach.external'))->status());
        $this->save($blocked, ['items' => [$lead->id => $this->entry()]]);
        $this->assertNothingSaved();

        $user = $this->seller();
        $x = '<script>alert(1)</script>';
        $lead = $this->leadFor($user, ['name' => "Evil {$x}", 'website' => 'javascript:alert(1)']);
        $this->actingAs($user)->get(route('user.ai-outreach.external'))->assertOk()->assertDontSee($x, false)->assertDontSee('href="javascript:', false);
        $this->save($user, ['folder_name' => $x, 'items' => [$lead->id => $this->entry(['business_summary' => $x, 'subject' => "Hey {$x}"])]])->assertSessionHasNoErrors();
        $this->get(route('user.ai-outreach.batch', AiAnalysisBatch::sole()->id))->assertOk()->assertDontSee($x, false);
        $this->get(route('user.ai-outreach.analysis', AiLeadAnalysis::sole()->id))->assertOk()->assertDontSee($x, false);
    }
}
