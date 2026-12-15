<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use App\Services\Purchasing\MorningReport;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeadStockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Branch $north;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->north = Branch::create(['name' => 'North']);
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
    }

    /** A product made $age days ago at Main, with its sales $soldDaysAgo days ago. */
    private function product(string $sku, int $quantity, ?float $cost, int $age, ?int $soldDaysAgo = null): Product
    {
        $this->travel(-$age)->days();
        $this->post(route('products.store'), ['name' => $sku, 'sku' => $sku, 'quantity' => $quantity + ($soldDaysAgo !== null ? 1 : 0), 'low_stock_threshold' => 0, 'price' => 5, 'cost_price' => $cost]);
        $this->travelBack();
        $product = Product::firstWhere('sku', $sku);
        if ($soldDaysAgo !== null) {
            $this->travel(-$soldDaysAgo)->days();
            $product->stockAt($this->main)->record('sold', 1, $this->admin);
            $this->travelBack();
        }

        return $product;
    }

    public function test_stock_with_no_sale_is_listed_with_where_else_it_sells(): void
    {
        $this->product('OLD', 4, 2, 200, 120);   // last sold 4 months ago
        $this->product('NEVER', 50, 1, 200);     // never sold, more money
        $this->product('NOCOST', 9, null, 200);
        $this->product('RECENT', 5, 1, 200, 10); // sells
        $this->product('NEW', 5, 1, 5);          // came in last week
        $this->product('GONE', 0, 1, 200);       // nothing on the shelf
        // OLD sells at North.
        $north = Product::firstWhere('sku', 'OLD')->stockAt($this->north);
        $north->record('received', 10, $this->admin);
        $north->record('sold', 6, $this->admin);

        $page = $this->get(route('reports.dead-stock', ['days' => 90]))->assertOk()
            ->assertSee('3 products with no sale in 90 days')->assertSee('63 units on the shelf')
            ->assertSeeInOrder(['NEVER', 'OLD', 'NOCOST'])->assertSee('Never')->assertSee('No cost')
            ->assertDontSee('RECENT')->assertDontSee('>NEW<', false)->assertDontSee('GONE');
        $page->assertSee('North, '.round(6 / 30, 1).' a day'); // history_days default 30

        $this->get(route('reports.dead-stock', ['days' => 7]))->assertSessionHasErrors('days');
        $this->get(route('reports.dead-stock', ['days' => 365]))->assertSee('0 products');

        // Staff: own branch, no cost, no other branch's sales.
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $staff->givePermissionTo('reports.view');
        $this->actingAs($staff)->get(route('reports.dead-stock', ['branch' => $this->north->id]))->assertOk()
            ->assertSee('Main branch')->assertDontSee('At cost')->assertDontSee('Sells at');
    }

    public function test_monday_summary_counts_stock_that_does_not_sell(): void
    {
        $this->product('NEVER', 50, 1, 200);
        $monday = CarbonImmutable::now(config('app.shop_timezone'))->next('Monday')->setTime(7, 0);
        $this->travelTo($monday);
        $this->assertSame(['products' => 1, 'units' => 50, 'days' => 90], app(MorningReport::class)->summary()['dead']);
        $this->travelTo($monday->addDay());
        $this->assertNull(app(MorningReport::class)->summary()['dead']);
    }
}
