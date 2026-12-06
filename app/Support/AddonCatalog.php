<?php

namespace App\Support;

use App\Models\Package;
use App\Models\Subscription;
use App\Models\SubscriptionAddon;
use Illuminate\Support\Facades\Schema;

/**
 * The paid add-ons of config/addons.php: prices, which features they switch on, and which
 * add-ons a subscription has. Add-ons are sold on every paid package (price > 0).
 */
final class AddonCatalog
{
    private static ?bool $installed = null;

    /** subscription id => [addon_key => status] */
    private static array $cache = [];

    public static function enabled(): bool
    {
        return (bool) config('addons.enabled', true) && self::installed();
    }

    public static function installed(): bool
    {
        return self::$installed ??= Schema::hasTable('subscription_addons');
    }

    /** @return array<string, array> key => config */
    public static function all(): array
    {
        return self::enabled() ? (array) config('addons.items', []) : [];
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function name(string $key): string
    {
        return (string) (config("addons.items.{$key}.name") ?? ucfirst($key));
    }

    /** Add-ons can be bought with this package (every paid package). */
    public static function availableFor(?Package $package): bool
    {
        return self::enabled() && $package && (float) $package->price > 0;
    }

    /** Months one payment covers for this package: 12 on a yearly plan, else 1. */
    public static function months(?Package $package): int
    {
        return $package && $package->billing_type === 'yearly' ? 12 : 1;
    }

    /** Monthly price of an add-on (package currency). */
    public static function monthlyPrice(string $key): float
    {
        return (float) (config("addons.items.{$key}.price") ?? 0);
    }

    /** What one add-on costs with this package: the monthly price x 12 on a yearly plan. */
    public static function price(string $key, ?Package $package): float
    {
        return round(self::monthlyPrice($key) * self::months($package), 2);
    }

    /** Keep only known add-on keys, once each. */
    public static function clean($keys): array
    {
        $keys = is_array($keys) ? $keys : [];

        return array_values(array_unique(array_filter(array_map('strval', $keys), fn ($k) => self::exists($k))));
    }

    /** The add-on that switches on this feature key, or null. */
    public static function addonForFeature(string $featureKey): ?string
    {
        foreach (self::all() as $key => $addon) {
            if (array_key_exists($featureKey, $addon['features'] ?? [])) {
                return $key;
            }
        }

        return null;
    }

    /** The add-on sold for a PlanFeatureCatalog group ('ai', 'email', 'resend'), or null. */
    public static function addonForGroup(string $group): ?string
    {
        foreach (self::all() as $key => $addon) {
            if (($addon['group'] ?? null) === $group) {
                return $key;
            }
        }

        return null;
    }

    /** [addon_key => status] of one subscription ('active' or 'pending'). */
    public static function statuses(Subscription $subscription): array
    {
        if (!self::enabled()) {
            return [];
        }

        self::fresh();

        if (!isset(self::$cache[$subscription->id])) {
            $out = [];
            foreach (SubscriptionAddon::where('subscription_id', $subscription->id)->whereIn('status', ['active', 'pending'])->get() as $a) {
                // 'active' wins over a second, pending row for the same add-on
                if (($out[$a->addon_key] ?? null) !== 'active') {
                    $out[$a->addon_key] = $a->status;
                }
            }
            self::$cache[$subscription->id] = $out;
        }

        return self::$cache[$subscription->id];
    }

    public static function isActive(Subscription $subscription, string $key): bool
    {
        if (!self::enabled()) {
            return false;
        }

        return in_array($key, self::activeKeys($subscription), true);
    }

    /** Keys of the active add-ons of a subscription. */
    public static function activeKeys(Subscription $subscription): array
    {
        if (!self::enabled()) {
            return [];
        }

        return array_keys(array_filter(self::statuses($subscription), fn ($st) => $st === 'active'));
    }

    /** Keys of add-ons waiting for payment approval. */
    public static function pendingKeys(Subscription $subscription): array
    {
        if (!self::enabled()) {
            return [];
        }

        return array_keys(array_filter(self::statuses($subscription), fn ($st) => $st === 'pending'));
    }

    /** The feature row an active add-on gives, shaped like a PackageFeature row, or null. */
    public static function featureRow(Subscription $subscription, string $featureKey): ?object
    {
        $addon = self::addonForFeature($featureKey);
        if (!$addon || !in_array($addon, self::activeKeys($subscription), true)) {
            return null;
        }

        $value = (string) config("addons.items.{$addon}.features.{$featureKey}");

        return (object) [
            'feature_key' => $featureKey,
            'feature_value' => $value,
            'is_unlimited' => strtolower($value) === 'unlimited',
            'is_locked' => false,
            'lock_message' => null,
            'from_addon' => $addon,
        ];
    }

    /** Message on a feature the package locks but an add-on sells. */
    public static function lockMessage(string $addon, ?Package $package): string
    {
        $price = self::monthlyPrice($addon);
        $symbol = ($package?->currency ?? 'USD') === 'PKR' ? 'Rs ' : '$';

        return 'Get the ' . self::name($addon) . ' add-on (+' . $symbol . rtrim(rtrim(number_format($price, 2), '0'), '.')
            . '/month) on the Subscription page to unlock this.';
    }

    /** Shown on the free plan, where add-ons are not sold: upgrade first. */
    public static function freePlanLockMessage(string $addon): string
    {
        return 'Upgrade to a paid plan and add the ' . self::name($addon) . ' add-on to unlock this.';
    }

    private static ?int $cacheRequest = null;

    /** The cache lives for one request only (queue workers and tests reuse the process). */
    private static function fresh(): void
    {
        $request = app()->bound('request') ? spl_object_id(request()) : 0;
        if ($request !== self::$cacheRequest) {
            self::$cache = [];
            self::$cacheRequest = $request;
        }
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
