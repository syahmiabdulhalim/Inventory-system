<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Services\Purchasing\Reorder;
use App\Services\Stock\Rebalance;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RebalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Branch $north;

    private Supplier $ali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->north = Branch::create(['name' => 'North']);
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->ali = Supplier::create(['name' => 'Ali Trading']);
    }

    /** Reorder point 5 at both branches. */
    private function product(string $sku, int $atMain, int $atNorth): Product
    {
        $product = $this->makeProduct(['name' => $sku, 'sku' => $sku, 'quantity' => $atMain, 'low_stock_threshold' => 5, 'price' => 3, 'supplier_id' => $this->ali->id]);
        $product->stockAt($this->north)->update(['quantity' => $atNorth, 'low_stock_threshold' => 5]);

        return $product;
    }

    private function moves(?Branch $from = null): array
    {
        return app(Rebalance::class)->suggestions($from)
            ->map(fn ($move) => [$move['product']->sku, $move['from']->name, $move['to']->name, $move['amount']])->all();
    }

    public function test_a_branch_that_needs_stock_takes_it_from_one_with_spare_but_never_below_its_own_needs(): void
    {
        $this->product('PEN', 2, 40);  // main wants 2 × 5 − 2 = 8; north has 35 spare
        $this->product('CLIP', 2, 9);  // north keeps 5: only 4 spare
        $this->product('TAPE', 2, 5);  // north is at its own reorder point: nothing spare
        // North sold 28 GLUE in the last 28 days, one a day, so it keeps 5 + 14 days of sales: 1 of its 20 is spare.
        $this->product('GLUE', 2, 48)->stockAt($this->north)->record('sold', 28, $this->admin);
        $ink = $this->product('INK', 2, 40);
        PurchaseOrder::create(['supplier_id' => $this->ali->id, 'branch_id' => $this->main->id, 'status' => 'ordered'])
            ->lines()->create(['product_id' => $ink->id, 'quantity' => 10, 'unit_cost' => 1]);

        $this->assertSame([
            ['CLIP', 'North', $this->main->name, 4],
            ['GLUE', 'North', $this->main->name, 1],
            ['PEN', 'North', $this->main->name, 8],
        ], $this->moves());
        $this->assertSame([], $this->moves($this->main));
    }

    public function test_draft_orders_leave_out_what_another_branch_can_spare(): void
    {
        $this->product('PEN', 2, 40);
        $clip = $this->product('CLIP', 2, 9);

        [$drafts] = app(Reorder::class)->draftOrders($this->main);

        // PEN comes from North; CLIP needs 8, North gives 4, so 4 are bought.
        $this->assertSame([[$clip->id, 4]], $drafts->sole()->lines->map(fn ($line) => [$line->product_id, $line->quantity])->all());
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $this->admin->id]);
        $this->assertStringContainsString('1 product left out: another branch can spare them', $this->admin->notifications()->first()->data['body']);
    }

    public function test_moving_records_both_branches_and_people_kept_to_a_branch_only_give_from_theirs(): void
    {
        $pen = $this->product('PEN', 2, 40);
        $this->get(route('purchase-orders.index'))->assertSee('Move before you buy: 1 product');

        $move = ['product_id' => $pen->id, 'from_branch_id' => $this->north->id, 'to_branch_id' => $this->main->id, 'amount' => 8];
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->post(route('stock.moves.store'), $move)->assertForbidden();
        $this->actingAs($staff)->get(route('purchase-orders.index'))->assertDontSee('Move before you buy');

        $this->actingAs($this->admin)->post(route('stock.moves.store'), $move)->assertSessionHas('status', "Moved 8 PEN from North to {$this->main->name}.");
        $this->assertSame([10, 32], [$this->quantity($pen), $this->quantity($pen, $this->north)]);
        $this->assertSame(['transfer_in', 'transfer_out'], StockMovement::where('note', 'Moved instead of buying')->orderBy('reason')->pluck('reason')->all());
        $this->post(route('stock.moves.store'), $move)->assertSessionHasErrors('amount'); // double click
        $this->post(route('stock.moves.store'), ['amount' => 1, 'to_branch_id' => $this->north->id] + $move)->assertSessionHasErrors('to_branch_id');
        $this->get(route('purchase-orders.index'))->assertDontSee('Move before you buy');
    }
}
