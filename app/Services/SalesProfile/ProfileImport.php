<?php

namespace App\Services\SalesProfile;

use App\Http\Requests\AiSalesProfile\UpdateSalesProfileRequest;
use App\Models\User;
use App\Models\UserOffer;
use App\Models\UserSalesProfile;
use App\Support\SafeUrl;
use App\Support\SkillCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

/**
 * Turns values read from an uploaded file (template or AI) into a safe import:
 *  - clean(): applies the same limits as the profile screens and collects warnings
 *    (too long text is shortened, bad links / unknown skills are skipped, never an error page);
 *  - plan(): what would change for this account (preview);
 *  - apply(): writes it in one transaction.
 *
 * Skills, services and offers are matched by type + title (case-insensitive). Items that
 * are not in the file are removed only when $removeMissing is true (the user ticks it).
 */
class ProfileImport
{
    public const MODE_TEMPLATE = 'template';
    public const MODE_AI = 'ai';

    private const TEXT_LIMITS = [
        'company_name' => 150, 'description' => 2000, 'signature' => 1000, 'sender_name' => 120,
        'sender_postal_address' => 500, 'ai_instructions' => 2000,
    ];

    public const PROFILE_LABELS = [
        'company_name' => 'Company name', 'description' => 'Description', 'website' => 'Website',
        'portfolio_urls' => 'Portfolio links', 'target_industries' => 'Target industries',
        'target_locations' => 'Target locations', 'language' => 'Language', 'tone' => 'Tone',
        'sender_name' => 'Sender name', 'sender_postal_address' => 'Postal address',
        'signature' => 'Signature', 'ai_instructions' => 'AI instructions',
    ];

    private const ITEM_FIELDS = ['description', 'price_hint', 'ideal_for', 'is_active'];

    // ── Clean ────────────────────────────────────────────────────────────

    /**
     * @param array $raw from ProfileTemplate::parse() or ProfileAiExtractor::extract()
     * @return array{profile: array, items: array<string, list<array>>, present: list<string>, warnings: list<string>}
     */
    public static function clean(array $raw, string $mode): array
    {
        $warnings = [];
        $profile = [];
        $clearEmpty = $mode === self::MODE_TEMPLATE;   // the template is the full profile: an emptied value clears it

        foreach ((array) ($raw['profile'] ?? []) as $field => $value) {
            if (!array_key_exists($field, self::PROFILE_LABELS) || !in_array($field, (array) ($raw['seen'] ?? []), true)) {
                continue;
            }
            $label = self::PROFILE_LABELS[$field];

            switch ($field) {
                case 'website':
                    $value = trim((string) $value);
                    if ($value === '') {
                        if ($clearEmpty) {
                            $profile[$field] = null;
                        }
                    } elseif (($url = SafeUrl::http($value)) !== null && mb_strlen($url) <= 500) {
                        $profile[$field] = $url;
                    } else {
                        $warnings[] = "Website \"" . mb_strimwidth($value, 0, 60, '…') . "\" is not a valid web address, so the current website was kept.";
                    }
                    break;

                case 'portfolio_urls':
                    $urls = [];
                    foreach ((array) $value as $u) {
                        $url = SafeUrl::http((string) $u);
                        if ($url === null || mb_strlen($url) > 500) {
                            $warnings[] = 'Skipped portfolio link "' . mb_strimwidth((string) $u, 0, 60, '…') . '" (not a valid web address).';
                            continue;
                        }
                        $urls[mb_strtolower($url)] = $url;
                    }
                    $urls = array_values($urls);
                    if (count($urls) > UpdateSalesProfileRequest::MAX_PORTFOLIO_URLS) {
                        $warnings[] = 'Only the first ' . UpdateSalesProfileRequest::MAX_PORTFOLIO_URLS . ' portfolio links were kept.';
                        $urls = array_slice($urls, 0, UpdateSalesProfileRequest::MAX_PORTFOLIO_URLS);
                    }
                    if ($urls !== [] || $clearEmpty) {
                        $profile[$field] = $urls;
                    }
                    break;

                case 'target_industries':
                case 'target_locations':
                    $list = [];
                    foreach ((array) $value as $v) {
                        foreach (preg_split('/\s*,\s*/', (string) $v) as $part) {
                            $part = trim($part);
                            if ($part !== '') {
                                $list[mb_strtolower($part)] = mb_substr($part, 0, 100);
                            }
                        }
                    }
                    $list = array_values($list);
                    if (count($list) > UpdateSalesProfileRequest::MAX_LIST_ITEMS) {
                        $warnings[] = "Only the first " . UpdateSalesProfileRequest::MAX_LIST_ITEMS . " {$label} were kept.";
                        $list = array_slice($list, 0, UpdateSalesProfileRequest::MAX_LIST_ITEMS);
                    }
                    if ($list !== [] || $clearEmpty) {
                        $profile[$field] = $list;
                    }
                    break;

                case 'language':
                case 'tone':
                    $value = trim((string) $value);
                    if ($value === '') {
                        break;   // required: an empty value keeps the current one
                    }
                    $options = config($field === 'language' ? 'ai.languages' : 'ai.tones', []);
                    $key = self::option($value, $options);
                    if ($key === null) {
                        $warnings[] = "{$label} \"" . mb_strimwidth($value, 0, 40, '…') . '" is not one of the options (' . implode(', ', $options) . '), so it was not changed.';
                    } else {
                        $profile[$field] = $key;
                    }
                    break;

                default:
                    $value = trim((string) $value);
                    $max = self::TEXT_LIMITS[$field];
                    if (mb_strlen($value) > $max) {
                        $warnings[] = "{$label} was longer than {$max} characters and was shortened.";
                        $value = rtrim(mb_substr($value, 0, $max));
                    }
                    if ($value !== '' || $clearEmpty) {
                        $profile[$field] = $value === '' ? null : $value;
                    }
            }
        }

        // Skills: names from the catalog only
        $skills = [];
        $unknown = [];
        foreach ((array) ($raw['skills'] ?? []) as $name) {
            $match = self::catalogSkill((string) $name);
            if ($match === null) {
                $unknown[] = (string) $name;
                continue;
            }
            $skills[mb_strtolower($match)] = ['title' => $match, 'description' => null, 'price_hint' => null, 'ideal_for' => null, 'is_active' => true];
        }
        if ($unknown) {
            $warnings[] = 'Skipped ' . count($unknown) . ' skill(s) that are not in the skill list: ' . mb_strimwidth(implode(', ', $unknown), 0, 200, '…')
                . '. Pick the exact names from the skill list.';
        }
        $skills = array_values($skills);
        $skillMax = UserOffer::limits(UserOffer::TYPE_SKILL)['max'];
        if (count($skills) > $skillMax) {
            $warnings[] = "Only the first {$skillMax} skills were kept (the maximum).";
            $skills = array_slice($skills, 0, $skillMax);
        }

        $items = [UserOffer::TYPE_SKILL => $skills];
        foreach (['services' => UserOffer::TYPE_SERVICE, 'offers' => UserOffer::TYPE_OFFER] as $key => $type) {
            $list = [];
            foreach ((array) ($raw[$key] ?? []) as $row) {
                $row = (array) $row;
                $title = trim(preg_replace('/\s+/', ' ', (string) ($row['title'] ?? '')));
                if ($title === '') {
                    $warnings[] = 'Skipped a ' . strtolower(UserOffer::TYPES[$type]) . ' without a title.';
                    continue;
                }
                $list[mb_strtolower(mb_substr($title, 0, 150))] = [
                    'title' => mb_substr($title, 0, 150),
                    'description' => self::short($row['description'] ?? null, 1000, "Description of \"{$title}\"", $warnings),
                    'price_hint' => self::short($row['price_hint'] ?? null, 100, "Price of \"{$title}\"", $warnings),
                    'ideal_for' => self::short($row['ideal_for'] ?? null, 255, "\"Ideal for\" of \"{$title}\"", $warnings),
                    'is_active' => self::yes($row['is_active'] ?? null),
                ];
            }
            $list = array_values($list);
            $max = UserOffer::limits($type)['max'];
            if (count($list) > $max) {
                $warnings[] = "Only the first {$max} " . strtolower(UserOffer::TYPES[$type]) . 's were kept (the maximum).';
                $list = array_slice($list, 0, $max);
            }
            $items[$type] = $list;
        }

        // Types the file speaks about: only these can have items removed
        $present = [];
        foreach (['skills' => UserOffer::TYPE_SKILL, 'services' => UserOffer::TYPE_SERVICE, 'offers' => UserOffer::TYPE_OFFER] as $key => $type) {
            if ($mode === self::MODE_TEMPLATE ? in_array($key, (array) ($raw['sections'] ?? []), true) : $items[$type] !== []) {
                $present[] = $type;
            }
        }

        return ['profile' => $profile, 'items' => $items, 'present' => $present, 'warnings' => array_values(array_unique($warnings))];
    }

    // ── Plan ─────────────────────────────────────────────────────────────

    /**
     * @return array{profile: array<string, array{0: mixed, 1: mixed}>, items: array<string, list<array>>, warnings: list<string>, errors: list<string>, changes: int}
     */
    public static function plan(User $owner, array $clean, bool $removeMissing): array
    {
        $current = UserSalesProfile::forOwner($owner);
        $profileChanges = [];
        foreach ($clean['profile'] as $field => $new) {
            if (self::norm($current->{$field}) !== self::norm($new)) {
                $profileChanges[$field] = [$current->{$field}, $new];
            }
        }

        $existing = UserOffer::ownedBy($owner)->ordered()->get();
        $items = [];
        $warnings = [];
        foreach (UserOffer::TYPES as $type => $label) {
            $mine = $existing->where('type', $type);
            $rows = [];
            $matched = [];
            foreach ($clean['items'][$type] ?? [] as $item) {
                $match = $mine->first(fn (UserOffer $o) => mb_strtolower(trim($o->title)) === mb_strtolower($item['title']));
                if ($match) {
                    $matched[] = $match->id;
                    $diff = $type === UserOffer::TYPE_SKILL ? [] : array_values(array_filter(self::ITEM_FIELDS, fn ($f) => self::norm($match->{$f}) !== self::norm($item[$f])));
                    $rows[] = ['action' => $diff ? 'update' : 'same', 'item' => $item, 'id' => $match->id, 'diff' => $diff];
                } else {
                    $rows[] = ['action' => 'create', 'item' => $item, 'id' => null, 'diff' => []];
                }
            }
            foreach ($mine->whereNotIn('id', $matched) as $left) {
                $rows[] = ['action' => $removeMissing && in_array($type, $clean['present'] ?? [], true) ? 'delete' : 'keep', 'item' => $left->only(['title', 'description', 'price_hint', 'ideal_for', 'is_active']), 'id' => $left->id, 'diff' => []];
            }

            // Respect the maximum: new items beyond it are not added
            $limits = UserOffer::limits($type);
            $kept = count(array_filter($rows, fn ($r) => in_array($r['action'], ['same', 'update', 'keep'], true)));
            $room = max(0, $limits['max'] - $kept);
            $skipped = 0;
            foreach ($rows as &$r) {
                if ($r['action'] === 'create') {
                    if ($room > 0) {
                        $room--;
                    } else {
                        $r['action'] = 'skip';
                        $skipped++;
                    }
                }
            }
            unset($r);
            $plural = strtolower($label) . 's';
            if ($skipped) {
                $warnings[] = "{$skipped} new {$plural} will not be added: you can have up to {$limits['max']} {$plural}. Tick \"Remove items that are not in the file\" or remove some first.";
            }
            $final = count(array_filter($rows, fn ($r) => in_array($r['action'], ['same', 'update', 'keep', 'create'], true)));
            if ($limits['min'] > 0 && $final < $limits['min']) {
                $warnings[] = "After this import you will have {$final} {$plural}. You need at least {$limits['min']}; add more later on the {$label}s tab.";
            }
            $items[$type] = $rows;
        }

        // Final safety net: the same rules as the profile form
        $errors = [];
        $merged = array_merge(
            ['language' => $current->language ?: 'en', 'tone' => $current->tone ?: 'professional'],
            array_filter($clean['profile'], fn ($v) => $v !== null)
        );
        $v = Validator::make($merged, (new UpdateSalesProfileRequest())->rules());
        if ($v->fails()) {
            $errors = $v->errors()->all();
        }

        $changes = count($profileChanges);
        foreach ($items as $rows) {
            $changes += count(array_filter($rows, fn ($r) => in_array($r['action'], ['create', 'update', 'delete'], true)));
        }

        return ['profile' => $profileChanges, 'items' => $items, 'warnings' => $warnings, 'errors' => $errors, 'changes' => $changes];
    }

    // ── Apply ────────────────────────────────────────────────────────────

    public static function apply(User $owner, User $actor, array $clean, bool $removeMissing): array
    {
        $plan = self::plan($owner, $clean, $removeMissing);
        if ($plan['errors']) {
            throw new \InvalidArgumentException(implode(' ', $plan['errors']));
        }

        $deletedOffers = [];
        DB::transaction(function () use ($owner, $actor, $clean, $plan, &$deletedOffers) {
            if ($plan['profile'] !== [] || !UserSalesProfile::where('owner_user_id', $owner->id)->exists()) {
                $profile = UserSalesProfile::forOwner($owner);
                foreach ($plan['profile'] as $field => [, $new]) {
                    $profile->{$field} = $new;
                }
                $profile->owner_user_id = $owner->id;       // never from input
                $profile->updated_by_user_id = $actor->id;
                $profile->save();
            }

            foreach ($plan['items'] as $type => $rows) {
                $sort = (int) UserOffer::ownedBy($owner)->where('type', $type)->max('sort_order');
                foreach ($rows as $r) {
                    if ($r['action'] === 'create') {
                        $offer = new UserOffer(['type' => $type] + array_intersect_key($r['item'], array_flip(['title', 'description', 'price_hint', 'ideal_for', 'is_active'])));
                        $offer->owner_user_id = $owner->id;
                        $offer->sort_order = ++$sort;
                        $offer->save();
                    } elseif ($r['action'] === 'update') {
                        UserOffer::ownedBy($owner)->whereKey($r['id'])->first()
                            ?->fill(array_intersect_key($r['item'], array_flip(self::ITEM_FIELDS)))->save();
                    } elseif ($r['action'] === 'delete') {
                        UserOffer::ownedBy($owner)->whereKey($r['id'])->delete();
                        if ($type === UserOffer::TYPE_OFFER) {
                            $deletedOffers[] = (int) $r['id'];
                        }
                    }
                }
            }
        });

        if ($deletedOffers && Schema::hasTable('builder_offers')) {
            foreach ($deletedOffers as $id) {
                \App\Services\OfferBuilder\ProfileOfferSync::forgetProfileOffer($owner, $id);
            }
        }

        return $plan;
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Option key from a key or its label ("ur", "Urdu", "short & direct"). */
    private static function option(string $value, array $options): ?string
    {
        $needle = mb_strtolower(trim($value));
        foreach ($options as $key => $label) {
            if ($needle === mb_strtolower((string) $key) || $needle === mb_strtolower($label)) {
                return (string) $key;
            }
        }
        foreach ($options as $key => $label) {   // "Professional tone", "English (US)"
            if (str_starts_with($needle, mb_strtolower($label))) {
                return (string) $key;
            }
        }

        return null;
    }

    /** Exact catalog sub skill for a name, ignoring case, spaces and punctuation. */
    public static function catalogSkill(string $name): ?string
    {
        $simple = fn (string $s) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($s));
        $needle = $simple($name);
        if ($needle === '') {
            return null;
        }
        // "Web Development: Laravel Development" → the part after the colon
        if (str_contains($name, ':')) {
            $after = $simple(substr($name, strrpos($name, ':') + 1));
            if ($after !== '') {
                $needle = $after;
            }
        }
        foreach (SkillCatalog::all() as $subs) {
            foreach ($subs as $sub) {
                if ($simple($sub) === $needle) {
                    return $sub;
                }
            }
        }

        return null;
    }

    private static function short(mixed $value, int $max, string $label, array &$warnings): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $warnings[] = "{$label} was longer than {$max} characters and was shortened.";
            $value = rtrim(mb_substr($value, 0, $max));
        }

        return $value;
    }

    private static function yes(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $v = mb_strtolower(trim((string) ($value ?? '')));

        return !in_array($v, ['no', 'n', 'false', '0', 'off', 'inactive', 'disabled', 'paused'], true);
    }

    public static function norm(mixed $v): string
    {
        if (is_array($v)) {
            return json_encode(array_values($v));
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        return trim(str_replace("\r\n", "\n", (string) ($v ?? '')));
    }
}
