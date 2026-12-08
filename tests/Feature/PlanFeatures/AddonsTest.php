<?php

namespace Tests\Feature\PlanFeatures;

use App\Models\Package;
use App\Models\PackageFeature;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Subscription;
use App\Models\SubscriptionAddon;
use App\Models\User;
use App\Services\PlanFeatures;
use App\Support\AddonCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Security\SecurityTestCase;

class AddonsTest extends SecurityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['addons.enabled' => true]);
        Storage::fake('local');
    }

    private function paidPackage(string $billing = 'monthly', float $price = 8): Package
    {
        $package = Package::forceCreate([
            'name' => 'Starter ' . $billing, 'slug' => 'starter-' . $billing . '-' . uniqid(),
            'package_for' => 'user', 'billing_type' => $billing, 'price' => $price,
            'currency' => 'USD', 'status' => 'active',
        ]);
        PackageFeature::forceCreate(['package_id' => $package->id, 'feature_key' => 'daily_leads_limit', 'feature_value' => 'unlimited', 'is_unlimited' => true]);
        // As on the live site: AI and email features locked in the package itself
        foreach (['ai_sales_profile_enabled', 'ai_audits_monthly', 'gmail_sending_enabled', 'resend_campaigns_enabled'] as $key) {
            PackageFeature::forceCreate(['package_id' => $package->id, 'feature_key' => $key, 'feature_value' => '1', 'is_locked' => true, 'lock_message' => 'Coming soon']);
        }

        return $package;
    }

    private function method(): PaymentMethod
    {
        return PaymentMethod::where('slug', 'easypaisa')->firstOrFail();
    }

    private function activeSubscription(User $user, Package $package): Subscription
    {
        return Subscription::forceCreate([
            'package_id' => $package->id, 'user_id' => $user->id, 'amount_paid' => $package->price,
            'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 'active',
        ]);
    }

    public function test_buying_a_plan_with_add_ons_charges_the_server_price_and_activates_them_with_the_plan(): void
    {
        $user = $this->makeUser();
        $package = $this->paidPackage();
        $method = $this->method();

        $this->actingAs($user)->post(route('user.payment.submit'), [
            'package_id' => $package->id,
            'payment_method_id' => $method->id,
            'addons' => ['ai', 'resend', 'bogus', 'ai'],
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertRedirect();

        $sub = Subscription::where('user_id', $user->id)->firstOrFail();
        $payment = Payment::where('subscription_id', $sub->id)->firstOrFail();
        $this->assertEquals(8 + 4 + 3, (float) $payment->amount);
        $this->assertEquals(15, (float) $sub->amount_paid);
        $this->assertEquals(['ai' => 4, 'resend' => 3], $payment->metadata['addons']);
        $this->assertSame(2, SubscriptionAddon::where('subscription_id', $sub->id)->where('status', 'pending')->count());

        // Not yet: the plan is pending
        $this->assertSame(0, PlanFeatures::limit($user->fresh(), 'ai_audits_monthly'));

        // Admin activates the plan -> add-ons switch on
        $sub->update(['status' => 'active', 'end_date' => now()->addMonth()]);
        AddonCatalog::flush();
        $user = $user->fresh();
        $this->assertTrue(PlanFeatures::enabled($user, 'ai_sales_profile_enabled'));
        $this->assertSame(200, PlanFeatures::limit($user, 'ai_audits_monthly'));
        $this->assertSame(200, PlanFeatures::limit($user, 'ai_email_drafts_monthly'));
        $this->assertTrue(PlanFeatures::enabled($user, 'resend_campaigns_enabled'));
        $this->assertSame(2000, PlanFeatures::limit($user, 'resend_emails_monthly'));
        $this->assertSame(10, PlanFeatures::limit($user, 'resend_campaigns_monthly'));
        $this->assertSame(50, PlanFeatures::limit($user, 'resend_emails_daily'));
        // Not bought: Gmail stays locked, with a message about its add-on
        $this->assertFalse(PlanFeatures::enabled($user, 'gmail_sending_enabled'));
        $this->assertStringContainsString('Email sending & tracking add-on', PlanFeatures::lockMessage($user, 'gmail_sending_enabled'));
    }

    public function test_yearly_plans_pay_the_add_on_for_twelve_months(): void
    {
        $user = $this->makeUser();
        $package = $this->paidPackage('yearly', 80);

        $this->actingAs($user)->post(route('user.payment.submit'), [
            'package_id' => $package->id,
            'payment_method_id' => $this->method()->id,
            'addons' => ['ai', 'email'],
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertRedirect();

        $this->assertEquals(80 + 48 + 36, (float) Payment::where('user_id', $user->id)->value('amount'));
    }

    public function test_the_free_plan_never_gets_add_ons(): void
    {
        $user = $this->makeUser();
        $free = $this->paidPackage('monthly', 0);

        $this->assertFalse(AddonCatalog::availableFor($free));
        $sub = $this->activeSubscription($user, $free);
        $this->assertSame('Upgrade to a paid plan and add the AI Outreach add-on to unlock this.', PlanFeatures::lockMessage($user, 'ai_sales_profile_enabled'));
        $this->assertFalse(PlanFeatures::enabled($user, 'ai_sales_profile_enabled'));
        $this->assertSame([], AddonCatalog::statuses($sub));
    }

    public function test_an_add_on_bought_later_turns_on_when_its_payment_is_approved(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        $this->assertStringContainsString('AI Outreach add-on (+$4/month)', PlanFeatures::lockMessage($user, 'ai_audits_monthly'));

        $this->actingAs($user)->get(route('user.subscription'))->assertOk()
            ->assertSee('data-testid="addon-ai"', false)->assertSee('class="addon-price">$4<', false);

        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['ai'],
            'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertRedirect(route('user.subscription'));

        $payment = Payment::where('user_id', $user->id)->firstOrFail();
        $this->assertEquals(4, (float) $payment->amount);
        $this->assertSame('addon', $payment->metadata['type']);
        $this->assertSame($sub->id, $payment->subscription_id);
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertFalse(PlanFeatures::enabled($user->fresh(), 'ai_sales_profile_enabled'));

        $this->actingAs($user)->get(route('user.subscription'))->assertSee('1 unit waiting for approval');

        // Admin approves the payment on the Payments page
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.payments.update-status', $payment), ['status' => 'completed'])->assertOk();

        AddonCatalog::flush();
        $this->assertTrue(PlanFeatures::enabled($user->fresh(), 'ai_sales_profile_enabled'));
        $this->assertSame(200, PlanFeatures::limit($user->fresh(), 'ai_audits_monthly'));
        $this->actingAs($user)->get(route('user.subscription'))->assertSee('Active')->assertSee('Add more');
    }

    public function test_an_add_on_can_be_bought_again_and_units_add_up(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        $admin = $this->makeAdmin();

        // First AI add-on, approved
        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['ai'], 'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertRedirect(route('user.subscription'));
        $first = Payment::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->actingAs($admin)->postJson(route('admin.payments.update-status', $first), ['status' => 'completed'])->assertOk();
        AddonCatalog::flush();
        $this->assertSame(200, PlanFeatures::limit($user->fresh(), 'ai_audits_monthly'));

        // Quota used up: buy 2 more units at once
        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['ai'], 'quantities' => ['ai' => 2], 'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertRedirect(route('user.subscription'));
        $second = Payment::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertNotSame($first->id, $second->id);
        $this->assertEquals(8, (float) $second->amount);
        $this->assertSame(['ai' => 2], $second->metadata['quantities']);
        $this->assertSame(['active' => 1, 'pending' => 2], AddonCatalog::quantities($sub)['ai']);

        $this->actingAs($admin)->postJson(route('admin.payments.update-status', $second), ['status' => 'completed'])->assertOk();
        AddonCatalog::flush();
        $user = $user->fresh();
        $this->assertSame(600, PlanFeatures::limit($user, 'ai_audits_monthly'));
        $this->assertSame(600, PlanFeatures::limit($user, 'ai_email_drafts_monthly'));
        $this->assertSame(30, PlanFeatures::limit($user, 'ai_offers_monthly'));
        // On/off features stay on, never "3"
        $this->assertTrue(PlanFeatures::enabled($user, 'ai_sales_profile_enabled'));
        $this->actingAs($user)->get(route('user.subscription'))->assertSee('Active × 3')->assertSee('AI Website Analyses 600/month');

        // Quantity is capped
        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['ai'], 'quantities' => ['ai' => 99], 'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertSessionHasErrors('quantities.ai');
    }

    public function test_several_add_ons_are_paid_with_one_payment(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());

        $this->actingAs($user)->get(route('user.subscription'))->assertOk()
            ->assertSee('data-testid="addon-cart"', false)->assertSee('Pay once');

        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['ai', 'email', 'resend'], 'quantities' => ['ai' => 2],
            'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ])->assertRedirect(route('user.subscription'));

        $this->assertSame(1, Payment::where('user_id', $user->id)->count());
        $payment = Payment::where('user_id', $user->id)->firstOrFail();
        $this->assertEquals(4 * 2 + 3 + 3, (float) $payment->amount);
        $this->assertSame(3, SubscriptionAddon::where('payment_id', $payment->id)->count());

        $this->actingAs($this->makeAdmin())->postJson(route('admin.payments.update-status', $payment), ['status' => 'completed'])->assertOk();
        AddonCatalog::flush();
        $user = $user->fresh();
        $this->assertSame(400, PlanFeatures::limit($user, 'ai_audits_monthly'));
        $this->assertTrue(PlanFeatures::enabled($user, 'gmail_sending_enabled'));
        $this->assertTrue(PlanFeatures::enabled($user, 'resend_campaigns_enabled'));
    }

    public function test_a_yearly_plan_pays_add_ons_only_for_the_months_left(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage('yearly', 80));
        $sub->update(['end_date' => now()->addDays(65)]);

        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['ai'], 'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ]);
        $this->assertEquals(4 * 3, (float) Payment::where('user_id', $user->id)->value('amount'));
    }

    public function test_admin_can_give_and_remove_add_on_units(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        $admin = $this->makeAdmin();

        // Amount is pre-filled from the package: $4/month x 1 month left
        $this->actingAs($admin)->get(route('admin.subscriptions.features', $sub))->assertOk()
            ->assertSee('data-testid="admin-addons"', false)
            ->assertSee('name="amount" step="0.01" min="0" value="4"', false);

        $this->actingAs($admin)->post(route('admin.subscriptions.addons.grant', $sub), ['addon_key' => 'ai', 'quantity' => 2])
            ->assertRedirect(route('admin.subscriptions.features', $sub));
        AddonCatalog::flush();
        $this->assertSame(400, PlanFeatures::limit($user->fresh(), 'ai_audits_monthly'));
        $row = SubscriptionAddon::where('subscription_id', $sub->id)->firstOrFail();
        $this->assertSame($admin->id, (int) $row->granted_by);

        $this->actingAs($admin)->get(route('admin.subscriptions.index'))->assertOk()->assertSee('+ AI Outreach ×2');

        // Screenshot card: what the user really gets, add-on units added up; the rest is off
        $list = collect(\App\Support\PlanFeatureCatalog::effectiveList($sub->fresh('package.features')))->keyBy('label');
        $this->assertSame(['label' => 'AI Website Analyses', 'value' => '400/month', 'on' => true], $list['AI Website Analyses']);
        $this->assertTrue($list['AI Sales Profile']['on']);
        $this->assertFalse($list['Send from Gmail']['on']);
        $this->assertFalse($list['Email Campaigns']['on']);

        $this->actingAs($admin)->post(route('admin.subscriptions.addons.cancel', [$sub, $row->id]))->assertRedirect();
        AddonCatalog::flush();
        $this->assertSame(0, PlanFeatures::limit($user->fresh(), 'ai_audits_monthly'));

        // Not for regular users
        $this->actingAs($user)->post(route('admin.subscriptions.addons.grant', $sub), ['addon_key' => 'ai', 'quantity' => 1]);
        $this->assertSame(0, SubscriptionAddon::where('subscription_id', $sub->id)->where('status', 'active')->count());
    }

    public function test_a_rejected_add_on_payment_cancels_the_add_on(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        $this->actingAs($user)->post(route('user.addons.submit'), [
            'addons' => ['email'],
            'payment_method_id' => $this->method()->id,
            'screenshot' => UploadedFile::fake()->image('proof.png'),
        ]);
        $payment = Payment::where('user_id', $user->id)->firstOrFail();
        $payment->update(['status' => 'failed']);

        $this->assertSame('cancelled', SubscriptionAddon::where('payment_id', $payment->id)->value('status'));
        $this->assertSame([], AddonCatalog::statuses($sub));
    }

    public function test_a_users_own_override_still_wins_over_an_add_on(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        SubscriptionAddon::create(['subscription_id' => $sub->id, 'user_id' => $user->id, 'addon_key' => 'ai', 'status' => 'active']);
        \App\Models\UserFeatureOverride::create(['user_id' => $user->id, 'feature_key' => 'ai_audits_monthly', 'feature_value' => '500']);

        $this->assertSame(500, PlanFeatures::limit($user, 'ai_audits_monthly'));
        $this->assertSame(200, PlanFeatures::limit($user, 'ai_email_drafts_monthly'));
    }

    public function test_add_ons_end_with_the_plan(): void
    {
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        SubscriptionAddon::create(['subscription_id' => $sub->id, 'user_id' => $user->id, 'addon_key' => 'ai', 'status' => 'active']);
        $this->assertSame(200, PlanFeatures::limit($user, 'ai_audits_monthly'));

        $sub->update(['end_date' => now()->subDay()]);
        $this->assertSame(0, PlanFeatures::limit($user->fresh(), 'ai_audits_monthly'));
    }

    public function test_pricing_cards_offer_the_add_ons_on_paid_plans_only(): void
    {
        $starter = $this->paidPackage('monthly', 8);
        $this->paidPackage('yearly', 80);
        // As on the live site: a limit stored as unlimited, while its group is locked
        PackageFeature::forceCreate(['package_id' => $starter->id, 'feature_key' => 'resend_emails_daily', 'feature_value' => 'unlimited', 'is_unlimited' => true]);
        PackageFeature::forceCreate(['package_id' => $starter->id, 'feature_key' => 'resend_connection_enabled', 'feature_value' => '1', 'is_locked' => true]);
        Package::forceCreate(['name' => 'Free Trial', 'slug' => 'free-' . uniqid(), 'package_for' => 'user', 'billing_type' => 'monthly', 'price' => 0, 'currency' => 'USD', 'status' => 'active']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertSame(2 * 3, substr_count($html, 'class="addon-toggle'));
        $this->assertStringContainsString('AI Website Analyses: 200/month', $html);
        $this->assertStringContainsString('Send from Business Email: 50/day', $html);
        $this->assertStringContainsString('50/day', $html);
        $this->assertStringContainsString('Billed $48/year (12 months)', $html);
        $this->assertStringContainsString('add-ons on paid plans', $html);
        // Comparison table: add-on features on paid plans say so, with the add-on's limit
        $this->assertStringContainsString('+ Add-on', $html);
        $this->assertStringContainsString('AI outreach · paid add-on', $html);

        // Free plan column: add-on features are "not included", never "coming soon"
        $this->assertStringNotContainsString('>Soon<', $html);
        $this->assertNull(\App\Support\PlanFeatureCatalog::legacyValue($starter, 'resend_emails_daily'));
        $this->assertSame(['addon' => 'resend', 'value' => '50', 'suffix' => '/day'], \App\Support\PlanFeatureCatalog::addonCell($starter, 'resend_emails_daily'));
    }

    public function test_switching_add_ons_off_restores_the_old_behaviour(): void
    {
        config(['addons.enabled' => false]);
        $user = $this->makeUser();
        $sub = $this->activeSubscription($user, $this->paidPackage());
        SubscriptionAddon::create(['subscription_id' => $sub->id, 'user_id' => $user->id, 'addon_key' => 'ai', 'status' => 'active']);

        $this->assertFalse(PlanFeatures::enabled($user, 'ai_sales_profile_enabled'));
        $this->assertSame('Coming soon', PlanFeatures::lockMessage($user, 'ai_sales_profile_enabled'));
    }
}
