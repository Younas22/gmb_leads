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
    /** Most units of one add-on in one purchase (a user can buy again for more). */
    public const MAX_QUANTITY = 10;

    private static ?bool $installed = null;

    private static ?bool $quantityInstalled = null;

    /** subscription id => [addon_key => ['active' => units, 'pending' => units]] */
    private static array $cache = [];

    public static function enabled(): bool
    {
        return (bool) config('addons.enabled', true) && self::installed();
    }

    public static function installed(): bool
    {
        return self::$installed ??= Schema::hasTable('subscription_addons');
    }

    /** The quantity column exists (older databases: every row counts as one unit). */
    public static function quantityInstalled(): bool
    {
        return self::$quantityInstalled ??= self::installed() && Schema::hasColumn('subscription_addons', 'quantity');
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

    /**
     * [addon_key => quantity] from a form: addons[] (each key once) and optional quantities[key].
     * Unknown keys are dropped; a quantity is kept between 1 and MAX_QUANTITY.
     */
    public static function cleanQuantities($keys, $quantities = []): array
    {
        $quantities = is_array($quantities) ? $quantities : [];
        $out = [];
        foreach (self::clean($keys) as $key) {
            $out[$key] = max(1, min(self::MAX_QUANTITY, (int) ($quantities[$key] ?? 1)));
        }

        return $out;
    }

    /** Months left on a running plan that a new add-on pays for (1..12, at least one). */
    public static function monthsLeft(Subscription $subscription): int
    {
        $full = self::months($subscription->package);
        if (!$subscription->end_date) {
            return $full;
        }

        $days = max(0, now()->startOfDay()->diffInDays($subscription->end_date->copy()->startOfDay(), false));

        return max(1, min($full, (int) ceil($days / 30)));
    }

    /** What units of an add-on cost when added to a running plan: monthly price x months left x quantity. */
    public static function priceForRunning(string $key, Subscription $subscription, int $quantity = 1): float
    {
        return round(self::monthlyPrice($key) * self::monthsLeft($subscription) * max(1, $quantity), 2);
    }

    /** The add-on's display lines with numbers multiplied by the quantity ('200/month' x2 = '400/month'). */
    public static function lines(string $key, int $quantity = 1): array
    {
        return array_map(function ($line) use ($quantity) {
            [$label, $value] = $line + [null, null];
            if ($value !== null && $quantity > 1 && preg_match('/^([\d,]+)(.*)$/', (string) $value, $m)) {
                $value = number_format((int) str_replace(',', '', $m[1]) * $quantity) . $m[2];
            }

            return [$label, $value];
        }, (array) config("addons.items.{$key}.lines", []));
    }

    /** A feature value an add-on gives for this many units: numeric limits multiply, on/off stays on. */
    public static function scaledValue(string $featureKey, string $value, int $quantity): string
    {
        $isLimit = (PlanFeatureCatalog::FEATURES[$featureKey][2] ?? null) === 'value';
        if (!$isLimit || $quantity <= 1 || !is_numeric($value)) {
            return $value;
        }

        return (string) ((int) $value * $quantity);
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

    /** [addon_key => status] of one subscription ('active' wins over 'pending'). */
    public static function statuses(Subscription $subscription): array
    {
        return array_map(fn ($q) => $q['active'] > 0 ? 'active' : 'pending', self::quantities($subscription));
    }

    /** [addon_key => ['active' => units, 'pending' => units]] of one subscription (only add-ons it has). */
    public static function quantities(Subscription $subscription): array
    {
        if (!self::enabled()) {
            return [];
        }

        self::fresh();

        if (!isset(self::$cache[$subscription->id])) {
            $out = [];
            $hasQty = self::quantityInstalled();
            foreach (SubscriptionAddon::where('subscription_id', $subscription->id)->whereIn('status', ['active', 'pending'])->get() as $a) {
                $out[$a->addon_key] ??= ['active' => 0, 'pending' => 0];
                $out[$a->addon_key][$a->status] += $hasQty ? max(1, (int) $a->quantity) : 1;
            }
            self::$cache[$subscription->id] = $out;
        }

        return self::$cache[$subscription->id];
    }

    /** Active units of one add-on (0 = not active). */
    public static function activeQuantity(Subscription $subscription, string $key): int
    {
        return self::quantities($subscription)[$key]['active'] ?? 0;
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

        $value = self::scaledValue($featureKey, (string) config("addons.items.{$addon}.features.{$featureKey}"), self::activeQuantity($subscription, $addon));

        return (object) [
            'feature_key' => $featureKey,
            'feature_value' => $value,
            'is_unlimited' => strtolower($value) === 'unlimited',
            'is_locked' => false,
            'lock_message' => null,
            'from_addon' => $addon,
            'addon_quantity' => self::activeQuantity($subscription, $addon),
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
