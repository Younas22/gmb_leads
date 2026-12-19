<?php

namespace App\Services\Leads;

use App\Models\City;
use App\Models\Country;
use App\Models\SavedLead;
use App\Models\State;
use App\Models\User;
use App\Support\LeadImportColumns;
use App\Support\SafeUrl;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Saves the rows of a leads sheet as the user's leads, like the extension does for scraped ones. */
class LeadImportService
{
    private const STATUSES = ['not_contacted', 'contacted', 'responded', 'converted', 'closed'];
    private const COUNTRY_ALIASES = ['uk' => 'United Kingdom', 'uae' => 'United Arab Emirates'];
    private const MAX_WARNINGS = 50;

    /** @var array<string, int|null> */
    private array $locations = [];

    /** @var list<string> */
    private array $warnings = [];

    private int $warningCount = 0;

    /**
     * One import at a time per account, so two uploads can not both add the same lead.
     *
     * @param array{found: array<string, string>, rows: array<int, array<string, string>>} $sheet
     * @param list<string> $columns  the columns the user left checked
     * @return array{saved: int, duplicates: int, duplicate_rows: list<string>, no_name: int, over_limit: int, failed: int, warnings: list<string>, warning_count: int}
     */
    public function import(User $user, array $sheet, array $columns): array
    {
        $lock = Cache::lock('lead-import:' . $user->getAccountOwner()->id, 300);
        if (!$lock->get()) {
            throw new LeadImportException('Another import is still running for your account. Wait for it to finish and try again.');
        }

        try {
            return $this->run($user, $sheet, $columns);
        } finally {
            $lock->release();
        }
    }

    private function run(User $user, array $sheet, array $columns): array
    {
        $this->locations = $this->warnings = [];
        $this->warningCount = 0;

        $this->checkColumns($sheet['found'], $columns);

        // Imported leads use the same daily allowance as leads saved from the extension
        $limit = $user->getCreditLimit();
        $slots = $limit === -1 ? PHP_INT_MAX : max(0, $limit - $user->getCreditsUsed());
        if ($slots === 0) {
            throw new LeadImportException("You have reached your daily leads limit ({$limit}). Upgrade your plan or try again tomorrow.");
        }

        $result = ['saved' => 0, 'duplicates' => 0, 'duplicate_rows' => [], 'no_name' => 0, 'over_limit' => 0, 'failed' => 0];
        $seen = $this->existing($user);
        $wanted = array_flip($columns);

        DB::transaction(function () use ($user, $sheet, $wanted, $slots, &$result, &$seen) {
            foreach ($sheet['rows'] as $number => $row) {
                $row = array_intersect_key($row, $wanted);
                if (($row['name'] ?? '') === '') {
                    $result['no_name']++;
                    continue;
                }

                $lead = $this->attributes($row, $number);
                $keys = $this->identity($lead['place_id'], $lead['name'], $lead['address'], $lead['phone'], $lead['email']);
                if ($this->isDuplicate($keys, $seen)) {
                    $result['duplicates']++;
                    if (count($result['duplicate_rows']) < self::MAX_WARNINGS) {
                        $result['duplicate_rows'][] = "Row {$number}: {$lead['name']}";
                    }
                    continue;
                }
                if ($result['saved'] >= $slots) {
                    $result['over_limit']++;
                    continue;
                }

                try {
                    DB::transaction(fn () => SavedLead::create(['user_id' => $user->id] + $lead));
                } catch (\Illuminate\Database\QueryException $e) {
                    report($e);
                    $result['failed']++;
                    $this->warn($number, 'could not be saved');
                    continue;
                }
                $result['saved']++;
                $seen += array_fill_keys($keys, true);
            }
        });

        return $result + ['warnings' => $this->warnings, 'warning_count' => $this->warningCount];
    }

    /** Every checked column must be in the file; missing ones have to be unchecked first. */
    private function checkColumns(array $found, array $columns): void
    {
        foreach (LeadImportColumns::REQUIRED as $key) {
            if (!in_array($key, $columns, true)) {
                throw new LeadImportException('The "' . LeadImportColumns::label($key) . '" column is required.');
            }
        }

        $missing = array_filter($columns, fn ($key) => !isset($found[$key]));
        if ($missing) {
            throw new LeadImportException('These columns are not in your file: '
                . implode(', ', array_map([LeadImportColumns::class, 'label'], $missing))
                . '. Add them to the file or uncheck them.');
        }
    }

    private function attributes(array $row, int $number): array
    {
        $get = fn (string $key) => $row[$key] ?? '';
        $cut = fn (string $key, int $max) => $get($key) === '' ? null : mb_substr($get($key), 0, $max);

        $email = strtolower($get('email'));
        if ($email !== '' && (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $this->warn($number, 'Email is not valid and was left empty');
            $email = '';
        }

        $profile = $this->url($get('google_profile_url'), 'GMB Profile URL', $number);

        $social = [];
        foreach (LeadImportColumns::SOCIAL as $key) {
            if ($link = $this->url($get($key), LeadImportColumns::label($key), $number)) {
                $social[] = $link;
            }
        }

        $status = str_replace([' ', '-'], '_', strtolower($get('contact_status')));
        $status = $status === '' || $status === 'pending' ? 'not_contacted' : $status;
        if (!in_array($status, self::STATUSES, true)) {
            $this->warn($number, 'Contact Status is not known, so "Not contacted" was used');
            $status = 'not_contacted';
        }

        [$country, $state, $city] = $this->location($get('country'), $get('state'), $get('city'), $number);

        $reviews = str_replace([',', ' '], '', $get('total_reviews'));
        if ($reviews !== '' && (!ctype_digit($reviews) || strlen($reviews) > 9)) {
            $this->warn($number, 'Total Reviews is not a whole number, so 0 was used');
            $reviews = '0';
        }

        // JSON columns are encoded the same way as in the extension's save, which the export relies on
        return [
            'place_id'           => $this->placeId($profile),
            'name'               => $cut('name', 255),
            'address'            => $cut('address', 2000),
            'phone'              => $cut('phone', 50),
            'website'            => $this->url($get('website'), 'Website', $number),
            'email'              => $email !== '' ? $email : null,
            'latitude'           => $this->number($get('latitude'), -90, 90, 'Latitude', $number),
            'longitude'          => $this->number($get('longitude'), -180, 180, 'Longitude', $number),
            'city'               => $city,
            'state'              => $state,
            'country'            => $country,
            'postal_code'        => $cut('postal_code', 20),
            'category'           => $cut('category', 100),
            'rating'             => $this->number($get('rating'), 0, 5, 'Rating', $number),
            'total_reviews'      => (int) $reviews,
            'last_review_date'   => $this->date($get('last_review_date'), $number),
            'opening_hours'      => json_encode(array_values(array_filter(array_map('trim', preg_split('/[;\r\n]+/', mb_substr($get('opening_hours'), 0, 2000))), fn ($v) => $v !== ''))),
            'google_profile_url' => $profile,
            'social_links'       => json_encode($social),
            'reviews_sample'     => json_encode([]),
            'search_query'       => $cut('search_query', 255),
            'found_via_api'      => SavedLead::SOURCE_IMPORT,
            'contact_status'     => $status,
            'notes'              => $cut('notes', 5000),
        ];
    }

    /** Same place id the extension stores for a profile link, so a scraped lead is recognised. */
    private function placeId(?string $profile): ?string
    {
        if ($profile && str_contains($profile, 'maps.google.com')) {
            if (preg_match('/!19s(ChIJ[^?&!]+)/', $profile, $m)) {
                return urldecode($m[1]);
            }
            if (preg_match('/cid=(\d+)/', $profile, $m)) {
                return $m[1];
            }
        }

        return $profile;
    }

    /** @return array<string, true> identity keys of the leads the account (company and team) already has */
    private function existing(User $user): array
    {
        $seen = [];
        $leads = SavedLead::whereIn('user_id', $user->getQuotaUserIds())->toBase()->select('id', 'place_id', 'name', 'address', 'phone', 'email');
        foreach ($leads->lazyById(2000) as $lead) {
            $seen += array_fill_keys($this->identity($lead->place_id, $lead->name, $lead->address, $lead->phone, $lead->email), true);
        }

        return $seen;
    }

    /**
     * What identifies a lead: its Google profile, phone, email, or name with address.
     * "bare" marks a lead that has only a name; "n" is the name of every lead.
     *
     * @return list<string>
     */
    private function identity(?string $placeId, ?string $name, ?string $address, ?string $phone, ?string $email): array
    {
        $plain = fn (?string $text) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(mb_scrub((string) $text)));
        $name = $plain($name);
        $address = $plain($address);
        $digits = ltrim(preg_replace('/\D/', '', (string) $phone), '0');
        $email = strtolower(trim((string) $email));

        $keys = [];
        if ($placeId) {
            $keys[] = 'p:' . $placeId;
        }
        if ($address !== '') {
            $keys[] = "a:{$name}|{$address}";
        }
        if ($email !== '') {
            $keys[] = 'e:' . $email;
        }
        if (strlen($digits) >= 7) {
            // +92 300 1234567, 0092-300-1234567 and 0300 1234567 are the same number
            $keys[] = 't:' . substr($digits, -10);
        }
        if ($digits !== '') {
            $keys[] = "nt:{$name}|" . substr($digits, -9);
        }

        return [...($keys ?: ["bare:{$name}"]), "n:{$name}"];
    }

    /** @param list<string> $keys @param array<string, true> $seen */
    private function isDuplicate(array $keys, array $seen): bool
    {
        $name = substr(end($keys), 2);
        if (str_starts_with($keys[0], 'bare:')) {
            return isset($seen["n:{$name}"]); // nothing but a name to compare
        }

        return isset($seen["bare:{$name}"]) || array_intersect_key($seen, array_flip(array_slice($keys, 0, -1))) !== [];
    }

    /** @return array{0: int|null, 1: int|null, 2: int|null} country, state and city ids (what the filters use) */
    private function location(string $country, string $state, string $city, int $number): array
    {
        $country = self::COUNTRY_ALIASES[strtolower($country)] ?? $country;

        $countryId = $country === '' ? null : $this->lookup("c|{$country}", fn () => Country::where('name', $country)
            ->orWhere('iso2', strtoupper($country))->orWhere('iso3', strtoupper($country))->value('id'));
        $stateId = $state === '' || !$countryId ? null : $this->lookup("s|{$countryId}|{$state}", fn () => State::where('country_id', $countryId)
            ->where(fn ($q) => $q->where('name', $state)->orWhere('state_code', strtoupper($state)))->value('id'));
        $cityId = $city === '' || !$stateId ? null : $this->lookup("t|{$stateId}|{$city}", fn () => City::where('state_id', $stateId)
            ->where('name', $city)->value('id'));

        $lost = array_keys(array_filter([
            'Country' => $country !== '' && !$countryId,
            'State'   => $state !== '' && !$stateId,
            'City'    => $city !== '' && !$cityId,
        ]));
        if ($lost) {
            $this->warn($number, implode(', ', $lost) . ' not recognised and left empty');
        }

        return [$countryId, $stateId, $cityId];
    }

    private function lookup(string $key, callable $find): ?int
    {
        $key = mb_strtolower($key);
        if (!array_key_exists($key, $this->locations)) {
            $this->locations[$key] = $find();
        }

        return $this->locations[$key];
    }

    private function url(string $value, string $label, int $number): ?string
    {
        if ($value === '') {
            return null;
        }
        $url = SafeUrl::http($value);
        if ($url === null || strlen($url) > 500) {
            $this->warn($number, "{$label} is not a valid link and was left empty");
            return null;
        }

        return $url;
    }

    private function number(string $value, float $min, float $max, string $label, int $number): ?float
    {
        if ($value === '') {
            return null;
        }
        if (!is_numeric($value) || $value < $min || $value > $max) {
            $this->warn($number, "{$label} is not valid and was left empty");
            return null;
        }

        return (float) $value;
    }

    private function date(string $value, int $number): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            // Excel stores dates as a day count (45000 is in 2023)
            $date = is_numeric($value) && $value > 20000 && $value < 80000
                ? Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))
                : (is_numeric($value) ? null : Carbon::parse($value));
        } catch (\Throwable) {
            $date = null;
        }
        if ($date === null || $date->year < 2000 || $date->isAfter(now()->addDay())) {
            $this->warn($number, 'Latest Review Date is not valid and was left empty');
            return null;
        }

        return $date->toDateTimeString();
    }

    private function warn(int $number, string $message): void
    {
        $this->warningCount++;
        if (count($this->warnings) < self::MAX_WARNINGS) {
            $this->warnings[] = "Row {$number}: {$message}.";
        }
    }
}
