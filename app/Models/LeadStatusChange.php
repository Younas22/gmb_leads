<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of a lead's status. Written by SavedLead when contact_status changes. */
class LeadStatusChange extends Model
{
    public const UPDATED_AT = null;

    public const LABELS = [
        'not_contacted' => 'Pending', 'contacted' => 'Contacted', 'responded' => 'Responded', 'follow_up' => 'Follow up',
        'converted' => 'Converted', 'not_interested' => 'Not interested', 'closed' => 'Closed',
    ];

    protected $guarded = ['id'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public static function label(?string $status): string
    {
        return self::LABELS[$status ?? 'not_contacted'] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }
}
