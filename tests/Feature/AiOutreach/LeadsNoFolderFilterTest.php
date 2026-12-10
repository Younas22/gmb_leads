<?php

namespace Tests\Feature\AiOutreach;

use App\Models\LeadFolder;

/**
 * My Leads: a "No folder" filter lists only the leads that are not in any folder yet,
 * so they can be selected and moved into one.
 */
class LeadsNoFolderFilterTest extends OutreachTestCase
{
    public function test_no_folder_filter_shows_only_leads_outside_every_folder(): void
    {
        $user = $this->seller();
        $inFolder = $this->leadFor($user, ['name' => 'Foldered Dental']);
        $loose = $this->leadFor($user, ['name' => 'Loose Dental']);
        $folder = LeadFolder::create(['user_id' => $user->id, 'name' => 'Hot', 'color' => 'blue']);
        $folder->leads()->attach($inFolder->id);

        // Another account's folderless lead does not show or count
        $this->leadFor($this->seller(), ['name' => 'Other Account Dental']);

        $this->actingAs($user)->get(route('user.leads'))->assertOk()
            ->assertSee('data-testid="folder-filter-none"', false)
            ->assertSee('No folder');

        $html = $this->actingAs($user)->get(route('user.leads', ['folder_id' => 'none']))->assertOk()->getContent();
        $this->assertStringContainsString('data-lead-id="' . $loose->id . '"', $html);
        $this->assertStringNotContainsString('data-lead-id="' . $inFolder->id . '"', $html);
        $this->assertStringNotContainsString('Other Account Dental', $html);
        $this->assertMatchesRegularExpression('/No folder\s*<span class="n">\(1\)<\/span>/', $html);

        // A real folder filter still works
        $html = $this->actingAs($user)->get(route('user.leads', ['folder_id' => $folder->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-lead-id="' . $inFolder->id . '"', $html);
        $this->assertStringNotContainsString('data-lead-id="' . $loose->id . '"', $html);
    }
}
