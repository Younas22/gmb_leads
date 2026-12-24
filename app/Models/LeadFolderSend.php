<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One spaced-out run: a lead folder (each lead's own AI email) or a follow-up campaign. */
class LeadFolderSend extends Model
{
    public const RUNNING = 'running';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    public const KIND_FOLDER = 'folder';
    public const KIND_FOLLOW_UP = 'follow_up';

    public const PROVIDERS = ['gmail' => 'Gmail', 'resend' => 'Resend'];

    protected $guarded = ['id'];

    protected $casts = ['finished_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(LeadFolderSendItem::class, 'send_id'); }
    public function folder(): BelongsTo { return $this->belongsTo(LeadFolder::class, 'folder_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

    public function isFollowUp(): bool { return $this->kind === self::KIND_FOLLOW_UP; }

    /** When a run scheduled for later will send its first email; null once it has started (or never will). */
    public function scheduledStart(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== self::RUNNING) {
            return null;
        }
        $first = $this->items()->whereNotNull('due_at')->min('due_at');

        return $first && \Illuminate\Support\Carbon::parse($first)->isFuture() ? \Illuminate\Support\Carbon::parse($first) : null;
    }

    public function counts(): array
    {
        return $this->items()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }
}
