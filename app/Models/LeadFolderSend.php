<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One "send to a lead folder" run: each lead's own AI email, one at a time. */
class LeadFolderSend extends Model
{
    public const RUNNING = 'running';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    public const PROVIDERS = ['gmail' => 'Gmail', 'resend' => 'Resend'];

    protected $guarded = ['id'];

    protected $casts = ['finished_at' => 'datetime'];

    public function items(): HasMany { return $this->hasMany(LeadFolderSendItem::class, 'send_id'); }
    public function folder(): BelongsTo { return $this->belongsTo(LeadFolder::class, 'folder_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class, 'user_id'); }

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
