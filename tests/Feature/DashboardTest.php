<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
    }

    private function add(string $name, int $quantity, int $threshold = 2): Product
    {
        $this->post(route('products.store'), ['name' => $name, 'sku' => strtoupper($name), 'quantity' => $quantity, 'low_stock_threshold' => $threshold, 'price' => 1]);

        return Product::firstWhere('name', $name);
    }

    public function test_products_are_listed_twenty_a_page(): void
    {
        foreach (range(1, 25) as $i) {
            $this->add(sprintf('Item%02d', $i), 10);
        }

        $this->get(route('products.index'))->assertSee('25 products')->assertSee('Item20')->assertDontSee('Item21')
            ->assertSee('Showing <span class="font-medium text-ink">1</span> to', false)->assertSee('rel="next"', false);
        $this->get(route('products.index', ['page' => 2]))->assertSee('Item25')->assertDontSee('Item01')
            ->assertSee('aria-current="page"', false);
        // Filters stay on when changing page.
        $this->get(route('products.index', ['search' => 'Item', 'page' => 1]))->assertSee('search=Item&amp;page=2', false);
    }

    public function test_dashboard_charts_show_sales_and_stock_health(): void
    {
        $pen = $this->add('Pen', 10);
        $book = $this->add('Book', 5);
        $this->add('Ruler', 0);
        $this->post(route('products.movements.store', $pen), ['reason' => 'sold', 'amount' => 4]);
        $this->post(route('products.movements.store', $book), ['reason' => 'sold', 'amount' => 4]);
        $this->travel(11)->seconds();
        $this->post(route('products.movements.store', $pen), ['reason' => 'sold', 'amount' => 2]);

        $page = $this->get(route('dashboard'))->assertOk();
        $today = now(config('app.shop_timezone'))->format('D j M');
        $page->assertSee("{$today}: 10 sold")->assertSee('Units sold, last 14 days')
            // Pen 4 left (above 2), Book 1 left (to reorder), Ruler 0 (out).
            ->assertSee('In stock 1, To reorder 1, Out of stock 1')
            ->assertSee('In shop: 10 sold, 100%')
            ->assertSeeInOrder(['Best sellers', 'Pen', '6', 'Book', '4']);
    }

    public function test_an_empty_shop_has_no_charts(): void
    {
        Branch::sole();
        $this->get(route('dashboard'))->assertSee('Nothing was sold at Main branch in the last 14 days.')->assertSee('No sales yet.');
    }

    public function test_stock_health_leaves_out_deleted_products_and_skus_are_labelled(): void
    {
        $this->add('Pen', 10);
        $this->add('Ink', 1);
        $this->add('Glue', 1);
        $this->delete(route('products.destroy', Product::firstWhere('name', 'Ink')));

        $this->get(route('dashboard'))->assertSee('aria-label="In stock 1, To reorder 1"', false)->assertSee('SKU GLUE');
        $this->get(route('products.index'))->assertSee('SKU PEN');
    }

    public function test_shortcuts_lead_to_each_module_the_role_can_open(): void
    {
        $this->add('Ink', 1);

        $this->get(route('dashboard'))->assertSeeInOrder(['Find or scan', 'Add product', 'To reorder', '1 at or below reorder point', 'Reports',
            'Marketplaces', 'Walmart', 'Branches and people', 'Settings']);

        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $page = $this->actingAs($staff)->get(route('dashboard'))->assertSee('Find or scan')->assertSee('Reports');
        foreach (['products.create', 'channels.index', 'walmart.index', 'branches.index', 'settings.show'] as $route) {
            $page->assertDontSee(route($route));
        }
    }
}
