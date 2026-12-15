<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\StockTake;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTakeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Product $pen;

    private Product $ink;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'barcode' => '9556001', 'quantity' => 10, 'low_stock_threshold' => 2, 'price' => 3, 'cost_price' => 2]);
        $this->post(route('products.store'), ['name' => 'Ink', 'sku' => 'INK-1', 'quantity' => 5, 'low_stock_threshold' => 2, 'price' => 3]);
        [$this->pen, $this->ink] = [Product::firstWhere('sku', 'PEN-1'), Product::firstWhere('sku', 'INK-1')];
    }

    private function start(): StockTake
    {
        $this->post(route('stock-takes.store'), ['note' => 'Month end'])->assertSessionHasNoErrors();

        return StockTake::latest('id')->first();
    }

    private function line(StockTake $take, Product $product): int
    {
        return $take->lines()->where('product_id', $product->id)->value('id');
    }

    public function test_count_and_apply_keeps_sales_made_while_counting(): void
    {
        $take = $this->start();
        $this->assertSame(2, $take->lines()->count());
        $this->post(route('stock-takes.store'))->assertSessionHasErrors('note'); // one at a time per branch

        // The shelf has 7 pens when the system says 10.
        $this->post(route('stock-takes.count', $take), ['counts' => [$this->line($take, $this->pen) => 7]])->assertSessionHasNoErrors();
        // Then 2 are sold before the count is applied.
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 2]);
        $this->assertSame(8, $this->quantity($this->pen));

        $this->get(route('stock-takes.show', [$take, 'show' => 'differences']))->assertSee('-3')->assertSee('-RM6.00');
        $this->post(route('stock-takes.apply', $take))->assertSessionHasNoErrors();

        $this->assertSame(5, $this->quantity($this->pen), '10 - 3 missing - 2 sold');
        $this->assertSame(5, $this->quantity($this->ink), 'not counted, left alone');
        $this->assertSame('Stock take '.$take->number(), $this->pen->movements()->latest('id')->value('note'));
        $this->assertSame('applied', $take->fresh()->status);
        $this->post(route('stock-takes.apply', $take))->assertStatus(409);
        $this->post(route('stock-takes.count', $take), ['counts' => [$this->line($take, $this->ink) => 1]])->assertStatus(409);
    }

    public function test_counts_refuse_mistakes(): void
    {
        $take = $this->start();
        $this->post(route('stock-takes.apply', $take))->assertSessionHasErrors('apply'); // nothing counted
        $this->post(route('stock-takes.count', $take), ['counts' => [$this->line($take, $this->pen) => null]])->assertSessionHasErrors('counts');
        $this->post(route('stock-takes.count', $take), ['counts' => [$this->line($take, $this->pen) => 9556001234567]])
            ->assertSessionHasErrors(['counts.'.$this->line($take, $this->pen) => 'That number is too big. Did a barcode go into this box?']);
        $this->post(route('stock-takes.count', $take), ['counts' => [$this->line($take, $this->pen) => -1]])->assertSessionHasErrors();

        // A line from another count is ignored.
        $take->update(['status' => 'cancelled']);
        $other = $this->start();
        $this->post(route('stock-takes.count', $other), ['counts' => [$this->line($take, $this->pen) => 3]])->assertSessionHasNoErrors();
        $this->assertSame(0, $other->lines()->whereNotNull('counted')->count());
    }

    public function test_a_scan_finds_the_product_and_recount_replaces(): void
    {
        $take = $this->start();
        $line = $this->line($take, $this->pen);
        $this->get(route('stock-takes.show', [$take, 'search' => '9556001']))->assertSee('id="count-'.$line.'"', false)->assertSee('autofocus', false)->assertDontSee('Ink');

        $this->post(route('stock-takes.count', $take), ['counts' => [$line => 4]]);
        $this->post(route('stock-takes.count', $take), ['counts' => [$line => 9]]);
        $this->assertSame(9, $take->lines()->find($line)->counted);
        $this->get(route('stock-takes.show', $take))->assertDontSee('Pen')->assertSee('Ink'); // "To count" hides counted
    }

    public function test_staff_count_blind_at_their_branch_only(): void
    {
        $north = Branch::create(['name' => 'North']);
        $ours = $this->start();
        $this->withSession(['branch_id' => $north->id]);
        $theirs = $this->start();
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->flushSession();
        $this->actingAs($staff);

        $this->get(route('stock-takes.index'))->assertSee($ours->number())->assertDontSee($theirs->number())->assertDontSee('Start counting');
        $this->get(route('stock-takes.show', $theirs))->assertNotFound();
        $this->post(route('stock-takes.count', $theirs), ['counts' => [$this->line($theirs, $this->pen) => 1]])->assertNotFound();
        $this->post(route('stock-takes.store'))->assertForbidden();
        $this->post(route('stock-takes.apply', $ours))->assertForbidden();
        $this->post(route('stock-takes.cancel', $ours))->assertForbidden();

        $this->post(route('stock-takes.count', $ours), ['counts' => [$this->line($ours, $this->pen) => 3]])->assertSessionHasNoErrors();
        // Blind: no system number, no differences, even when asked for.
        $this->get(route('stock-takes.show', [$ours, 'show' => 'differences']))->assertOk()->assertDontSee('In system')->assertDontSee('Differences');
        $this->assertSame(10, $this->quantity($this->pen));
    }

    public function test_cancel_changes_no_stock(): void
    {
        $take = $this->start();
        $this->post(route('stock-takes.count', $take), ['counts' => [$this->line($take, $this->pen) => 1]]);
        $this->post(route('stock-takes.cancel', $take))->assertRedirect(route('stock-takes.index'));
        $this->assertSame(10, $this->quantity($this->pen));
        $this->get(route('stock-takes.show', $take))->assertSee('Cancelled')->assertDontSee('Save counts');
        $this->start(); // a new one can start now
    }
}
