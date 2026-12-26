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

    /** The lead is converted, closed or not interested. */
    public function scopeLeadFinished(Builder $query): Builder
    {
        return $query->whereIn('saved_lead_id', SavedLead::query()->finished()->select('saved_leads.id'));
    }

    /** Open reminders that still need a follow-up. A finished lead's reminder is only hidden, so it returns if the status is changed back. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->open()->where(fn ($q) => $q->whereNull('saved_lead_id')
            ->orWhereNotIn('saved_lead_id', SavedLead::query()->finished()->select('saved_leads.id')));
    }

    public function isOverdue(): bool
    {
        return $this->status === self::OPEN && $this->due_date->lt(today());
    }
}
