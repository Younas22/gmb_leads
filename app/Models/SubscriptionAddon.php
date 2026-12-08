<?php

namespace App\Models;

use App\Support\AddonCatalog;
use Illuminate\Database\Eloquent\Model;

/**
 * A paid add-on on one subscription (see config/addons.php). It lasts as long as that
 * subscription: a renewal is a new subscription, where the add-on is chosen again.
 */
class SubscriptionAddon extends Model
{
    protected $fillable = ['subscription_id', 'user_id', 'payment_id', 'addon_key', 'quantity', 'amount', 'status', 'with_plan', 'granted_by', 'activated_at'];

    protected $casts = [
        'quantity' => 'integer',
        'amount' => 'decimal:2',
        'activated_at' => 'datetime',
        'with_plan' => 'boolean',
    ];

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    /** Create a row; the quantity is only stored once its column exists (migration run). */
    public static function createRow(array $attributes): self
    {
        if (!AddonCatalog::quantityInstalled()) {
            unset($attributes['quantity'], $attributes['granted_by']);
        }

        return static::create($attributes);
    }

    public function grantedBy()
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function getNameAttribute(): string
    {
        return AddonCatalog::name($this->addon_key);
    }

    /** Turn on the pending add-ons paid by this payment. */
    public static function activateForPayment(Payment $payment): void
    {
        static::where('payment_id', $payment->id)->where('status', 'pending')
            ->update(['status' => 'active', 'activated_at' => now()]);
        AddonCatalog::flush();
    }

    /** Cancel the pending add-ons of a payment that failed or was refunded. */
    public static function cancelForPayment(Payment $payment): void
    {
        static::where('payment_id', $payment->id)->whereIn('status', ['pending', 'active'])
            ->update(['status' => 'cancelled']);
        AddonCatalog::flush();
    }

    /** Turn on the pending add-ons bought together with this subscription. */
    public static function activateForSubscription(Subscription $subscription): void
    {
        static::where('subscription_id', $subscription->id)->where('status', 'pending')->where('with_plan', true)
            ->update(['status' => 'active', 'activated_at' => now()]);
        AddonCatalog::flush();
    }
}
