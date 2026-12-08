<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A customer's own Resend account (BYOK). The API key is encrypted at rest and
 * hidden from serialisation; it is only ever sent to api.resend.com.
 */
class ResendIntegration extends Model
{
    public const ACTIVE = 'active';
    public const INVALID = 'invalid';
    public const RESTRICTED = 'restricted';
    public const DISCONNECTED = 'disconnected';

    protected $guarded = ['id'];

    protected $hidden = ['api_key'];

    protected $casts = [
        'is_default' => 'boolean',
        'api_key' => 'encrypted',
        'last_checked_at' => 'datetime',
        'last_verified_at' => 'datetime',
        'connected_at' => 'datetime',
        'lead_outreach_enabled_at' => 'datetime',
    ];

    /**
     * The owner chose to allow one-to-one emails to saved leads (not opted-in contacts)
     * through this Resend account, after accepting the risk notice. Campaigns are never
     * affected: they always go to opted-in contacts only.
     */
    public function allowsLeadOutreach(): bool
    {
        return $this->lead_outreach_enabled_at !== null;
    }

    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_user_id'); }
    public function domains(): HasMany { return $this->hasMany(ResendDomain::class, 'integration_id'); }
    public function webhook(): HasOne { return $this->hasOne(ResendWebhookConfig::class, 'integration_id'); }

    /**
     * The business's default Resend account (a disconnected row only when nothing else
     * exists, so its status can be shown). A business may connect several (resend_accounts_limit).
     */
    public static function forOwner(User $owner): ?self
    {
        $query = static::where('owner_user_id', $owner->id)
            ->orderByRaw("CASE WHEN status = 'disconnected' THEN 1 ELSE 0 END");
        if (\App\Support\EmailAccountLimits::installed()) {
            $query->orderByDesc('is_default');
        }

        return $query->orderBy('id')->first();
    }

    /** Every connected (not disconnected) Resend account of the business, default first. */
    public static function connectedFor(User $owner)
    {
        $query = static::where('owner_user_id', $owner->id)->where('status', '!=', self::DISCONNECTED)->whereNotNull('api_key');
        if (\App\Support\EmailAccountLimits::installed()) {
            $query->orderByDesc('is_default');
        }

        return $query->orderBy('id')->get();
    }

    /** The Resend account an email from this sender goes through: the one its domain belongs to. */
    public static function forSender(?ResendSender $sender, User $owner): ?self
    {
        $integration = $sender?->domain?->integration;

        return $integration && (int) $integration->owner_user_id === (int) $owner->id ? $integration : static::forOwner($owner);
    }

    /** Name shown in lists: the label, else "Resend ••••1234". */
    public function displayName(): string
    {
        return filled($this->label) ? (string) $this->label : 'Resend account ••••' . ($this->key_last4 ?: '????');
    }

    public function isUsable(): bool
    {
        return $this->status === self::ACTIVE && filled($this->api_key);
    }

    public function maskedKey(): string
    {
        return $this->key_last4 ? 're_••••••••' . $this->key_last4 : '—';
    }
}
