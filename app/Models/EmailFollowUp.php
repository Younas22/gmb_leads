<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A reminder to follow up with a lead. Reminder only: nothing is sent automatically. */
class EmailFollowUp extends Model
{
    public const OPEN = 'open';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    // Bulk "Write with AI" (null = nothing waiting)
    public const AI_QUEUED = 'queued';
    public const AI_FAILED = 'failed';

    protected $guarded = ['id'];

    protected $casts = ['due_date' => 'date', 'completed_at' => 'datetime'];

    /** Store a plain Y-m-d date on every driver so date comparisons behave the same. */
    public function setDueDateAttribute($value): void
    {
        $this->attributes['due_date'] = \Illuminate\Support\Carbon::parse($value)->toDateString();
    }

    public function lead(): BelongsTo { return $this->belongsTo(SavedLead::class, 'saved_lead_id'); }
    public function contact(): BelongsTo { return $this->belongsTo(MarketingContact::class, 'marketing_contact_id'); }
    public function email(): BelongsTo { return $this->belongsTo(OutboundEmail::class, 'outbound_email_id'); }
    public function createdBy(): BelongsTo { return $this->belongsTo(User::class, 'created_by_user_id'); }
    public function completedBy(): BelongsTo { return $this->belongsTo(User::class, 'completed_by_user_id'); }

    public function scopeOwnedBy(Builder $query, User $owner): Builder
    {
        return $query->where('owner_user_id', $owner->id);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }

    /** This account's open reminders that still need a follow-up (see hiddenIds). */
    public function scopeActive(Builder $query, User $owner): Builder
    {
        return $query->ownedBy($owner)->open()->whereNotIn('id', self::hiddenIds($owner->id));
    }

    /**
     * Open reminders that must not be followed up: the lead is converted, closed or not interested,
     * or its address unsubscribed, bounced or is on the do-not-email list. They are only hidden, so
     * they return when the status or the email address is corrected.
     * @return list<int>
     */
    public static function hiddenIds(int $ownerId): array
    {
        $open = fn () => static::where('email_follow_ups.owner_user_id', $ownerId)->where('email_follow_ups.status', self::OPEN);
        $hidden = $open()->whereIn('saved_lead_id', SavedLead::query()->finished()->select('saved_leads.id'))->pluck('id')->all();

        $addresses = $open()->leftJoin('saved_leads as l', 'l.id', '=', 'email_follow_ups.saved_lead_id')
            ->leftJoin('marketing_contacts as c', 'c.id', '=', 'email_follow_ups.marketing_contact_id')
            ->toBase()->get(['email_follow_ups.id', 'l.email as lead_email', 'c.email as contact_email'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => EmailSuppression::normalize((string) ($r->lead_email ?? $r->contact_email))])
            ->filter();
        $blocked = self::blockedAddresses($ownerId, $addresses->unique()->values()->all());

        return array_values(array_unique(array_merge(array_map('intval', $hidden), $addresses->filter(fn ($a) => isset($blocked[$a]))->keys()->all())));
    }

    /**
     * Which of these addresses must not get a follow-up, and why.
     * @param list<string> $addresses
     * @return array<string, string> normalized address => reason
     */
    public static function blockedAddresses(int $ownerId, array $addresses): array
    {
        $out = [];
        foreach (array_chunk(array_map([EmailSuppression::class, 'normalize'], $addresses), 500) as $chunk) {
            // Includes temporary bounces, which are not on the do-not-email list
            foreach (OutboundEmail::where('owner_user_id', $ownerId)->whereIn('to_email', $chunk)->whereNotNull('bounced_at')->distinct()->pluck('to_email') as $email) {
                $out[EmailSuppression::normalize($email)] = 'Emails to this address bounced.';
            }
            foreach (EmailSuppression::where('owner_user_id', $ownerId)->whereIn('email_hash', array_map([EmailSuppression::class, 'hashFor'], $chunk))->get(['email', 'reason']) as $row) {
                $out[EmailSuppression::normalize($row->email)] = $row->reason === EmailSuppression::REASON_BOUNCED
                    ? 'Emails to this address bounced.'
                    : 'This lead unsubscribed or is on your do-not-email list.';
            }
        }

        return $out;
    }

    public function isOverdue(): bool
    {
        return $this->status === self::OPEN && $this->due_date->lt(today());
    }
}
