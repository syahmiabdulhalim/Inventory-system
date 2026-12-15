<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_header_has_search_branch_bell_and_account_and_nav_follows_the_role(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('dashboard'))
            ->assertSeeInOrder(['Open menu', 'Search products or scan a barcode', 'branch-switch', 'Alerts, 0 unread', 'Account menu'], false)
            ->assertSeeInOrder(['Inventory', 'Dashboard', 'Products', 'Reports', 'Sales channels', 'Marketplaces', 'Walmart', 'Admin', 'Branches', 'Settings'])
            ->assertSee('aria-current="page"', false);

        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('dashboard'))
            ->assertSee('Inventory')->assertDontSee('Sales channels')->assertDontSee(route('branches.index'))->assertDontSee('branch-switch');
    }

    public function test_the_nav_bar_remembers_being_collapsed(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'));

        $this->get(route('dashboard'))->assertSee('data-mini="false"', false)->assertSee('Collapse menu')
            ->assertSee('lg:grid-cols-[15.75rem_minmax(0,1fr)]', false);
        $this->withUnencryptedCookie('nav_mini', '1')->get(route('dashboard'))
            ->assertSee('data-mini="true"', false)->assertSee('Expand menu')
            ->assertSee('lg:grid-cols-[5.25rem_minmax(0,1fr)]', false)
            // Labels stay for screen readers when only icons show.
            ->assertSee('<span class="lg:group-data-[mini=true]/nav:sr-only">Products</span>', false);
    }

    public function test_one_search_per_page_and_phones_see_their_branch(): void
    {
        $this->actingAs(User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff'));

        $this->get(route('dashboard'))->assertSee('Search products or scan a barcode')
            ->assertSee('<span class="sr-only">Branch: </span>Main branch', false);
        // The products page has its own search box, so the header one hides there.
        $this->get(route('products.index'))->assertSee('relative hidden max-w-md flex-1"', false)
            ->assertDontSee('<span class="sr-only">Search products or scan a barcode</span>', false);
    }
}
