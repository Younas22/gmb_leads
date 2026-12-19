<?php

namespace Tests\Feature;

use App\Exports\LeadsExport;
use App\Models\City;
use App\Models\Country;
use App\Models\SavedLead;
use App\Models\State;
use App\Services\Leads\LeadImportSample;
use App\Support\LeadImportColumns;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Security\SecurityTestCase;

/** My Leads → Import: sample file, column check, import rules. */
class LeadImportTest extends SecurityTestCase
{
    /** @var list<string> */
    private array $temp = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->temp);
        parent::tearDown();
    }

    private function tempFile(): string
    {
        return $this->temp[] = tempnam(sys_get_temp_dir(), 'li');
    }

    private function xlsx(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        (new Xlsx($book))->save($path = $this->tempFile());

        return new UploadedFile($path, 'leads.xlsx', null, null, true);
    }

    private function csv(string $content): UploadedFile
    {
        file_put_contents($path = $this->tempFile(), $content);

        return new UploadedFile($path, 'leads.csv', null, null, true);
    }

    private function import($user, UploadedFile $file, array $columns)
    {
        return $this->actingAs($user)->post(route('user.leads.import'), ['file' => $file, 'columns' => $columns], ['Accept' => 'application/json']);
    }

    public function test_page_offers_import_and_sample_even_without_leads(): void
    {
        $this->actingAs($this->makeSubscribedUser())->get(route('user.leads'))->assertOk()
            ->assertSee('data-testid="import-leads"', false)
            ->assertSee(route('user.leads.import.sample'), false);
    }

    public function test_filled_sample_imports_every_column(): void
    {
        $user = $this->makeSubscribedUser();
        $country = Country::withoutTimestamps(fn () => Country::forceCreate(['name' => 'United States', 'iso2' => 'US', 'iso3' => 'USA', 'phone_code' => '1']));
        $state = State::withoutTimestamps(fn () => State::forceCreate(['country_id' => $country->id, 'name' => 'New York', 'state_code' => 'NY']));
        $city = City::withoutTimestamps(fn () => City::forceCreate(['country_id' => $country->id, 'state_id' => $state->id, 'name' => 'New York City']));

        $content = $this->actingAs($user)->get(route('user.leads.import.sample'))->assertOk()
            ->assertDownload(LeadImportSample::FILENAME)->streamedContent();
        file_put_contents($path = $this->tempFile(), $content);

        // The user copies the example row into the "Leads" sheet
        $book = IOFactory::createReader('Xlsx')->load($path);
        $this->assertSame(['Leads', 'Example', 'Guide'], $book->getSheetNames());
        $this->assertSame(1, $book->getSheet(0)->getHighestDataRow());
        $book->getSheet(0)->fromArray([array_column(LeadImportColumns::COLUMNS, 1)], null, 'A2');
        (new Xlsx($book))->save($path);
        $file = fn () => new UploadedFile($path, 'leads.xlsx', null, null, true);

        $preview = $this->post(route('user.leads.import.preview'), ['file' => $file()])->assertOk()->assertJson(['rows' => 1, 'unknown' => []]);
        $this->assertNotContains(false, array_column($preview->json('columns'), 'found'));

        $this->import($user, $file(), LeadImportColumns::keys())->assertOk()
            ->assertJson(['saved' => 1, 'warning_count' => 0]);

        $lead = SavedLead::sole();
        $this->assertSame($user->id, $lead->user_id);
        $this->assertSame('1234567890', $lead->place_id);
        $this->assertSame('hello@brightsmile.example', $lead->email);
        $this->assertEquals([$country->id, $state->id, $city->id], [$lead->country, $lead->state, $lead->city]);
        $this->assertEquals([4.7, 182, '2026-11-20 00:00:00'], [$lead->rating, $lead->total_reviews, $lead->last_review_date]);
        $this->assertCount(6, json_decode($lead->social_links, true));
        $this->assertCount(2, json_decode($lead->opening_hours, true));
        $this->assertSame('Asked for a call next week', $lead->notes);

        // The same file again adds nothing; the details panel and the export accept the lead
        $this->import($user, $file(), LeadImportColumns::keys())->assertJson(['saved' => 0, 'duplicates' => 1]);
        $this->getJson(route('user.leads.show', $lead->id))->assertOk()->assertJsonPath('lead.name', 'Bright Smile Dental');
        $this->assertContains('https://x.com/brightsmile', (new LeadsExport(SavedLead::get()))->map($lead));
    }

    public function test_missing_columns_block_the_import_until_unchecked(): void
    {
        $user = $this->makeSubscribedUser();
        $file = fn () => $this->xlsx([['Company Name', 'Phone Number', 'Colour'], ['Acme', '+1 555 0100', 'red']]);

        $preview = $this->actingAs($user)->post(route('user.leads.import.preview'), ['file' => $file()])->assertOk()
            ->assertJson(['rows' => 1, 'unknown' => ['Colour']]);
        $this->assertSame(['name', 'phone'], collect($preview->json('columns'))->where('found', true)->pluck('key')->all());

        $this->import($user, $file(), ['name', 'phone', 'email'])->assertStatus(422)
            ->assertJsonPath('message', 'These columns are not in your file: Email. Add them to the file or uncheck them.');
        $this->import($user, $file(), ['phone'])->assertStatus(422); // the name is always needed
        $this->assertSame(0, SavedLead::count());

        $this->import($user, $file(), ['name'])->assertOk()->assertJson(['saved' => 1]);
        $this->assertNull(SavedLead::sole()->phone); // in the file, but unchecked
    }

    public function test_bad_values_are_reported_and_never_saved(): void
    {
        $user = $this->makeSubscribedUser();
        $file = $this->xlsx([
            ['Name', 'Phone', 'Email', 'Website', 'Rating', 'Country', 'Latest Review Date'],
            ['Numeric Phone', 923001234567, 'not-an-email', 'javascript:alert(1)', 9, 'Atlantis', 46000],
            ['', '+1 555 0100', '', '', '', '', ''],
            ['=1+1', '', '', '', '', '', ''],
        ]);

        $this->import($user, $file, ['name', 'phone', 'email', 'website', 'rating', 'country', 'last_review_date'])
            ->assertOk()->assertJson(['no_name' => 1, 'warning_count' => 4]);

        $lead = SavedLead::where('name', 'Numeric Phone')->sole();
        $this->assertSame('923001234567', $lead->phone);
        $this->assertSame([null, null, null, null], [$lead->email, $lead->website, $lead->rating, $lead->country]);
        $this->assertStringStartsWith('2025-12-09', $lead->last_review_date);
    }

    public function test_daily_limit_and_duplicates(): void
    {
        $user = $this->makeSubscribedUser([], ['daily_leads_limit' => '2']);
        $csv = "Company Name,Phone Number\nA,+923001234567\nA,+92 300 1234567\nB,0300\nC,0301\n";

        $this->import($user, $this->csv($csv), ['name', 'phone'])->assertOk()
            ->assertJson(['saved' => 2, 'duplicates' => 1, 'over_limit' => 1]);
        $this->assertSame(['+923001234567', '0300'], SavedLead::orderBy('id')->pluck('phone')->all());

        $this->import($user, $this->csv($csv), ['name', 'phone'])->assertStatus(422);

        // Another account is not affected by these leads
        $this->import($this->makeSubscribedUser(), $this->csv($csv), ['name', 'phone'])->assertJson(['saved' => 3]);
    }

    public function test_duplicates_are_found_by_phone_email_and_name_across_the_team(): void
    {
        $company = $this->makeSubscribedUser(['user_type' => 'company']);
        $member = $this->makeUser(['user_type' => 'team_member', 'company_id' => $company->id]);
        $this->assertTrue($member->isTeamMember());
        $old = fn (array $a) => SavedLead::create(['user_id' => $member->id] + $a);
        $old(['name' => 'Old Phone', 'phone' => '+92 300 1234567']);
        $old(['name' => 'Old Email', 'email' => 'Info@Old.example']);
        $old(['name' => 'Old Address', 'address' => '12 Main St., Lahore']);
        $old(['name' => 'Only Name']);

        $csv = "Company Name,Phone Number,Email,Address\n"
            . "Renamed,0300-1234567,,\n"                // same phone, other format
            . "Other,,info@old.example,\n"              // same email
            . "OLD ADDRESS,,,12 main st Lahore\n"       // same name and address
            . "only name,+1 212 555 0100,,\n"           // the existing lead has only a name
            . "Old Phone,,,\n"                          // the row has only a name
            . "New One,+1 212 555 0147,,\n"
            . "New Two,+1 312 555 0147,,\n"             // other area code: another number
            . "New One Again,(212) 555-0147,,\n";       // repeated inside the file

        $this->import($company, $this->csv($csv), ['name', 'phone', 'email', 'address'])->assertOk()
            ->assertJson(['saved' => 2, 'duplicates' => 6])->assertJsonPath('duplicate_rows.0', 'Row 2: Renamed');
        $this->assertSame(['New One', 'New Two'], SavedLead::where('user_id', $company->id)->orderBy('id')->pluck('name')->all());
    }

    public function test_a_second_import_waits_for_the_first(): void
    {
        $user = $this->makeSubscribedUser();
        $lock = \Illuminate\Support\Facades\Cache::lock('lead-import:' . $user->id, 60);
        $this->assertTrue($lock->get());
        $this->import($user, $this->csv("Name\nA\n"), ['name'])->assertStatus(422);
        $lock->release();
        $this->import($user, $this->csv("Name\nA\n"), ['name'])->assertJson(['saved' => 1]);
    }

    public function test_imported_filter_lists_and_counts_only_imported_leads(): void
    {
        $user = $this->makeSubscribedUser();
        $scraped = SavedLead::create(['user_id' => $user->id, 'name' => 'Scraped', 'found_via_api' => 'extension']);
        $this->actingAs($user)->get(route('user.leads'))->assertOk()->assertDontSee('data-testid="imported-filter"', false);

        $this->import($user, $this->csv("Name\nFrom Sheet\n"), ['name'])->assertJson(['saved' => 1]);
        $imported = SavedLead::where('name', 'From Sheet')->sole();

        $all = $this->get(route('user.leads'))->assertOk()->getContent();
        $this->assertStringContainsString('data-lead-id="' . $scraped->id . '"', $all);
        $this->assertSame(1, substr_count($all, 'data-testid="imported-badge"'));
        $this->assertMatchesRegularExpression('/Imported\s*<span class="n">\(1\)<\/span>/', $all);

        $only = $this->get(route('user.leads', ['source' => 'import']))->assertOk()->getContent();
        $this->assertStringContainsString('data-lead-id="' . $imported->id . '"', $only);
        $this->assertStringNotContainsString('data-lead-id="' . $scraped->id . '"', $only);

        $csv = $this->get(route('user.leads.export', ['source' => 'import']))->assertOk();
        $body = $csv->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $csv->streamedContent() : $csv->getContent();
        $this->assertStringContainsString('From Sheet', $body);
        $this->assertStringNotContainsString('Scraped', $body);
    }

    public function test_csv_separators(): void
    {
        $user = $this->makeSubscribedUser();
        $this->import($user, $this->csv("Company Name;Address\nSemi Colon;1 Main St, Lahore\n"), ['name', 'address'])->assertJson(['saved' => 1]);
        $this->import($user, $this->csv("Company Name\nOne Column Only\n"), ['name'])->assertJson(['saved' => 1]);
        $this->assertSame(['Semi Colon', 'One Column Only'], SavedLead::orderBy('id')->pluck('name')->all());
        $this->assertSame('1 Main St, Lahore', SavedLead::where('name', 'Semi Colon')->sole()->address);
    }

    public function test_unusable_files_are_refused(): void
    {
        $user = $this->makeSubscribedUser();

        file_put_contents($path = $this->tempFile(), '<?php echo 1;');
        $this->import($user, new UploadedFile($path, 'leads.php', null, null, true), ['name'])->assertStatus(422);
        $this->import($user, new UploadedFile($path, 'leads.xlsx', null, null, true), ['name'])->assertStatus(422);
        $this->import($user, $this->csv("Foo,Bar\n1,2\n"), ['name'])->assertStatus(422);
        $this->import($user, $this->csv("Name\n" . implode("\n", range(1, 1001))), ['name'])->assertStatus(422);
        $this->assertSame(0, SavedLead::count());

        auth()->logout();
        $this->get(route('user.leads.import.sample'))->assertRedirect();
    }
}
