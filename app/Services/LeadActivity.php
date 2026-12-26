<?php

namespace App\Services;

use App\Models\AiLeadAnalysis;
use App\Models\EmailFollowUp;
use App\Models\EmailReplyRecord;
use App\Models\EmailTrackingEvent;
use App\Models\LeadStatusChange;
use App\Models\OutboundEmail;
use App\Models\SavedLead;
use App\Models\User;
use App\Services\EmailTracking\FollowUpDraftService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * My Leads → click a lead: everything that happened to it, oldest first. Found, analysed,
 * opportunity, every email with its text and result, follow-up 1, 2, 3…, replies and the outcome.
 * Always scoped to the viewer's account; the caller checks that the lead belongs to it.
 */
class LeadActivity
{
    private const MAX_EMAILS = 100;

    /** @return array{steps: list<array>, progress: list<array{label: string, done: bool}>, summary: string} */
    public function for(User $owner, SavedLead $lead): array
    {
        $emails = OutboundEmail::ownedBy($owner)->where('saved_lead_id', $lead->id)->where('status', '!=', OutboundEmail::STATUS_CANCELLED)
            ->with(['draft', 'reply'])->latest('id')->limit(self::MAX_EMAILS)->get()->sortBy(fn ($e) => $this->emailAt($e)->getTimestamp())->values();
        $sent = $emails->where('status', OutboundEmail::STATUS_SENT)->values();
        $events = $this->events($owner, $emails);
        $analyses = AiLeadAnalysis::ownedBy($owner)->where('saved_lead_id', $lead->id)->with(['recommendedOffer', 'audit', 'createdBy:id,name'])->latest('id')->limit(5)->get();
        $reminders = EmailFollowUp::ownedBy($owner)->where('saved_lead_id', $lead->id)->with('completedBy:id,name')->orderBy('completed_at')->orderBy('id')->get();
        $changes = LeadStatusChange::where('saved_lead_id', $lead->id)->with('user:id,name')->oldest('created_at')->orderBy('id')->get();

        $done = $reminders->where('status', EmailFollowUp::COMPLETED)->values();
        [$numbers, $byHand] = $this->matchFollowUps($done, $sent);

        $steps = array_merge(
            [$this->found($lead)],
            $analyses->flatMap(fn ($a) => $this->analysis($a))->all(),
            $emails->map(fn ($e) => $this->email($e, $numbers[$e->id] ?? [], $e->id === $sent->first()?->id, $events[$e->id] ?? []))->all(),
            $emails->filter(fn ($e) => $e->reply)->map(fn ($e) => $this->step($e->reply->reply_received_at, 'fa-reply', 'green', 'Reply: ' . $e->reply->label(), 'To: ' . $e->subject, $e->reply->notes ? [$e->reply->notes] : []))->all(),
            $this->optOuts($events),
            $byHand,
            $this->otherReminders($owner, $reminders, $done->count()),
            $changes->map(fn ($c) => $this->status($c->to_status, $c->created_at, $c->user?->name ?? 'automatic', 'Was: ' . LeadStatusChange::label($c->from_status)))->all(),
        );
        usort($steps, fn ($a, $b) => [$a['upcoming'], $a['at']->getTimestamp()] <=> [$b['upcoming'], $b['at']->getTimestamp()]);

        // Statuses set before their history was kept: the outcome is known, the day is not
        $outcome = in_array($lead->contact_status, SavedLead::FINISHED_STATUSES, true) ? $lead->contact_status : null;
        if ($outcome && $changes->last()?->to_status !== $outcome) {
            $steps[] = $this->status($outcome, null, null, 'The date was not recorded.');
        }

        $opened = collect($events)->contains(fn ($e) => isset($e['opened']) || isset($e['clicked']));

        return [
            'steps' => $steps,
            'progress' => [
                ['label' => 'Found', 'done' => true],
                ['label' => 'AI analysed', 'done' => $analyses->contains('status', AiLeadAnalysis::STATUS_COMPLETED)],
                ['label' => 'Opportunity', 'done' => $analyses->contains(fn ($a) => $this->hasOpportunity($a))],
                ['label' => 'Email sent', 'done' => $sent->isNotEmpty()],
                ['label' => 'Opened', 'done' => $opened],
                ['label' => 'Follow-ups' . ($done->isEmpty() ? '' : ' (' . $done->count() . ')'), 'done' => $done->isNotEmpty()],
                ['label' => 'Replied', 'done' => $emails->contains(fn ($e) => $e->reply !== null)],
                ['label' => 'Converted', 'done' => $outcome === 'converted'],
            ],
            'summary' => $this->summary($lead, $outcome, $changes, $sent->count(), $done->count()),
        ];
    }

    private function summary(SavedLead $lead, ?string $outcome, Collection $changes, int $sent, int $done): string
    {
        $counts = $sent . ' ' . ($sent === 1 ? 'email' : 'emails') . ' sent, ' . $done . ' ' . ($done === 1 ? 'follow-up' : 'follow-ups') . ' done';
        $at = $outcome ? $changes->where('to_status', $outcome)->last()?->created_at : null;
        if (!$outcome) {
            return LeadStatusChange::label($lead->contact_status) . ' · ' . $counts;
        }
        $days = $at ? (int) $lead->created_at->copy()->startOfDay()->diffInDays($at->copy()->startOfDay()) : null;

        return LeadStatusChange::label($outcome) . match (true) {
            $days === null => '',
            $days === 0 => ' on the day it was found',
            default => " after {$days} " . ($days === 1 ? 'day' : 'days'),
        } . ' · ' . $counts;
    }

    private function step(?\DateTimeInterface $at, string $icon, string $tone, string $title, ?string $detail = null, array $lines = [], array $extra = []): array
    {
        return $extra + ['at' => $at ? Carbon::instance($at) : null, 'icon' => $icon, 'tone' => $tone, 'title' => $title, 'detail' => $detail, 'lines' => array_values(array_filter($lines)),
            'by' => null, 'subject' => null, 'body' => null, 'badges' => [], 'upcoming' => false, 'date_only' => false];
    }

    private function found(SavedLead $lead): array
    {
        $imported = $lead->found_via_api === SavedLead::SOURCE_IMPORT;
        $search = trim(implode(' in ', array_filter([(string) $lead->search_query, (string) $lead->search_location])));

        return $this->step($lead->created_at, $imported ? 'fa-file-import' : 'fa-magnifying-glass', 'slate', $imported ? 'Lead imported' : 'Lead found',
            !$imported && $search !== '' ? 'Search: ' . $search : null, [
                $lead->rating ? "Rating {$lead->rating} · " . (int) $lead->total_reviews . ' reviews' : null,
                $lead->website ? 'Website: ' . $lead->website : 'No website',
                $lead->seo_score !== null && $lead->seo_score >= 0 ? "SEO score: {$lead->seo_score}/100" : null,
            ], ['by' => $lead->user?->name]);
    }

    private function hasOpportunity(AiLeadAnalysis $a): bool
    {
        return $a->status === AiLeadAnalysis::STATUS_COMPLETED && ($a->recommendedOffer || $a->likely_needs || $a->audit?->verified_findings);
    }

    /** @return list<array> */
    private function analysis(AiLeadAnalysis $a): array
    {
        if ($a->status !== AiLeadAnalysis::STATUS_COMPLETED) {
            return [$this->step($a->finished_at ?? $a->created_at, 'fa-wand-magic-sparkles', $a->isOpen() ? 'slate' : 'red', $a->isOpen() ? 'AI analysis is running' : 'AI analysis did not finish', $a->error_message, [], ['by' => $a->createdBy?->name])];
        }
        $at = $a->finished_at ?? $a->updated_at;
        $steps = [$this->step($at, 'fa-wand-magic-sparkles', 'violet', 'Analysed by AI', AiLeadAnalysis::WEBSITE_LABELS[$a->website_status] ?? null, [$a->business_summary], ['by' => $a->createdBy?->name])];
        if ($this->hasOpportunity($a)) {
            $findings = collect($a->audit?->verified_findings ?? [])->pluck('description')->filter()->take(5)->map(fn ($d) => 'Website: ' . $d);
            $needs = collect($a->likely_needs ?? [])->map(fn ($n) => is_array($n) ? ($n['need'] ?? null) : $n)->filter()->take(5)->map(fn ($n) => 'Need: ' . $n);
            $steps[] = $this->step($at, 'fa-bullseye', 'orange', 'Opportunity found' . ($a->recommendedOffer ? ': ' . $a->recommendedOffer->title : ''), $a->match_reason, $needs->concat($findings)->all());
        }

        return $steps;
    }

    private function emailAt(OutboundEmail $e): Carbon
    {
        return $e->sent_at ?? $e->queued_at ?? $e->created_at;
    }

    private function email(OutboundEmail $e, array $numbers, bool $first, array $events): array
    {
        $what = match (true) {
            $numbers !== [] => 'Follow-up ' . implode(' and ', $numbers),
            $first => 'First email',
            (bool) $e->campaign_id => 'Campaign email',
            default => 'Email',
        };
        [$state, $tone] = match (true) {
            $e->status === OutboundEmail::STATUS_SENT => ['sent', $e->bounced_at ? 'red' : 'blue'],
            $e->status === OutboundEmail::STATUS_FAILED => [$e->isUnknown() ? 'may not have been sent' : 'was not sent', 'red'],
            default => ['is waiting to be sent', 'slate'],
        };
        $times = fn (array $ev) => ($ev['count'] > 1 ? " {$ev['count']} times, first" : '') . ' ' . $ev['first']->format('M j, H:i');
        $draft = $e->draft;
        $badges = array_filter([
            $draft ? match (true) {
                $draft->prompt_version === FollowUpDraftService::VERSION_TEMPLATE => ['slate', $draft->user_edited ? 'Template, edited' : 'Template'],
                (bool) $draft->model => ['violet', $draft->user_edited ? 'Written by AI, edited' : 'Written by AI'],
                default => null,
            } : null,
            $e->delivered_at && !$e->bounced_at ? ['green', 'Delivered'] : null,
            isset($events['opened']) ? ['amber', 'Opened' . $times($events['opened'])] : null,
            isset($events['clicked']) ? ['violet', 'Clicked' . $times($events['clicked'])] : null,
            $e->bounced_at ? ['red', 'Bounced ' . $e->bounced_at->format('M j, H:i')] : null,
            $e->reply ? ['green', 'Replied'] : null,
        ]);

        return $this->step($this->emailAt($e), $numbers !== [] ? 'fa-share' : 'fa-paper-plane', $tone, "{$what} {$state}", $e->providerLabel() . ' · to ' . $e->to_email, [],
            ['subject' => (string) $e->subject, 'body' => (string) $e->body, 'badges' => array_values($badges)]);
    }

    /** Opens and clicks by a person, and unsubscribes, per email. @return array<int, array<string, array{count: int, first: Carbon}>> */
    private function events(User $owner, Collection $emails): array
    {
        $types = [
            EmailTrackingEvent::OPENED => 'opened', EmailTrackingEvent::PROVIDER_OPENED => 'opened',
            EmailTrackingEvent::LINK_CLICK => 'clicked', EmailTrackingEvent::PROVIDER_CLICKED => 'clicked', EmailTrackingEvent::OPTED_OUT => 'opted_out',
        ];
        $rows = $emails->isEmpty() ? [] : EmailTrackingEvent::ownedBy($owner)->whereIn('outbound_email_id', $emails->pluck('id'))
            ->whereIn('event_type', array_keys($types))
            ->where(fn ($q) => $q->whereNotIn('event_type', [EmailTrackingEvent::OPENED, EmailTrackingEvent::LINK_CLICK])->orWhere('classification', EmailTrackingEvent::HUMAN))
            ->toBase()->groupBy('outbound_email_id', 'event_type')
            ->selectRaw('outbound_email_id, event_type, COUNT(*) as n, MIN(occurred_at) as first_at')->get();
        $out = [];
        foreach ($rows as $r) {
            $key = $types[$r->event_type];
            $first = Carbon::parse($r->first_at);
            $old = $out[$r->outbound_email_id][$key] ?? null;
            $out[$r->outbound_email_id][$key] = ['count' => (int) $r->n + ($old['count'] ?? 0), 'first' => $old && $old['first']->lt($first) ? $old['first'] : $first];
        }

        return $out;
    }

    /** @return list<array> */
    private function optOuts(array $events): array
    {
        $first = collect($events)->pluck('opted_out')->filter()->sortBy(fn ($e) => $e['first']->getTimestamp())->first();

        return $first ? [$this->step($first['first'], 'fa-user-slash', 'red', 'Unsubscribed')] : [];
    }

    /**
     * Which email was follow-up 1, 2, 3… (same numbering as the Follow-up boxes). A reminder closed
     * without an email ("Mark done") becomes its own step.
     * @return array{0: array<int, list<int>>, 1: list<array>}
     */
    private function matchFollowUps(Collection $done, Collection $sent): array
    {
        $numbers = [];
        $steps = [];
        foreach ($done as $i => $f) {
            $email = $sent->last(fn ($e) => (int) ($e->draft?->evidence_snapshot['follow_up_id'] ?? 0) === (int) $f->id);
            if (!$email && $f->completed_at && str_contains((string) $f->notes, 'Followed up by email:')) {
                $email = $sent->last(fn ($e) => $e->sent_at && $e->sent_at->lte($f->completed_at) && $e->sent_at->gte($f->completed_at->copy()->subDay()));
            }
            if ($email) {
                $numbers[$email->id][] = $i + 1;
            } else {
                $steps[] = $this->step($f->completed_at ?? $f->updated_at, 'fa-check', 'green', 'Follow-up ' . ($i + 1) . ' marked as done', null, [$f->notes], ['by' => $f->completedBy?->name]);
            }
        }

        return [$numbers, $steps];
    }

    /** Cancelled reminders, and the next one that is still open. @return list<array> */
    private function otherReminders(User $owner, Collection $reminders, int $done): array
    {
        $steps = [];
        foreach ($reminders->where('status', EmailFollowUp::CANCELLED) as $f) {
            $reason = $f->cancel_reason && $f->cancel_reason !== 'user' ? 'Reason: ' . str_replace('_', ' ', $f->cancel_reason) : null;
            $steps[] = $this->step($f->updated_at, 'fa-ban', 'slate', 'Follow-up reminder cancelled', $reason);
        }
        $open = $reminders->where('status', EmailFollowUp::OPEN);
        $next = $open->isEmpty() ? null : $open->whereNotIn('id', EmailFollowUp::hiddenIds($owner->id))->sortBy('due_date')->first();
        if ($next) {
            $steps[] = $this->step($next->due_date, 'fa-bell', 'orange', 'Next: follow-up ' . ($done + 1) . ($next->due_date->lte(today()) ? ' is ready to send' : ' is planned'), null, [$next->notes], ['upcoming' => true, 'date_only' => true]);
        }

        return $steps;
    }

    private function status(string $status, ?\DateTimeInterface $at, ?string $by, ?string $detail): array
    {
        [$icon, $tone] = match ($status) {
            'converted' => ['fa-trophy', 'green'],
            'closed', 'not_interested' => ['fa-circle-xmark', 'red'],
            default => ['fa-tag', 'slate'],
        };

        return $this->step($at, $icon, $tone, $status === 'converted' ? 'Lead converted' : 'Status: ' . LeadStatusChange::label($status), $detail, [], ['by' => $by]);
    }
}
