<?php

namespace App\Services\SalesProfile;

use App\Models\UserOffer;
use App\Models\UserSalesProfile;
use App\Support\SkillCatalog;
use Illuminate\Support\Collection;

/**
 * The downloadable AI Sales Profile file (plain text; the Word file holds the same lines).
 *
 * Layout: "[SECTION]" lines, then "Label: value" lines. A value may continue on the next
 * lines until the next label, section or "--- Service ---" / "--- Offer ---" line. Lists
 * have one item per line ("- " in front is optional). Lines starting with "#" are help text
 * and are ignored when the file is read back.
 *
 * The same class writes the file (toText) and reads it back (parse), so a downloaded,
 * edited and re-uploaded file always round-trips.
 */
class ProfileTemplate
{
    public const MARKER = 'CUSTOMER NEAR ME - AI SALES PROFILE';

    /** section key => [title, [label => field]] */
    private const SECTIONS = [
        'business' => ['BUSINESS DETAILS', [
            'company name' => 'company_name',
            'website' => 'website',
            'portfolio links' => 'portfolio_urls',
            'description' => 'description',
        ]],
        'audience' => ['TARGET AUDIENCE', [
            'target industries' => 'target_industries',
            'target locations' => 'target_locations',
        ]],
        'outreach' => ['OUTREACH PREFERENCES', [
            'language' => 'language',
            'tone' => 'tone',
            'sender name' => 'sender_name',
            'postal address' => 'sender_postal_address',
            'signature' => 'signature',
            'ai instructions' => 'ai_instructions',
        ]],
        'skills' => ['SKILLS', []],
        'services' => ['SERVICES', self::ITEM_LABELS],
        'offers' => ['OFFERS', self::ITEM_LABELS],
        'reference' => ['SKILL LIST', []],
    ];

    private const ITEM_LABELS = [
        'title' => 'title',
        'price' => 'price_hint',
        'ideal for' => 'ideal_for',
        'active' => 'is_active',
        'description' => 'description',
    ];

    private const LIST_FIELDS = ['portfolio_urls', 'target_industries', 'target_locations'];

    // ── Write ────────────────────────────────────────────────────────────

    /**
     * @param Collection<int, UserOffer> $items all skills/services/offers of the account
     * @return list<array{0: string, 1: string}> [kind, text] lines; kind = title|help|section|label|text|separator
     */
    public static function lines(UserSalesProfile $profile, Collection $items): array
    {
        $languages = config('ai.languages', []);
        $tones = config('ai.tones', []);
        $out = [];
        $add = function (string $kind, string $text = '') use (&$out) {
            $out[] = [$kind, $text];
        };
        $field = function (string $label, mixed $value) use ($add) {
            $value = trim(str_replace("\r\n", "\n", (string) ($value ?? '')));
            if ($value === '' || !str_contains($value, "\n")) {
                $add('label', "{$label}: {$value}");
                return;
            }
            $add('label', "{$label}:");
            foreach (explode("\n", $value) as $l) {
                $add('text', $l);
            }
        };
        $list = function (string $label, ?array $values) use ($add) {
            $add('label', "{$label}:");
            foreach ($values ?? [] as $v) {
                $add('text', '- ' . $v);
            }
        };

        $add('title', self::MARKER);
        $add('help', '# How to use: write your details after each label. Keep the [SECTION] lines and the labels (the text before ":") as they are.');
        $add('help', '# A value can be several lines long. Lists: one item per line. Empty a value to clear it.');
        $add('help', '# Then upload this file on the AI Sales Profile page. You will see a preview before anything is saved.');
        $add('text');

        $add('section', '[BUSINESS DETAILS]');
        $field('Company name', $profile->company_name);
        $field('Website', $profile->website);
        $list('Portfolio links', $profile->portfolio_urls);
        $field('Description', $profile->description);
        $add('text');

        $add('section', '[TARGET AUDIENCE]');
        $add('help', '# Industries / niches you want to reach, and the countries or cities.');
        $list('Target industries', $profile->target_industries);
        $list('Target locations', $profile->target_locations);
        $add('text');

        $add('section', '[OUTREACH PREFERENCES]');
        $add('help', '# Language options: ' . implode(', ', $languages));
        $add('help', '# Tone options: ' . implode(', ', $tones));
        $field('Language', $languages[$profile->language] ?? $profile->language);
        $field('Tone', $tones[$profile->tone] ?? $profile->tone);
        $field('Sender name', $profile->sender_name);
        $field('Postal address', $profile->sender_postal_address);
        $field('Signature', $profile->signature);
        $field('AI instructions', $profile->ai_instructions);
        $add('text');

        $add('section', '[SKILLS]');
        $add('help', '# One skill per line, ' . SkillCatalog::min() . ' to ' . SkillCatalog::max() . ' skills. Use the exact names from the SKILL LIST at the end of this file.');
        foreach ($items->where('type', UserOffer::TYPE_SKILL) as $skill) {
            $add('text', '- ' . $skill->title);
        }
        $add('text');

        foreach ([UserOffer::TYPE_SERVICE => ['SERVICES', 'Service'], UserOffer::TYPE_OFFER => ['OFFERS', 'Offer']] as $type => [$title, $noun]) {
            $add('section', "[{$title}]");
            $add('help', $type === UserOffer::TYPE_SERVICE
                ? '# Start each service with a "--- Service ---" line. Copy the block to add another one. At least '
                    . UserOffer::limits($type)['min'] . ', up to ' . UserOffer::limits($type)['max'] . ' services.'
                : '# Start each offer with a "--- Offer ---" line. Copy the block to add another one. Active: Yes or No.');
            $typed = $items->where('type', $type)->values();
            $blocks = $typed->isEmpty() ? [null] : $typed->all();   // an empty block shows the shape
            foreach ($blocks as $item) {
                $add('separator', "--- {$noun} ---");
                $field('Title', $item?->title);
                $field('Price', $item?->price_hint);
                $field('Ideal for', $item?->ideal_for);
                $field('Active', $item === null || $item->is_active ? 'Yes' : 'No');
                $field('Description', $item?->description);
                $add('text');
            }
        }

        $add('section', '[SKILL LIST]');
        $add('help', '# For reference only: this part is not imported. Copy skill names from here into [SKILLS].');
        foreach (SkillCatalog::all() as $main => $subs) {
            $add('text', $main . ': ' . implode(', ', $subs));
        }

        return $out;
    }

    public static function toText(UserSalesProfile $profile, Collection $items): string
    {
        return implode("\r\n", array_map(fn ($l) => $l[1], self::lines($profile, $items))) . "\r\n";
    }

    // ── Read ─────────────────────────────────────────────────────────────

    /** True when the text has the section layout of this template (so no AI is needed). */
    public static function looksLikeTemplate(string $text): bool
    {
        $found = 0;
        foreach (self::SECTIONS as [$title]) {
            if (preg_match('/^\s*\[\s*' . preg_quote($title, '/') . '\s*\]\s*$/mi', $text)) {
                $found++;
            }
        }

        return $found >= 2;
    }

    /**
     * Raw values as written in the file (not validated yet).
     *
     * @return array{profile: array<string, mixed>, skills: list<string>, services: list<array>, offers: list<array>, seen: list<string>}
     *   seen = profile fields whose label is present in the file (a missing label keeps the current value);
     *   sections = section keys present (skills/services/offers not in the file are never removed)
     */
    public static function parse(string $text): array
    {
        $result = ['profile' => [], 'skills' => [], 'services' => [], 'offers' => [], 'seen' => [], 'sections' => []];
        $section = null;
        $field = null;      // field currently being filled
        $buffer = [];
        $item = null;       // current service/offer block

        $flush = function () use (&$field, &$buffer, &$item, &$section, &$result) {
            if ($field !== null) {
                $value = self::trimBlock($buffer);
                if ($item !== null) {
                    $item[$field] = $value;
                } else {
                    $result['profile'][$field] = in_array($field, self::LIST_FIELDS, true) ? self::listItems($value) : $value;
                    $result['seen'][] = $field;
                }
            }
            $field = null;
            $buffer = [];
        };
        $closeItem = function () use (&$item, &$section, &$result, $flush) {
            $flush();
            if ($item !== null && array_filter($item, fn ($v) => trim((string) $v) !== '' && !in_array($v, ['Yes', 'yes'], true))) {
                $result[$section][] = $item;
            }
            $item = null;
        };

        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $trim = trim($line);

            if (str_starts_with($trim, '#') || mb_strtoupper($trim) === self::MARKER) {
                continue;
            }

            // [SECTION]
            if (preg_match('/^\[\s*([^\]]+?)\s*\]$/', $trim, $m)) {
                $key = self::sectionKey($m[1]);
                if ($key !== null) {
                    $closeItem();
                    $section = $key;
                    $result['sections'][] = $key;
                    continue;
                }
            }
            if ($section === null || $section === 'reference') {
                continue;
            }

            // --- Service --- / --- Offer ---
            if (in_array($section, ['services', 'offers'], true) && preg_match('/^-{2,}\s*(service|offer)?\s*-{2,}$/i', $trim)) {
                $closeItem();
                $item = [];
                continue;
            }

            if ($section === 'skills') {
                foreach (self::listItems($trim) as $skill) {
                    $result['skills'][] = $skill;
                }
                continue;
            }

            // Label: value
            $labels = self::SECTIONS[$section][1];
            if (preg_match('/^([A-Za-z][A-Za-z ]{1,30}?)\s*:\s*(.*)$/', $trim, $m) && isset($labels[mb_strtolower(trim($m[1]))])) {
                $target = $labels[mb_strtolower(trim($m[1]))];
                if (in_array($section, ['services', 'offers'], true)) {
                    // A second "Title:" without a separator starts a new block
                    if ($item === null || ($target === 'title' && array_key_exists('title', $item))) {
                        $closeItem();
                        $item = [];
                    } else {
                        $flush();
                    }
                } else {
                    $flush();
                }
                $field = $target;
                $buffer = $m[2] !== '' ? [$m[2]] : [];
                continue;
            }

            if ($field !== null) {
                $buffer[] = rtrim($line);
            }
        }
        $closeItem();

        $result['seen'] = array_values(array_unique($result['seen']));
        $result['sections'] = array_values(array_unique($result['sections']));

        return $result;
    }

    private static function sectionKey(string $title): ?string
    {
        $title = mb_strtoupper(preg_replace('/\s+/', ' ', trim($title)));
        foreach (self::SECTIONS as $key => [$name]) {
            if ($title === $name || str_starts_with($title, $name)) {
                return $key;
            }
        }

        return null;
    }

    /** @param list<string> $lines */
    private static function trimBlock(array $lines): string
    {
        while ($lines && trim(end($lines)) === '') {
            array_pop($lines);
        }
        while ($lines && trim($lines[0]) === '') {
            array_shift($lines);
        }

        return trim(implode("\n", $lines));
    }

    /** "- a\n• b\n1. c" or "a, b" on one line → ['a', 'b', 'c']. Commas split only single-line values. */
    public static function listItems(string $value): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) {
            $line = trim(preg_replace('/^\s*(?:[-*•▪◦·]|\d{1,2}[.)])\s+/u', '', $line));
            if ($line !== '') {
                $out[] = $line;
            }
        }

        return $out;
    }
}
