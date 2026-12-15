<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\User;
use App\Services\Purchasing\Reorder;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutoReorderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Supplier $ali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->ali = Supplier::create(['name' => 'Ali Trading']);
        Settings::set(['reorder.auto_points' => true, 'reorder.draft_orders' => true]);
        $this->travel(-40)->days(); // products old enough to have a sales history
    }

    private function product(string $sku, int $quantity, int $reorderAt, ?Supplier $supplier = null): Product
    {
        $this->post(route('products.store'), ['name' => $sku, 'sku' => $sku, 'quantity' => $quantity, 'low_stock_threshold' => $reorderAt,
            'price' => 5, 'cost_price' => 2, 'supplier_id' => $supplier?->id])->assertSessionHasNoErrors();

        return Product::firstWhere('sku', $sku);
    }

    /** One sale a day over the last 28 days. */
    private function sellDaily(Product $product, int $days = 28): void
    {
        $this->travelBack();
        for ($day = $days; $day >= 1; $day--) {
            $this->travelTo(now()->subDays($day));
            $product->stockAt($this->main)->record('sold', 1, $this->admin);
            $this->travelBack();
        }
    }

    public function test_reorder_points_follow_sales_except_manual_new_and_unsold(): void
    {
        $pen = $this->product('PEN', 100, 5, $this->ali);
        $manual = $this->product('MANUAL', 100, 5, $this->ali);
        $unsold = $this->product('UNSOLD', 100, 5);
        $this->travelBack();
        $new = $this->product('NEW', 100, 5);
        $manual->stockAt($this->main)->update(['reorder_auto' => false]);
        foreach ([$pen, $manual, $new] as $product) {
            $this->sellDaily($product);
        }

        $this->artisan('inventory:reorder')->expectsOutputToContain('Reorder points changed: 1')->assertSuccessful();

        // 1 a day × (7 days, no delivery history yet + 3 safety days)
        $this->assertSame(10, $pen->stockAt($this->main)->low_stock_threshold);
        $this->assertSame(5, $manual->stockAt($this->main)->low_stock_threshold);
        $this->assertSame(5, $unsold->stockAt($this->main)->low_stock_threshold);
        $this->assertSame(5, $new->stockAt($this->main)->low_stock_threshold);
        $this->get(route('products.show', $pen))->assertSee('From sales: 1 a day, 7 days to arrive');
    }

    public function test_delivery_time_comes_from_real_orders(): void
    {
        $pen = $this->product('PEN', 0, 5, $this->ali);
        $this->travelBack();
        $order = PurchaseOrder::create(['supplier_id' => $this->ali->id, 'branch_id' => $this->main->id, 'status' => 'ordered', 'ordered_at' => now()->subDays(4)]);
        $line = $order->lines()->create(['product_id' => $pen->id, 'quantity' => 3, 'unit_cost' => 2]);
        $this->post(route('purchase-orders.receive', $order), ['receive' => [$line->id => 3]]);

        $this->assertNotNull($order->fresh()->received_at);
        $this->assertEqualsWithDelta(4, app(Reorder::class)->leadDays($this->ali->id), 0.1);
        $this->assertEquals(7, app(Reorder::class)->leadDays(null), 'the setting, with no history');
    }

    public function test_drafts_one_per_supplier_skipping_what_is_on_order(): void
    {
        $bee = Supplier::create(['name' => 'Bee Supply']);
        $pen = $this->product('PEN', 30, 5, $this->ali); // 28 sold below: 2 left
        $ink = $this->product('INK', 0, 5, $this->ali);
        $cup = $this->product('CUP', 1, 5, $bee);
        $fine = $this->product('FINE', 50, 5, $this->ali);
        $stray = $this->product('STRAY', 0, 5);
        $this->sellDaily($pen);

        [$drafts, $noSupplier] = app(Reorder::class)->draftOrders();

        $this->assertCount(2, $drafts);
        $this->assertSame(1, $noSupplier);
        $ali = $drafts->firstWhere('supplier_id', $this->ali->id);
        $this->assertSame('draft', $ali->status);
        $this->assertEqualsCanonicalizing([$pen->id, $ink->id], $ali->lines->pluck('product_id')->all());
        // Pen sells 1 a day: (7 + 3 safety + 14 cover) - 2 in stock = 22. Ink has no sales: 5 × 2 - 0 = 10.
        $this->assertSame(22, $ali->lines->firstWhere('product_id', $pen->id)->quantity);
        $this->assertSame(10, $ali->lines->firstWhere('product_id', $ink->id)->quantity);
        $this->assertEquals(2, $ali->lines->first()->unit_cost);
        $this->assertSame('2 draft orders ready', $this->admin->notifications()->latest()->first()->data['title']);

        // Run again: all of it is on order now, nothing new.
        [$again] = app(Reorder::class)->draftOrders();
        $this->assertCount(0, $again);
        $this->assertSame(2, PurchaseOrder::count());
    }

    public function test_the_order_form_takes_off_what_is_already_coming(): void
    {
        $pen = $this->product('PEN', 1, 5, $this->ali);
        $ink = $this->product('INK', 1, 5, $this->ali);
        $this->travelBack();
        $open = PurchaseOrder::create(['supplier_id' => $this->ali->id, 'branch_id' => $this->main->id, 'status' => 'ordered', 'ordered_at' => now()]);
        $open->lines()->create(['product_id' => $ink->id, 'quantity' => 2, 'unit_cost' => 2]); // 1 + 2 = 3, still due
        $open2 = PurchaseOrder::create(['supplier_id' => $this->ali->id, 'branch_id' => $this->main->id, 'status' => 'ordered', 'ordered_at' => now()]);
        $open2->lines()->create(['product_id' => $pen->id, 'quantity' => 10, 'unit_cost' => 2]); // covered

        $this->get(route('purchase-orders.create', ['reorder' => 1]))
            ->assertViewHas('lines', fn ($lines) => $lines->all() === [['product_id' => $ink->id, 'quantity' => 7, 'unit_cost' => $ink->cost_price]]);
    }

    public function test_settings_switch_it_off_and_managers_can_draft_now(): void
    {
        $this->product('PEN', 0, 5, $this->ali);
        $this->travelBack();
        Settings::set(['reorder.auto_points' => false, 'reorder.draft_orders' => false]);
        $this->artisan('inventory:reorder')->doesntExpectOutputToContain('Draft orders made')->assertSuccessful();
        $this->assertSame(0, PurchaseOrder::count());

        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->post(route('purchase-orders.drafts'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('purchase-orders.drafts'))
            ->assertSessionHas('status', '1 draft order made. Check the amounts, then mark each as ordered.');
        $this->post(route('purchase-orders.drafts'))->assertSessionHas('status', 'Nothing to draft: everything is above its reorder point or already on order.');
    }

    public function test_a_product_can_keep_a_manual_reorder_point(): void
    {
        $pen = $this->product('PEN', 10, 5, $this->ali);
        $this->travelBack();
        $this->get(route('products.edit', $pen))->assertSee('Work out the reorder point from sales');
        $this->put(route('products.update', $pen), ['name' => 'PEN', 'sku' => 'PEN', 'low_stock_threshold' => 8, 'price' => 5, 'reorder_auto' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($pen->stockAt($this->main)->reorder_auto);
    }
}
