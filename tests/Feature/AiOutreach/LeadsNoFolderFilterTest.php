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

    public function test_many_folders_show_three_chips_and_a_more_button_but_all_in_the_dropdown(): void
    {
        $user = $this->seller();
        $folders = collect(range(1, 6))->map(fn ($i) => LeadFolder::create(['user_id' => $user->id, 'name' => "Folder {$i}", 'color' => 'blue']));
        // Folder 6 has the most leads, so it gets a chip
        $folders[5]->leads()->attach([$this->leadFor($user)->id, $this->leadFor($user)->id]);

        $html = $this->actingAs($user)->get(route('user.leads'))->assertOk()->getContent();
        $bar = substr($html, strpos($html, 'data-testid="folders-bar"'));
        $bar = substr($bar, 0, strpos($bar, 'Manage Folders'));

        $this->assertSame(1 + 3 + 1, substr_count($bar, 'class="cnm-fchip')); // No folder + 3 folders + "more"
        $this->assertStringContainsString('<span>+<span id="folderMoreN">3</span> more</span>', $bar);
        $this->assertMatchesRegularExpression('/data-testid="folder-menu-total">\s*<span>6 folders<\/span>/', $bar);
        $this->assertStringContainsString('Folder 6', $bar);
        $menu = substr($bar, strpos($bar, 'data-testid="folder-dropdown"'));
        $menu = substr($menu, 0, strpos($menu, 'folderJumpEmpty'));
        foreach ($folders as $f) {
            $this->assertStringContainsString('folder_id=' . $f->id . '"', $menu); // every folder is in the dropdown
        }

        // An open folder outside the top 3 still gets a chip
        $html = $this->actingAs($user)->get(route('user.leads', ['folder_id' => $folders[0]->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/aria-current="true"\s+class="cnm-fchip is-active" title="Folder 1"/', $html);
    }
}
