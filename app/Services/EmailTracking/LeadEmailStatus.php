<?php

namespace App\Services\EmailTracking;

use App\Models\EmailReplyRecord;
use App\Models\EmailSuppression;
use App\Models\EmailTrackingEvent;
use App\Models\OutboundEmail;
use Illuminate\Support\Collection;

/**
 * My Leads → "Auto" view: the email response of each lead, from the same evidence as
 * Email Analytics (sent emails, Resend reports, Gmail open pixel, tracked clicks,
 * detected or recorded replies, bounces, unsubscribes).
 *
 * Each lead gets its strongest state over all emails sent to it:
 * unsubscribed > replied > bounced > clicked > opened > sent; leads never emailed are "not_emailed".
 */
class LeadEmailStatus
{
    public const STATES = [
        'not_emailed' => ['label' => 'Not emailed', 'icon' => 'fa-envelope', 'tint' => 'bg-slate-100 text-slate-500', 'badge' => 'bg-slate-100 text-slate-600 border-slate-200', 'dot' => 'bg-slate-400'],
        'sent' => ['label' => 'Sent', 'icon' => 'fa-paper-plane', 'tint' => 'bg-blue-50 text-blue-600', 'badge' => 'bg-blue-50 text-blue-700 border-blue-200', 'dot' => 'bg-blue-500'],
        'opened' => ['label' => 'Opened', 'icon' => 'fa-envelope-open', 'tint' => 'bg-amber-50 text-amber-600', 'badge' => 'bg-amber-50 text-amber-700 border-amber-200', 'dot' => 'bg-amber-500'],
        'clicked' => ['label' => 'Clicked', 'icon' => 'fa-mouse-pointer', 'tint' => 'bg-purple-50 text-purple-600', 'badge' => 'bg-purple-50 text-purple-700 border-purple-200', 'dot' => 'bg-purple-500'],
        'replied' => ['label' => 'Replied', 'icon' => 'fa-reply', 'tint' => 'bg-green-50 text-green-600', 'badge' => 'bg-green-50 text-green-700 border-green-200', 'dot' => 'bg-green-500'],
        'bounced' => ['label' => 'Bounced', 'icon' => 'fa-exclamation-triangle', 'tint' => 'bg-red-50 text-red-600', 'badge' => 'bg-red-50 text-red-700 border-red-200', 'dot' => 'bg-red-500'],
        'unsubscribed' => ['label' => 'Unsubscribed', 'icon' => 'fa-user-slash', 'tint' => 'bg-rose-50 text-rose-600', 'badge' => 'bg-rose-50 text-rose-700 border-rose-200', 'dot' => 'bg-rose-500'],
    ];

    private const RANK = ['sent' => 1, 'opened' => 2, 'clicked' => 3, 'bounced' => 4, 'replied' => 5, 'unsubscribed' => 6];

    /**
     * @param  iterable<int>  $leadIds
     * @return array<int, array{state: string, emails: int, last: OutboundEmail, at: ?\Illuminate\Support\Carbon}>
     *         keyed by saved_lead_id; leads without a sent email are not in the result
     */
    public function forLeads(int $ownerId, iterable $leadIds): array
    {
        $leadIds = collect($leadIds)->map(fn ($id) => (int) $id)->unique()->values();
        if ($leadIds->isEmpty()) {
            return [];
        }

        $emails = $leadIds->chunk(1000)->flatMap(fn (Collection $chunk) => OutboundEmail::where('owner_user_id', $ownerId)
            ->whereIn('saved_lead_id', $chunk->all())
            ->where('status', OutboundEmail::STATUS_SENT)
            ->get(['id', 'saved_lead_id', 'to_email', 'subject', 'provider', 'sent_at', 'queued_at', 'bounced_at']));
        if ($emails->isEmpty()) {
            return [];
        }

        $ids = $emails->pluck('id');
        $replied = [];
        $events = [];
        foreach ($ids->chunk(1000) as $chunk) {
            foreach (EmailReplyRecord::whereIn('outbound_email_id', $chunk->all())->pluck('outbound_email_id') as $id) {
                $replied[$id] = true;
            }
            EmailTrackingEvent::whereIn('outbound_email_id', $chunk->all())
                ->where(fn ($q) => $q
                    ->whereIn('event_type', [EmailTrackingEvent::PROVIDER_OPENED, EmailTrackingEvent::PROVIDER_CLICKED, EmailTrackingEvent::OPTED_OUT, EmailTrackingEvent::BOUNCED])
                    ->orWhere(fn ($w) => $w->whereIn('event_type', [EmailTrackingEvent::OPENED, EmailTrackingEvent::LINK_CLICK])->where('classification', EmailTrackingEvent::HUMAN)))
                ->toBase()->select('outbound_email_id', 'event_type')->distinct()->get()
                ->each(function ($e) use (&$events) {
                    $events[$e->outbound_email_id][$e->event_type] = true;
                });
        }

        // Addresses that unsubscribed (link or "unsubscribe" reply), even outside these emails
        $unsubscribed = [];
        foreach ($emails->pluck('to_email')->map(fn ($e) => mb_strtolower(trim((string) $e)))->unique()->chunk(1000) as $chunk) {
            foreach (EmailSuppression::where('owner_user_id', $ownerId)->whereIn('email', $chunk->all())
                ->where('reason', EmailSuppression::REASON_UNSUBSCRIBED)->pluck('email') as $e) {
                $unsubscribed[mb_strtolower($e)] = true;
            }
        }

        $out = [];
        foreach ($emails->groupBy('saved_lead_id') as $leadId => $leadEmails) {
            $state = 'sent';
            foreach ($leadEmails as $email) {
                $ev = $events[$email->id] ?? [];
                $s = match (true) {
                    isset($ev[EmailTrackingEvent::OPTED_OUT]) || isset($unsubscribed[mb_strtolower(trim((string) $email->to_email))]) => 'unsubscribed',
                    isset($replied[$email->id]) => 'replied',
                    $email->bounced_at !== null || isset($ev[EmailTrackingEvent::BOUNCED]) => 'bounced',
                    isset($ev[EmailTrackingEvent::LINK_CLICK]) || isset($ev[EmailTrackingEvent::PROVIDER_CLICKED]) => 'clicked',
                    isset($ev[EmailTrackingEvent::OPENED]) || isset($ev[EmailTrackingEvent::PROVIDER_OPENED]) => 'opened',
                    default => 'sent',
                };
                if (self::RANK[$s] > self::RANK[$state]) {
                    $state = $s;
                }
            }
            $last = $leadEmails->sortByDesc(fn ($e) => ($e->sent_at ?? $e->queued_at)?->timestamp ?? 0)->first();
            $out[(int) $leadId] = [
                'state' => $state,
                'emails' => $leadEmails->count(),
                'last' => $last,
                'at' => $last->sent_at ?? $last->queued_at,
            ];
        }

        return $out;
    }

    /** @return array<string, int> count per state, including not_emailed */
    public static function counts(array $byLead, int $totalLeads): array
    {
        $counts = array_fill_keys(array_keys(self::STATES), 0);
        foreach ($byLead as $row) {
            $counts[$row['state']]++;
        }
        $counts['not_emailed'] = max(0, $totalLeads - count($byLead));

        return $counts;
    }
}
