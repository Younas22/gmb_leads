<?php

namespace App\Support;

use App\Models\User;
use App\Services\PlanFeatures;

/**
 * How many Gmail accounts a user, and Resend accounts a business, may connect.
 * Set per package (gmail_accounts_limit / resend_accounts_limit) or per user by the admin.
 * Never below 1 and never above MAX ("unlimited" also means MAX).
 */
final class EmailAccountLimits
{
    public const MAX = 5;

    private static ?bool $installed = null;

    /** The multi-account migration has run (is_default columns exist). */
    public static function installed(): bool
    {
        return self::$installed ??= \Illuminate\Support\Facades\Schema::hasColumn('connected_email_accounts', 'is_default')
            && \Illuminate\Support\Facades\Schema::hasColumn('resend_integrations', 'is_default');
    }

    public static function gmail(User $user): int
    {
        return self::clamp(PlanFeatures::limit($user, 'gmail_accounts_limit'));
    }

    public static function resend(User $user): int
    {
        return self::clamp(PlanFeatures::limit($user->getAccountOwner(), 'resend_accounts_limit'));
    }

    private static function clamp(int $limit): int
    {
        return $limit === -1 ? self::MAX : max(1, min(self::MAX, $limit));
    }
}
