<?php

namespace Tests\Feature\Resend;

use App\Models\ConnectedEmailAccount;
use App\Models\OutboundEmail;
use App\Models\ResendDomain;
use App\Models\ResendIntegration;
use App\Models\ResendSender;
use App\Support\EmailAccountLimits;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

/** Several Gmail and Resend accounts, limited per package (gmail_accounts_limit / resend_accounts_limit, max 5). */
class MultipleAccountsTest extends ResendTestCase
{
    private function startGmail($user, array $data = []): string
    {
        $this->actingAs($user)->post('/user/email-sending/google/connect', $data)->assertRedirect();

        return session('gmail_oauth')['state'];
    }

    private function connectGmail($user, string $email, string $sub, array $data = [])
    {
        $state = $this->startGmail($user, $data);
        $this->respond(self::TOKEN_URL, $this->tokenResponse([], ['email' => $email, 'sub' => $sub]));

        return $this->get("/user/email-sending/google/callback?state={$state}&code=c");
    }

    public function test_limits_default_to_one_and_never_exceed_five(): void
    {
        $this->assertSame(1, EmailAccountLimits::gmail($this->resendUser()));
        $this->assertSame(3, EmailAccountLimits::gmail($this->resendUser(['gmail_accounts_limit' => '3'])));
        $this->assertSame(5, EmailAccountLimits::gmail($this->resendUser(['gmail_accounts_limit' => '50'])));
        $this->assertSame(5, EmailAccountLimits::resend($this->resendUser(['resend_accounts_limit' => 'unlimited'])));
        // The admin sees both limits in the package form
        $this->assertArrayHasKey('gmail_accounts_limit', \App\Support\PlanFeatureCatalog::FEATURES);
        $this->assertArrayHasKey('resend_accounts_limit', \App\Support\PlanFeatureCatalog::FEATURES);
    }

    public function test_user_can_connect_several_gmail_accounts_up_to_the_limit_and_pick_one_when_sending(): void
    {
        $user = $this->resendUser(['gmail_accounts_limit' => '2']);

        $this->connectGmail($user, 'first@gmail.com', 'sub-1')->assertSessionHas('success');
        $this->connectGmail($user, 'second@gmail.com', 'sub-2')->assertSessionHas('success');
        $this->assertSame(2, ConnectedEmailAccount::where('user_id', $user->id)->where('status', 'active')->count());
        $first = ConnectedEmailAccount::where('email', 'first@gmail.com')->sole();
        $second = ConnectedEmailAccount::where('email', 'second@gmail.com')->sole();
        $this->assertTrue($first->is_default);
        $this->assertFalse($second->is_default);

        // Full: no third one
        $this->actingAs($user)->post('/user/email-sending/google/connect')->assertSessionHas('error');
        $this->actingAs($user)->get('/user/email-sending')->assertOk()
            ->assertSee('2 / 2')->assertSee('first@gmail.com')->assertSee('second@gmail.com')->assertDontSee('data-testid="gmail-add"', false);

        // Send from the second (not default) Gmail
        $draft = $this->draftFor($user);
        $this->gmailAccepts();
        $this->actingAs($user)->post("/user/email-sending/drafts/{$draft->id}/send", $this->sendPayload(['connected_account_id' => $second->id]))
            ->assertSessionHasNoErrors();
        $email = OutboundEmail::where('draft_id', $draft->id)->sole();
        $this->assertSame($second->id, (int) $email->connected_account_id);
        $this->assertSame('second@gmail.com', $email->from_email);

        // Someone else's account id is refused
        $other = $this->resendUser();
        $foreign = $this->connect($other, ['email' => 'x@gmail.com', 'google_sub' => 'sub-x']);
        $draft2 = $this->draftFor($user);
        $this->actingAs($user)->post("/user/email-sending/drafts/{$draft2->id}/send", $this->sendPayload(['connected_account_id' => $foreign->id]))
            ->assertSessionHasErrors('send');

        // Make the second the default; disconnecting it moves the default back
        $this->actingAs($user)->post('/user/email-sending/google/default', ['account_id' => $second->id])->assertSessionHas('success');
        $this->assertTrue($second->fresh()->is_default);
        $this->assertFalse($first->fresh()->is_default);
        $this->respond(self::REVOKE_URL, [[], 200]);
        $this->actingAs($user)->post('/user/email-sending/google/disconnect', ['account_id' => $second->id])->assertSessionHas('success');
        $this->assertSame('disconnected', $second->fresh()->status);
        $this->assertTrue($first->fresh()->is_default);
    }

    public function test_business_can_connect_several_resend_accounts_and_each_sender_uses_its_own(): void
    {
        $user = $this->resendUser(['resend_accounts_limit' => '2']);
        [$first, , $firstSender] = $this->connectResend($user);
        $first->forceFill(['is_default' => true])->save();

        // A second, different Resend account (its own domain)
        $this->respondWith(self::API . '/domains', fn (HttpRequest $r) => Http::response(['object' => 'list', 'data' => [['id' => 'dom_2', 'name' => 'mail.clientbrand.example', 'status' => 'verified']]]));
        $this->respondWith(self::API . '/domains/dom_2', fn () => Http::response($this->domainPayload('dom_2', 'mail.clientbrand.example')));
        $this->actingAs($user)->post('/user/email-sending/resend/connect', ['api_key' => 're_secondKey_99998888', 'label' => 'Client brand'])
            ->assertRedirect();
        $this->assertSame(2, ResendIntegration::connectedFor($user)->count());
        $second = ResendIntegration::where('label', 'Client brand')->sole();
        $this->assertFalse($second->is_default);
        $this->assertSame(1, $first->fresh()->domains()->count()); // the first account is untouched

        // Full: a third account is refused
        $this->respondWith(self::API . '/domains', fn (HttpRequest $r) => Http::response(['object' => 'list', 'data' => [['id' => 'dom_3', 'name' => 'x.example', 'status' => 'verified']]]));
        $this->respondWith(self::API . '/domains/dom_3', fn () => Http::response($this->domainPayload('dom_3', 'x.example')));
        $this->actingAs($user)->post('/user/email-sending/resend/connect', ['api_key' => 're_thirdKey_77776666'])->assertSessionHasErrors('api_key');

        // The page shows both, one at a time
        $this->actingAs($user)->get('/user/email-sending/resend')->assertOk()->assertSee('2 / 2')->assertSee('Client brand');
        $this->actingAs($user)->get('/user/email-sending/resend?account=' . $second->id)->assertOk()->assertSee('mail.clientbrand.example');

        // A sender on the second account's domain sends through the second account
        $domain2 = ResendDomain::where('integration_id', $second->id)->sole();
        $sender2 = ResendSender::create(['owner_user_id' => $user->id, 'domain_id' => $domain2->id, 'from_name' => 'Ayesha', 'from_email' => 'hi@mail.clientbrand.example']);
        $draft = $this->draftFor($user);
        $this->contact($user);
        $preview = app(\App\Services\Resend\ResendSendService::class)->preview($user, $draft, $sender2->id);
        $this->assertSame($second->id, $preview['integration']->id);
        $preview = app(\App\Services\Resend\ResendSendService::class)->preview($user, $draft, $firstSender->id);
        $this->assertSame($first->id, $preview['integration']->id);

        // Disconnecting the default makes the other one the default
        $this->actingAs($user)->post('/user/email-sending/resend/disconnect', ['account' => $first->id])->assertSessionHas('success');
        $this->assertTrue($second->fresh()->is_default);
        $this->assertSame(1, ResendIntegration::connectedFor($user)->count());
    }

    public function test_on_a_one_account_plan_a_new_key_still_replaces_the_old_account(): void
    {
        $user = $this->resendUser();
        [$first] = $this->connectResend($user);
        $this->respondWith(self::API . '/domains', fn () => Http::response(['object' => 'list', 'data' => [['id' => 'dom_other', 'name' => 'news.other.example', 'status' => 'verified']]]));
        $this->respondWith(self::API . '/domains/dom_other', fn () => Http::response($this->domainPayload('dom_other', 'news.other.example')));

        $this->actingAs($user)->post('/user/email-sending/resend/connect', ['api_key' => 're_secondKey_99998888'])->assertSessionHas('success');
        $this->assertSame(1, ResendIntegration::where('owner_user_id', $user->id)->count());
        $this->assertSame('8888', $first->fresh()->key_last4);
    }
}
