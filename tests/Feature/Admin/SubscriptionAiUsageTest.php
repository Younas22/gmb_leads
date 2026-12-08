<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Security\SecurityTestCase;

/**
 * Admin > Subscriptions shows each account's AI requests and estimated cost (priced per
 * request at its own model's rates) and filters on both. Users no longer see the cost.
 */
class SubscriptionAiUsageTest extends SecurityTestCase
{
    private function logAi(User $owner, int $count, string $model, int $in, int $out, ?string $at = null): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('ai_usage_logs')->insert([
                'owner_user_id' => $owner->id, 'user_id' => $owner->id, 'feature' => 'website_audit',
                'provider' => 'anthropic', 'model' => $model, 'status' => 'success',
                'input_tokens' => $in, 'output_tokens' => $out,
                'created_at' => $at ?? now(),
            ]);
        }
    }

    /** Marker that only appears in the subscription's table row. */
    private function row(User $user): string
    {
        return 'openDevicesModal(' . \App\Models\Subscription::where('user_id', $user->id)->value('id') . ',';
    }

    private function list(array $query = []): string
    {
        return $this->actingAs($this->makeAdmin())->get('/admin/subscriptions?' . http_build_query($query + ['per_page' => 'all']))
            ->assertOk()->getContent();
    }

    public function test_shows_requests_and_cost_per_subscription(): void
    {
        config(['ai.pricing' => ['model-a' => ['input' => 2.0, 'output' => 10.0]]]);
        $heavy = $this->makeSubscribedUser(['email' => 'heavy@example.com']);
        // 3 requests x (1M input x $2 + 0.1M output x $10) = 3 x $3 = $9
        $this->logAi($heavy, 3, 'model-a', 1_000_000, 100_000);
        $this->logAi($heavy, 1, 'unpriced-model', 1_000_000, 1_000_000); // counted, priced $0

        $html = $this->list();
        $this->assertStringContainsString('AI usage', $html);
        $this->assertStringContainsString('$9.00', $html);
        $this->assertStringContainsString('4 requests', $html);
    }

    public function test_filters_on_requests_and_cost(): void
    {
        config(['ai.pricing' => ['model-a' => ['input' => 2.0, 'output' => 10.0]]]);
        $heavy = $this->makeSubscribedUser(['email' => 'heavy@example.com']);
        $light = $this->makeSubscribedUser(['email' => 'light@example.com']);
        $this->logAi($heavy, 5, 'model-a', 1_000_000, 0); // 5 requests, $10
        $this->logAi($light, 1, 'model-a', 100_000, 0);   // 1 request, $0.20

        $byRequests = $this->list(['ai_requests_min' => 3]);
        $this->assertStringContainsString($this->row($heavy), $byRequests);
        $this->assertStringNotContainsString($this->row($light), $byRequests);

        $byCost = $this->list(['ai_cost_min' => 0.1]);
        $this->assertStringContainsString($this->row($heavy), $byCost);
        $this->assertStringContainsString($this->row($light), $byCost);

        $highCost = $this->list(['ai_cost_min' => 5]);
        $this->assertStringContainsString($this->row($heavy), $highCost);
        $this->assertStringNotContainsString($this->row($light), $highCost);
    }

    public function test_period_limits_the_usage_counted(): void
    {
        config(['ai.pricing' => ['model-a' => ['input' => 2.0, 'output' => 10.0]]]);
        $user = $this->makeSubscribedUser(['email' => 'old@example.com']);
        $this->logAi($user, 2, 'model-a', 1_000_000, 0, now()->subMonthNoOverflow()->startOfMonth()->addDay());

        $this->assertStringNotContainsString($this->row($user), $this->list(['ai_requests_min' => 1]));
        $this->assertStringContainsString($this->row($user), $this->list(['ai_requests_min' => 1, 'ai_period' => 'last_month']));
        $this->assertStringContainsString($this->row($user), $this->list(['ai_requests_min' => 1, 'ai_period' => 'all']));
    }

    public function test_users_no_longer_see_the_ai_cost_card(): void
    {
        $user = $this->makeSubscribedUser([], ['ai_sales_profile_enabled' => '1']);

        $this->actingAs($user)->get('/user/ai-outreach')->assertOk()
            ->assertDontSee('Estimated AI cost');
    }
}
