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

    public function test_folder_dropdown_counts_analysed_and_not_analysed_leads(): void
    {
        $user = $this->seller();
        $folder = LeadFolder::create(['user_id' => $user->id, 'name' => 'Dubai travel agencies with a long folder name', 'color' => 'blue']);
        $leads = collect(range(1, 5))->map(fn () => $this->leadFor($user));
        $folder->leads()->attach($leads->take(3)->pluck('id'));
        $done = fn ($lead, $status = 'completed') => \App\Models\AiLeadAnalysis::create(['owner_user_id' => $user->id, 'created_by_user_id' => $user->id, 'saved_lead_id' => $lead->id, 'status' => $status]);
        $done($leads[0]);
        $done($leads[0]); // analysed twice still counts once
        $done($leads[1], 'failed');
        $done($leads[4]);

        foreach ([[], ['folder_id' => $folder->id]] as $params) {
            $html = $this->actingAs($user)->get(route('user.leads', $params))->assertOk()->getContent();
            $menu = substr($html, strpos($html, 'id="folderJumpMenu"'));
            $menu = substr($menu, 0, strpos($menu, 'folderJumpEmpty'));
            preg_match_all('/title="(\d+) AI analysed, (\d+) not analysed yet, (\d+) in total"/', $menu, $m, PREG_SET_ORDER);
            // All folders, No folder, the folder
            $this->assertSame([['2', '3', '5'], ['1', '1', '2'], ['1', '2', '3']], array_map(fn ($r) => array_slice($r, 1), $m));
        }

        // A plan without AI Outreach only shows totals
        $plain = $this->seller(['ai_sales_profile_enabled' => 'false']);
        LeadFolder::create(['user_id' => $plain->id, 'name' => 'Mine', 'color' => 'blue']);
        $this->actingAs($plain)->get(route('user.leads'))->assertOk()->assertDontSee('not analysed yet');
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
