<?php

namespace Tests\Feature\Admin;

use App\Models\Subscription;
use App\Models\User;
use Tests\Feature\Security\SecurityTestCase;

/** Admin > Users can be filtered by whether a subscription is running. */
class UserSubscriptionFilterTest extends SecurityTestCase
{
    private function emails(string $filter): array
    {
        $users = $this->actingAs(User::where('user_type', 'admin')->first() ?? $this->makeAdmin())
            ->get('/admin/users?per_page=all&subscription=' . $filter)
            ->assertOk()->assertSee('All Subscriptions')->viewData('users');

        return collect($users->items())->pluck('email')->sort()->values()->all();
    }

    public function test_filters_users_by_running_subscription(): void
    {
        $make = function (string $name, array $sub) {
            $user = $this->makeSubscribedUser(['email' => "$name@example.com"]);
            Subscription::where('user_id', $user->id)->update($sub);
            return $user;
        };
        $live = ['status' => 'active', 'is_trial' => false, 'is_giveaway' => false, 'end_date' => now()->addMonth()];
        $paid = $make('paid', $live);
        $make('forever', ['end_date' => null] + $live);
        $make('gift', ['is_giveaway' => true] + $live);
        $make('trial', ['is_trial' => true] + $live);
        $make('ended', ['end_date' => now()->subDays(2)] + $live);
        $make('cancelled', ['status' => 'cancelled'] + $live);

        // Bought a plan while the trial is still running
        $both = $make('both', $live);
        Subscription::where('user_id', $both->id)->first()->replicate()->fill(['is_trial' => true])->save();

        // Team member without a subscription of their own
        $member = $make('member', ['status' => 'cancelled'] + $live);
        $member->forceFill(['company_id' => $paid->id])->save();

        $at = fn (string ...$n) => array_map(fn ($x) => "$x@example.com", $n);
        $this->assertSame($at('both', 'forever', 'gift', 'member', 'paid', 'trial'), $this->emails('active'));
        $this->assertSame($at('both', 'forever', 'member', 'paid'), $this->emails('paid'));
        $this->assertSame($at('trial'), $this->emails('trial'));
        $this->assertSame($at('cancelled', 'ended'), $this->emails('none'));
        $this->assertCount(9, $this->emails(''));

        $this->get('/admin/users?per_page=all&subscription=active')->assertSee('Through company')->assertSee('Clear');
    }
}
