<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedLead extends Model
{
    /** seo_score value meaning "checked, but PageSpeed returned no score" (retryable). */
    public const SEO_SCORE_UNAVAILABLE = -1;

    /** found_via_api value of leads added from an uploaded sheet. */
    public const SOURCE_IMPORT = 'import';

    /** No more follow-ups once a lead has one of these statuses. */
    public const FINISHED_STATUSES = ['converted', 'closed', 'not_interested'];

    protected $fillable = [
        'user_id',
        'place_id',
        'name',
        'address',
        'phone',
        'website',
        'seo_score',
        'email',
        'latitude',
        'longitude',
        'city',
        'state',
        'country',
        'postal_code',
        'category',
        'rating',
        'total_reviews',
        'last_review_date',
        'price_level',
        'opening_hours',
        'google_profile_url',
        'social_links',
        'reviews_sample',
        'search_query',
        'search_location',
        'search_radius',
        'found_via_api',
        'is_contacted',
        'contact_status',
        'notes',
        'follow_up_source',
        'follow_up_date',
        'tags'
    ];

    protected $casts = [
        'opening_hours' => 'array',
        'social_links' => 'array',
        'reviews_sample' => 'array',
        'is_contacted' => 'boolean',
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'rating' => 'decimal:1',
        'follow_up_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    protected static function booted(): void
    {
        // Status history for the lead activity popup. It must never stop the status itself from being saved.
        static::updated(function (self $lead) {
            if ($lead->wasChanged('contact_status') && $lead->contact_status) {
                rescue(fn () => LeadStatusChange::create([
                    'saved_lead_id' => $lead->id, 'user_id' => auth()->id(),
                    'from_status' => $lead->getOriginal('contact_status'), 'to_status' => $lead->contact_status,
                ]));
            }
        });
    }

    /** Converted, closed or not interested, here or in the same account's Lead Center. */
    public function scopeFinished(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereIn('saved_leads.contact_status', self::FINISHED_STATUSES)
            ->orWhereExists(fn ($c) => $c->selectRaw('1')->from('lead_center_leads as fc')
                ->join('users as fcu', 'fcu.id', '=', 'fc.user_id')
                ->join('users as flu', 'flu.id', '=', 'saved_leads.user_id')
                ->whereColumn('fc.saved_lead_id', 'saved_leads.id')
                ->whereRaw('COALESCE(fcu.company_id, fcu.id) = COALESCE(flu.company_id, flu.id)')
                ->whereIn('fc.status', LeadCenterLead::OUTCOME_STATUSES)));
    }

    public function isFinished(): bool
    {
        return static::whereKey($this->id)->finished()->exists();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function folders()
    {
        return $this->belongsToMany(LeadFolder::class, 'lead_folder_items', 'lead_id', 'folder_id');
    }

    /**
     * Get the country that owns the lead
     */
    public function countryRelation(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country', 'id');
    }

    /**
     * Get the state that owns the lead
     */
    public function stateRelation(): BelongsTo
    {
        return $this->belongsTo(State::class, 'state', 'id');
    }

    /**
     * Get the city that owns the lead
     */
    public function cityRelation(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city', 'id');
    }

    /**
     * Categorize lead: inactive / hot / good / competitive
     * SEO score (when available) takes priority over review-based logic.
     */
    public function getLeadCategoryAttribute(): string
    {
        // SEO-based categorization (when website checked and score stored)
        if (!empty($this->website) && $this->seo_score !== null && $this->seo_score >= 0) {
            if ($this->seo_score <= 50) return 'hot';
            if ($this->seo_score <= 70) return 'good';
            return 'competitive';
        }

        // No website → always hot (SEO weak)
        if (empty($this->website)) {
            $now = Carbon::now();
            $reviewDate = null;
            if ($this->last_review_date && $this->last_review_date !== '0') {
                try {
                    $reviewDate = Carbon::parse($this->last_review_date);
                } catch (\Exception $e) {}
            }
            if ($reviewDate && $reviewDate->gte($now->copy()->subDays(365))
                && $this->total_reviews < 50
                && $reviewDate->gte($now->copy()->subDays(180))) {
                return 'hot';
            }
        }

        // Fallback: review-based logic
        $now = Carbon::now();
        $reviewDate = null;
        if ($this->last_review_date && $this->last_review_date !== '0') {
            try {
                $reviewDate = Carbon::parse($this->last_review_date);
            } catch (\Exception $e) {}
        }

        if (!$reviewDate || $reviewDate->lt($now->copy()->subDays(365))) {
            return 'inactive';
        }

        $isRecent180 = $reviewDate->gte($now->copy()->subDays(180));

        if (empty($this->website) && $this->total_reviews < 50 && $isRecent180) {
            return 'hot';
        }

        if ($this->total_reviews <= 200 && $isRecent180) {
            return 'good';
        }

        return 'competitive';
    }

    // Check if lead already exists for user
    public static function existsForUser($userId, $placeId = null, $name = null, $address = null)
    {
        $query = static::where('user_id', $userId);
        
        if ($placeId) {
            $query->where('place_id', $placeId);
        } else {
            $query->where('name', $name)->where('address', $address);
        }
        
        return $query->exists();
    }
}
