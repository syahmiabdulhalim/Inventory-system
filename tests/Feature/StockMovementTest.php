<?php

namespace Tests\Feature;

use App\Models\Products\Product;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->user = User::factory()->create(['name' => 'Aina'])->assignRole('admin');
        $this->actingAs($this->user);
    }

    private function product(int $quantity = 10): Product
    {
        $this->post(route('products.store'), [
            'name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => $quantity, 'low_stock_threshold' => 5, 'price' => 2,
        ])->assertRedirect(route('products.index'));

        return Product::sole();
    }

    private function record(Product $product, string $reason, mixed $amount, ?string $note = null)
    {
        return $this->post(route('products.movements.store', $product), compact('reason', 'amount', 'note'));
    }

    public function test_each_reason_changes_stock_and_is_kept_in_the_history(): void
    {
        $product = $this->product(10);
        foreach ([['received', 20], ['sold', 3], ['damaged', 2], ['count', 24], ['count', 0]] as [$reason, $amount]) {
            $this->travel(11)->seconds();
            $this->record($product, $reason, $amount, 'Checked')->assertRedirect(route('products.show', $product));
        }

        $this->assertSame(0, $this->quantity($product));
        $this->assertSame(
            [['opening', 10, 10], ['received', 20, 30], ['sold', -3, 27], ['damaged', -2, 25], ['count', -1, 24], ['count', -24, 0]],
            $product->movements()->orderBy('id')->get()->map(fn ($m) => [$m->reason, $m->change, $m->quantity_after])->all(),
        );
        $this->get(route('products.show', $product))
            ->assertSeeInOrder(['Stock count', 'Damaged or lost', 'Sold', 'Received', 'Opening stock']);
    }

    public function test_bad_changes_are_refused_and_nothing_is_saved(): void
    {
        $product = $this->product(3);

        $this->record($product, 'sold', 5)->assertSessionHasErrors(['amount' => 'Only 3 in stock. If that is wrong, record a stock count first.']);
        $this->record($product, 'sold', 0)->assertSessionHasErrors('amount');
        $this->record($product, 'sold', -5)->assertSessionHasErrors('amount');
        $this->record($product, 'opening', 5)->assertSessionHasErrors('reason');

        $this->assertSame(3, $this->quantity($product));
        $this->assertSame(1, $product->movements()->count());
    }

    public function test_history_survives_a_deleted_account(): void
    {
        $product = $this->product();
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $this->actingAs(User::factory()->create()->assignRole('staff'))->get(route('products.show', $product))
            ->assertOk()->assertSee('Deleted user')->assertDontSee('Aina');
    }

    public function test_existing_stock_moves_to_the_main_branch_when_migrating(): void
    {
        $product = $this->product(7);
        $this->record($product, 'sold', 2);
        $migration = require database_path('migrations/2026_12_15_000002_add_branches.php');

        $migration->down();
        $this->assertSame([5, 5], array_values((array) DB::table('products')->select('quantity', 'low_stock_threshold')->first()));

        $migration->up();
        $stock = Stock::sole();
        $this->assertSame(['Main branch', 5, 5], [$stock->branch->name, $stock->quantity, $stock->low_stock_threshold]);
        $this->assertSame([$stock->branch_id], StockMovement::distinct()->pluck('branch_id')->all());
        $this->assertSame($stock->branch_id, $this->user->fresh()->branch_id);
        $this->get(route('products.show', $product))->assertSeeInOrder(['Sold', 'Opening stock']);
    }

    public function test_older_sales_get_todays_price_when_migrating(): void
    {
        $product = $this->product(10);
        $this->record($product, 'sold', 2);
        $this->record($product, 'received', 5);
        $migration = require database_path('migrations/2026_12_15_000004_add_unit_price_to_stock_movements.php');
        $migration->down();
        $migration->up();

        $this->assertSame(['opening' => null, 'sold' => '2.00', 'received' => null],
            $product->movements()->orderBy('id')->pluck('unit_price', 'reason')->all());
    }

    public function test_history_shows_malaysian_date_and_time(): void
    {
        $this->travelTo('2026-12-14 17:30:00'); // UTC
        $product = $this->product();

        $this->get(route('products.show', $product))->assertSee('15 Dec 2026, 1:30 am');
    }

    public function test_dashboard_shows_what_to_reorder_and_recent_changes(): void
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('Nothing to reorder.')->assertSee('No stock changes yet.');

        $product = $this->product(10);
        $this->get(route('dashboard'))->assertSee('Nothing to reorder.')->assertSee('Opening stock');

        $this->record($product, 'sold', 5);
        $this->get(route('dashboard'))->assertDontSee('Nothing to reorder.')->assertSeeInOrder(['To reorder', 'Pen', '5', '5', 'Recent stock changes'])->assertSeeInOrder(['Sold', 'Aina', 'Opening stock']);

        $this->delete(route('products.destroy', $product));
        $this->get(route('dashboard'))->assertSee('Nothing to reorder.')->assertSee('Pen')->assertSee('(deleted)')
            ->assertDontSee(route('products.show', $product));
    }

    public function test_changes_today_start_at_midnight_in_malaysia(): void
    {
        $this->travelTo('2026-12-14 15:30:00'); // 11:30 pm in Malaysia
        $product = $this->product();
        $this->travelTo('2026-12-14 16:30:00'); // 12:30 am the next day
        $this->record($product, 'sold', 1);

        $this->get(route('dashboard'))->assertViewHas('changesToday', 1);
    }

    public function test_sample_shop_adds_up_and_is_only_added_once(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(12, Product::count());
        foreach (Stock::with('product')->get() as $stock) {
            $sum = (int) $stock->product->movements()->where('branch_id', $stock->branch_id)->sum('change');
            $this->assertSame($stock->quantity, $sum, $stock->product->name);
        }
    }
}
