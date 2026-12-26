<?php

namespace App\Services\EmailTracking;

use App\Models\EmailFollowUp;
use App\Models\User;

/**
 * Follow-up 1, 2, 3, 4+ of each lead, from its reminders: every completed reminder is one
 * follow-up done, and the next open reminder is the following one. Leads that are converted,
 * closed or not interested keep their history but never count as ready or upcoming.
 */
class FollowUpStages
{
    public const MAX = 4; // the last box also holds every later follow-up

    public const READY = 'ready';
    public const UPCOMING = 'upcoming';
    public const DONE = 'done';
    public const STATES = [self::READY => 'Ready', self::UPCOMING => 'Upcoming', self::DONE => 'Done'];

    /**
     * @return array<string, array{lead_id: ?int, done: list<int>, open: array<int, string>, state: ?string, stage: int}>
     *         keyed "l{lead id}" or "c{contact id}"; done = completed reminder ids, oldest first; open = reminder id => due date
     */
    public function people(User $owner): array
    {
        $finished = EmailFollowUp::ownedBy($owner)->open()->leadFinished()->pluck('id')->flip();
        $people = [];
        $rows = EmailFollowUp::ownedBy($owner)->whereIn('status', [EmailFollowUp::OPEN, EmailFollowUp::COMPLETED])
            ->orderBy('completed_at')->orderBy('id')->toBase()
            ->get(['id', 'saved_lead_id', 'marketing_contact_id', 'status', 'due_date']);
        foreach ($rows as $r) {
            $key = $r->saved_lead_id ? 'l' . $r->saved_lead_id : 'c' . $r->marketing_contact_id;
            $people[$key] ??= ['lead_id' => $r->saved_lead_id ? (int) $r->saved_lead_id : null, 'done' => [], 'open' => []];
            if ($r->status === EmailFollowUp::COMPLETED) {
                $people[$key]['done'][] = (int) $r->id;
            } elseif (!isset($finished[$r->id])) {
                $people[$key]['open'][(int) $r->id] = substr((string) $r->due_date, 0, 10);
            }
        }

        $today = today()->toDateString();
        foreach ($people as &$p) {
            $p['state'] = $p['open'] === [] ? null : (min($p['open']) <= $today ? self::READY : self::UPCOMING);
            $p['stage'] = min(count($p['done']) + 1, self::MAX);
        }

        return $people;
    }

    /** Is this person counted in the given box? */
    public static function matches(array $person, int $stage, string $state): bool
    {
        return $state === self::DONE ? count($person['done']) >= $stage : $person['state'] === $state && $person['stage'] === $stage;
    }

    /** @return array<int, array{ready: int, upcoming: int, done: int}> people per box, keys 1..MAX */
    public static function counts(array $people): array
    {
        $out = [];
        for ($stage = 1; $stage <= self::MAX; $stage++) {
            foreach (array_keys(self::STATES) as $state) {
                $out[$stage][$state] = count(array_filter($people, fn ($p) => self::matches($p, $stage, $state)));
            }
        }

        return $out;
    }

    /** @return array<int, int> reminder id => which follow-up it is (1, 2, 3…) */
    public static function numbers(array $people): array
    {
        $out = [];
        foreach ($people as $p) {
            foreach ($p['done'] as $i => $id) {
                $out[$id] = $i + 1;
            }
            foreach (array_keys($p['open']) as $id) {
                $out[$id] = count($p['done']) + 1;
            }
        }

        return $out;
    }
}
