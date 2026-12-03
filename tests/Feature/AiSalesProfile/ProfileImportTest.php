<?php

namespace Tests\Feature\AiSalesProfile;

use App\Models\AiUsageLog;
use App\Models\User;
use App\Models\UserOffer;
use App\Models\UserSalesProfile;
use App\Services\Ai\AiRequest;
use App\Services\Ai\AiResponse;
use App\Services\Ai\Contracts\AiClient;
use App\Services\SalesProfile\ProfileDocument;
use App\Services\SalesProfile\ProfileTemplate;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Security\SecurityTestCase;

class ProfileImportTest extends SecurityTestCase
{
    private array $aiAnswers = [];
    public int $aiCalls = 0;

    private function seedProfile(User $owner): void
    {
        $p = UserSalesProfile::forOwner($owner);
        $p->fill([
            'company_name' => 'Pixel Growth', 'description' => "Fast websites.\nFor local shops.", 'website' => 'https://pixel.example',
            'portfolio_urls' => ['https://pixel.example/work'], 'target_industries' => ['Dentists', 'Restaurants'],
            'target_locations' => ['Lahore'], 'language' => 'en', 'tone' => 'friendly', 'sender_name' => 'Ayesha',
            'sender_postal_address' => '1 Main Road, Lahore', 'signature' => "Ayesha\nFounder", 'ai_instructions' => 'Short emails.',
        ]);
        $p->owner_user_id = $owner->id;
        $p->save();
        foreach ([['skill', 'Laravel Development'], ['skill', 'WordPress Development'], ['skill', 'PHP Development'], ['service', 'Website redesign'], ['offer', 'Free audit']] as $i => [$type, $title]) {
            $o = new UserOffer(['type' => $type, 'title' => $title, 'description' => $type === 'service' ? 'New site in 2 weeks' : null, 'price_hint' => $type === 'service' ? '$900' : null, 'is_active' => true, 'sort_order' => $i]);
            $o->owner_user_id = $owner->id;
            $o->save();
        }
    }

    private function exportText(User $user): string
    {
        $res = $this->actingAs($user)->get(route('user.ai-profile.export', 'txt'))->assertOk();
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));

        return $res->getContent();
    }

    private function upload(User $user, string $content, string $name = 'profile.txt')
    {
        return $this->actingAs($user)->post(route('user.ai-profile.import'), [
            'profile_file' => UploadedFile::fake()->createWithContent($name, $content),
        ]);
    }

    private function fakeAi(bool $configured = true): void
    {
        $test = $this;
        $this->app->instance(AiClient::class, new class($configured, $test) implements AiClient {
            public function __construct(private bool $configured, private $test) {}
            public function name(): string { return 'fake'; }
            public function model(): ?string { return 'fake-model'; }
            public function isConfigured(): bool { return $this->configured; }
            public function complete(AiRequest $request): AiResponse { return $this->test->nextAi($request); }
        });
    }

    public function nextAi(AiRequest $request): AiResponse
    {
        $this->aiCalls++;
        $this->assertStringContainsString('<document>', $request->messages[0]['content']);

        return new AiResponse(json_encode(array_shift($this->aiAnswers)), 'fake-model', 'end_turn', 100, 50);
    }

    // ── Export ───────────────────────────────────────────────────────────

    public function test_export_contains_every_section_and_value(): void
    {
        $user = $this->makeSubscribedUser();
        $this->seedProfile($user);

        $text = $this->exportText($user);
        foreach (['[BUSINESS DETAILS]', '[TARGET AUDIENCE]', '[OUTREACH PREFERENCES]', '[SKILLS]', '[SERVICES]', '[OFFERS]',
            'Company name: Pixel Growth', '- Dentists', 'Tone: Friendly', 'Laravel Development', '--- Service ---', 'Title: Website redesign', 'Price: $900', 'Title: Free audit'] as $needle) {
            $this->assertStringContainsString($needle, $text);
        }
    }

    public function test_word_export_round_trips_through_the_reader(): void
    {
        $user = $this->makeSubscribedUser();
        $this->seedProfile($user);

        $res = $this->actingAs($user)->get(route('user.ai-profile.export', 'docx'))->assertOk();
        $this->assertStringStartsWith('PK', $res->getContent());
        $path = tempnam(sys_get_temp_dir(), 't') . '.docx';
        file_put_contents($path, $res->getContent());

        $text = ProfileDocument::toText($path, 'docx');
        $this->assertTrue(ProfileTemplate::looksLikeTemplate($text));
        $parsed = ProfileTemplate::parse($text);
        $this->assertSame('Pixel Growth', $parsed['profile']['company_name']);
        $this->assertSame("Fast websites.\nFor local shops.", $parsed['profile']['description']);
        $this->assertSame(['Dentists', 'Restaurants'], $parsed['profile']['target_industries']);
        $this->assertContains('Laravel Development', $parsed['skills']);
        $this->assertSame('Website redesign', $parsed['services'][0]['title']);
        $this->assertSame('$900', $parsed['services'][0]['price_hint']);
    }

    public function test_team_member_can_download_but_not_upload(): void
    {
        $company = $this->makeSubscribedUser(['user_type' => 'company']);
        $this->seedProfile($company);
        $member = $this->makeUser(['company_id' => $company->id]);

        $text = $this->exportText($member);
        $this->assertStringContainsString('Pixel Growth', $text);
        $this->upload($member, str_replace('Pixel Growth', 'Hijacked', $text))->assertForbidden();
        $this->assertSame('Pixel Growth', UserSalesProfile::where('owner_user_id', $company->id)->value('company_name'));
    }

    // ── Template upload ──────────────────────────────────────────────────

    public function test_edited_template_shows_preview_then_applies(): void
    {
        $user = $this->makeSubscribedUser();
        $this->seedProfile($user);

        $text = $this->exportText($user);
        $text = str_replace('Company name: Pixel Growth', 'Company name: Pixel Growth Studio', $text);
        $text = str_replace('Tone: Friendly', 'Tone: Formal', $text);
        $text = str_replace("- Restaurants", "- Restaurants\r\n- Gyms", $text);
        $text = str_replace('- PHP Development', '- Shopify Store Development', $text);          // swap a skill
        $text = str_replace('Price: $900', 'Price: $1,200', $text);
        $text = str_replace("[OFFERS]", "[OFFERS]\r\n--- Offer ---\r\nTitle: Spring deal\r\nPrice: 20% off\r\nActive: No\r\nDescription:\r\nTwo lines\r\nof text", $text);

        $this->upload($user, $text)->assertRedirect(route('user.ai-profile.import.preview'));
        $this->assertSame('Pixel Growth', UserSalesProfile::where('owner_user_id', $user->id)->value('company_name')); // not saved yet

        $this->actingAs($user)->get(route('user.ai-profile.import.preview'))->assertOk()
            ->assertSee('Review the import')->assertSee('Pixel Growth Studio')->assertSee('Spring deal')
            ->assertSee('Will be removed')->assertSee('PHP Development');

        $this->actingAs($user)->post(route('user.ai-profile.import.apply'), ['remove' => 1])
            ->assertRedirect(route('user.ai-profile.index'))->assertSessionHas('success');

        $p = UserSalesProfile::where('owner_user_id', $user->id)->first();
        $this->assertSame('Pixel Growth Studio', $p->company_name);
        $this->assertSame('formal', $p->tone);
        $this->assertSame(['Dentists', 'Restaurants', 'Gyms'], $p->target_industries);
        $this->assertSame("Ayesha\nFounder", $p->signature);
        $skills = UserOffer::ownedBy($user)->where('type', 'skill')->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Laravel Development', 'WordPress Development', 'Shopify Store Development'], $skills);
        $this->assertSame('$1,200', UserOffer::ownedBy($user)->where('title', 'Website redesign')->value('price_hint'));
        $deal = UserOffer::ownedBy($user)->where('title', 'Spring deal')->first();
        $this->assertFalse($deal->is_active);
        $this->assertSame("Two lines\nof text", $deal->description);
        $this->assertNotNull(UserOffer::ownedBy($user)->where('title', 'Free audit')->first());
        $this->assertSame(0, AiUsageLog::count()); // the template never uses AI
    }

    public function test_unchecking_remove_keeps_items_missing_from_the_file(): void
    {
        $user = $this->makeSubscribedUser();
        $this->seedProfile($user);
        $text = str_replace('- PHP Development', '- Shopify Store Development', $this->exportText($user));

        $this->upload($user, $text);
        $this->actingAs($user)->get(route('user.ai-profile.import.preview', ['remove' => 0]))->assertOk()->assertSee('Kept (not in file)');
        $this->actingAs($user)->post(route('user.ai-profile.import.apply'), ['remove' => 0])->assertRedirect();

        $this->assertSame(4, UserOffer::ownedBy($user)->where('type', 'skill')->count());
    }

    public function test_bad_values_become_warnings_not_errors(): void
    {
        $user = $this->makeSubscribedUser();
        $this->seedProfile($user);
        $text = $this->exportText($user);
        $text = str_replace('Website: https://pixel.example', 'Website: javascript:alert(1)', $text);
        $text = str_replace('Tone: Friendly', 'Tone: Angry', $text);
        $text = str_replace('- Laravel Development', "- Laravel Development\r\n- Underwater Basket Weaving", $text);

        $this->upload($user, $text);
        $this->actingAs($user)->get(route('user.ai-profile.import.preview'))->assertOk()
            ->assertSee('not a valid web address')->assertSee('Underwater Basket Weaving')->assertSee('is not one of the options');
        $this->actingAs($user)->post(route('user.ai-profile.import.apply'), ['remove' => 1]);

        $p = UserSalesProfile::where('owner_user_id', $user->id)->first();
        $this->assertSame('https://pixel.example', $p->website);
        $this->assertSame('friendly', $p->tone);
    }

    public function test_one_user_cannot_apply_another_users_pending_import(): void
    {
        $alice = $this->makeSubscribedUser();
        $this->seedProfile($alice);
        $bob = $this->makeSubscribedUser();

        $this->upload($alice, str_replace('Pixel Growth', 'Alice New', $this->exportText($alice)));
        $pending = session('ai_profile_import');
        $this->actingAs($bob)->withSession(['ai_profile_import' => $pending])
            ->post(route('user.ai-profile.import.apply'))->assertRedirect(route('user.ai-profile.index'))->assertSessionHas('error');
        $this->assertNull(UserSalesProfile::where('owner_user_id', $bob->id)->first());
    }

    public function test_rejects_old_doc_and_other_files(): void
    {
        $user = $this->makeSubscribedUser();
        $this->upload($user, 'x', 'profile.doc')->assertSessionHas('error');
        $this->upload($user, 'x', 'profile.exe')->assertSessionHas('error');
        $this->upload($user, '   ', 'empty.txt')->assertSessionHas('error');
    }

    // ── Free-form document (AI) ──────────────────────────────────────────

    public function test_free_form_document_is_read_by_ai_and_only_fills_found_values(): void
    {
        $user = $this->makeSubscribedUser([], ['ai_profile_imports_monthly' => '5']);
        $this->seedProfile($user);
        $this->fakeAi();
        $this->aiAnswers[] = [
            'company_name' => 'BrightSmile Dental Marketing', 'description' => 'We market dental clinics.', 'website' => 'brightsmile.example',
            'portfolio_urls' => [], 'target_industries' => ['Dentists', 'Orthodontists'], 'target_locations' => ['Texas'],
            'language' => 'en', 'tone' => '', 'sender_name' => '', 'sender_postal_address' => '', 'signature' => '', 'ai_instructions' => '',
            'skills' => ['Local SEO', 'Made Up Skill'], 'services' => [['title' => 'Dental SEO', 'description' => 'Rank on Google Maps', 'price_hint' => '$500/mo', 'ideal_for' => 'Clinics']],
            'offers' => [],
        ];

        $this->upload($user, "BrightSmile Dental Marketing\nWe help dental clinics get more patients.", 'brochure.txt')
            ->assertRedirect(route('user.ai-profile.import.preview'));
        $this->assertSame(1, $this->aiCalls);
        $this->actingAs($user)->get(route('user.ai-profile.import.preview'))->assertOk()->assertSee('Read by AI')->assertSee('Made Up Skill');
        $this->actingAs($user)->post(route('user.ai-profile.import.apply'), ['remove' => 0]);

        $p = UserSalesProfile::where('owner_user_id', $user->id)->first();
        $this->assertSame('BrightSmile Dental Marketing', $p->company_name);
        $this->assertSame('https://brightsmile.example', $p->website);
        $this->assertSame('friendly', $p->tone);              // not in the document → unchanged
        $this->assertSame("Ayesha\nFounder", $p->signature);  // not in the document → unchanged
        $this->assertNotNull(UserOffer::ownedBy($user)->where('title', 'Dental SEO')->first());
        $this->assertNotNull(UserOffer::ownedBy($user)->where('title', 'Free audit')->first());  // never removed by default
        $this->assertSame(1, AiUsageLog::where('feature', 'profile_import')->count());
    }

    public function test_free_form_document_without_ai_asks_for_the_template(): void
    {
        $user = $this->makeSubscribedUser();
        $this->fakeAi(configured: false);

        $this->upload($user, 'Some brochure text', 'brochure.txt')
            ->assertRedirect(route('user.ai-profile.index'))->assertSessionHas('error');
        $this->assertSame(0, $this->aiCalls);
    }

    public function test_profile_page_shows_download_and_upload(): void
    {
        $user = $this->makeSubscribedUser();
        $this->actingAs($user)->get(route('user.ai-profile.index'))->assertOk()
            ->assertSee('Fill your profile from a file')->assertSee(route('user.ai-profile.export', 'docx'), false)
            ->assertSee(route('user.ai-profile.import'), false);
    }

    // ── "Copy AI prompt" ─────────────────────────────────────────────────

    public function test_profile_page_has_the_ai_prompt_with_format_and_skill_list(): void
    {
        $user = $this->makeSubscribedUser();
        $res = $this->actingAs($user)->get(route('user.ai-profile.index'))->assertOk()
            ->assertSee('Copy AI prompt')->assertSee('Build your profile with any AI');
        $prompt = ProfileTemplate::aiPrompt();
        foreach (['STEP 1: MY DETAILS', 'REFERENCE FILE', '[BUSINESS DETAILS]', '[OFFERS]', '--- Service ---', 'Laravel Development', 'Short & direct'] as $needle) {
            $this->assertStringContainsString($needle, $prompt);
        }
        $res->assertSee('STEP 1: MY DETAILS');
    }

    public function test_team_member_does_not_get_the_prompt_button(): void
    {
        $company = $this->makeSubscribedUser(['user_type' => 'company']);
        $member = $this->makeUser(['company_id' => $company->id]);
        $this->actingAs($member)->get(route('user.ai-profile.index'))->assertOk()->assertDontSee('data-testid="ai-prompt-open"', false);
    }

    public function test_a_chatbot_answer_with_markdown_is_read_like_the_template(): void
    {
        $user = $this->makeSubscribedUser();
        $answer = <<<TXT
Here is your profile:

```text
CUSTOMER NEAR ME - AI SALES PROFILE

## [BUSINESS DETAILS]
**Company name:** Karachi Web Studio
**Website:** karachiweb.example
**Portfolio links:**
- https://karachiweb.example/work
**Description:**
We build fast websites for clinics.
We also run Google Ads.

**[TARGET AUDIENCE]**
Target industries:
- Dental clinics
- Physiotherapy clinics
Target locations:
- Karachi (Pakistan)

[OUTREACH PREFERENCES]
Language: English
Tone: Friendly
Sender name: Bilal Ahmed
Postal address:
Signature:
Bilal Ahmed
Founder | Karachi Web Studio
AI instructions:
Keep emails under 110 words.

[SKILLS]
- WordPress Development
- Local SEO
- Landing Page Development

[SERVICES]
--- Service ---
Title: Clinic website
Price: From $600
Ideal for: Clinics without online booking
Active: Yes
Description:
A fast, mobile website with online booking.

[OFFERS]
--- Offer ---
Title: Free website check
Price: Free
Ideal for:
Active: Yes
Description: A 10-point review of your current site.
```
TXT;

        $this->upload($user, $answer, 'chatgpt-answer.txt')->assertRedirect(route('user.ai-profile.import.preview'));
        $this->actingAs($user)->get(route('user.ai-profile.import.preview'))->assertOk()->assertSee('Read from your profile file');
        $this->actingAs($user)->post(route('user.ai-profile.import.apply'), ['remove' => 1])->assertSessionHas('success');

        $p = UserSalesProfile::where('owner_user_id', $user->id)->first();
        $this->assertSame('Karachi Web Studio', $p->company_name);
        $this->assertSame('https://karachiweb.example', $p->website);
        $this->assertSame("We build fast websites for clinics.\nWe also run Google Ads.", $p->description);
        $this->assertSame(['Dental clinics', 'Physiotherapy clinics'], $p->target_industries);
        $this->assertSame('friendly', $p->tone);
        $this->assertSame("Bilal Ahmed\nFounder | Karachi Web Studio", $p->signature);
        $this->assertSame(3, UserOffer::ownedBy($user)->where('type', 'skill')->count());
        $this->assertSame('From $600', UserOffer::ownedBy($user)->where('title', 'Clinic website')->value('price_hint'));
        $this->assertSame('A 10-point review of your current site.', UserOffer::ownedBy($user)->where('title', 'Free website check')->value('description'));
        $this->assertSame(0, AiUsageLog::count());
    }
}
