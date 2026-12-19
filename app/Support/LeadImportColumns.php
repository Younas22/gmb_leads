<?php

namespace App\Support;

/**
 * The columns of a leads import sheet. The sample file, the column checklist and the
 * importer all read this list. Labels match the leads Excel export, so an exported file
 * can be imported again.
 */
class LeadImportColumns
{
    /** key => [label, example, help, other accepted headers] */
    public const COLUMNS = [
        'name'               => ['Company Name', 'Bright Smile Dental', 'Required. Rows without a name are skipped.', ['Name', 'Business Name', 'Business']],
        'category'           => ['Category', 'Dentist', 'Type of business.', []],
        'phone'              => ['Phone Number', '+1 212 555 0147', 'Keep the country code.', ['Phone']],
        'email'              => ['Email', 'hello@brightsmile.example', 'One email address.', ['Email Address']],
        'website'            => ['Website', 'https://brightsmile.example', 'Website link.', ['Website URL']],
        'address'            => ['Address', '120 Park Ave, New York, NY 10017', 'Full address.', ['Full Address']],
        'city'               => ['City', 'New York City', 'Needs State and Country as well.', []],
        'state'              => ['State', 'New York', 'Full name or code. Needs Country as well.', ['Province']],
        'country'            => ['Country', 'United States', 'Full name or code, such as US.', []],
        'postal_code'        => ['Postal Code', '10017', '', ['Zip', 'Zip Code', 'Postcode']],
        'rating'             => ['Rating', '4.7', 'A number from 0 to 5.', []],
        'total_reviews'      => ['Total Reviews', '182', 'A whole number.', ['Reviews', 'Reviews Count']],
        'last_review_date'   => ['Latest Review Date', '2026-11-20', 'Format: YYYY-MM-DD. Used for Hot / Good / Inactive.', ['Last Review Date']],
        'opening_hours'      => ['Opening Hours', 'Monday: 9 AM - 5 PM; Tuesday: 9 AM - 5 PM', 'Separate days with ;', []],
        'google_profile_url' => ['GMB Profile URL', 'https://maps.google.com/?cid=1234567890', 'Google Maps link. Also used to find duplicates.', ['Google Profile URL', 'Google Maps URL']],
        'latitude'           => ['Latitude', '40.7517', '', []],
        'longitude'          => ['Longitude', '-73.9775', '', []],
        'facebook'           => ['Facebook', 'https://facebook.com/brightsmile', 'Full link.', []],
        'instagram'          => ['Instagram', 'https://instagram.com/brightsmile', 'Full link.', []],
        'twitter'            => ['Twitter', 'https://x.com/brightsmile', 'Full link.', ['X', 'Twitter / X']],
        'linkedin'           => ['LinkedIn', 'https://linkedin.com/company/brightsmile', 'Full link.', []],
        'youtube'            => ['YouTube', 'https://youtube.com/@brightsmile', 'Full link.', []],
        'pinterest'          => ['Pinterest', 'https://pinterest.com/brightsmile', 'Full link.', []],
        'contact_status'     => ['Contact Status', 'Not contacted', 'Not contacted, Contacted, Responded, Converted or Closed.', ['Status']],
        'notes'              => ['Notes', 'Asked for a call next week', 'Your own notes.', []],
        'search_query'       => ['Search Query', 'dentist in New York', 'The search that found this lead.', []],
    ];

    public const REQUIRED = ['name'];

    public const SOCIAL = ['facebook', 'instagram', 'twitter', 'linkedin', 'youtube', 'pinterest'];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::COLUMNS);
    }

    public static function label(string $key): string
    {
        return self::COLUMNS[$key][0];
    }

    /** Column key for a sheet header, or null when the header is not one of ours. */
    public static function keyFor(string $header): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::COLUMNS as $key => [$label, , , $aliases]) {
                foreach ([$label, $key, ...$aliases] as $name) {
                    $map[self::normalize($name)] = $key;
                }
            }
        }

        return $map[self::normalize($header)] ?? null;
    }

    private static function normalize(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($header));
    }
}
