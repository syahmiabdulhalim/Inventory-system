<?php

namespace Tests\Feature;

use App\Http\Controllers\Products\ProductController;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostAndScanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $data = ['name' => 'Pen', 'sku' => 'PEN-1', 'barcode' => '4006381333931', 'quantity' => 10, 'low_stock_threshold' => 2, 'price' => 2, 'cost_price' => '1.20'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin)->post(route('products.store'), $this->data)->assertSessionHasNoErrors();
    }

    public function test_retail_barcodes_must_have_the_right_check_digit(): void
    {
        foreach (['4006381333931', '036000291452', '96385074', 'INT-0001', '12345'] as $good) {
            $this->assertTrue(ProductController::validCheckDigit($good), $good);
        }
        $this->assertFalse(ProductController::validCheckDigit('4006381333932'));

        $add = fn (array $change) => $this->post(route('products.store'), $change + ['sku' => 'PEN-2'] + $this->data);
        $add(['barcode' => '4006381333932'])->assertSessionHasErrors(['barcode' => 'This barcode\'s last digit does not match the others. Check for a typo, or scan it instead.']);
        $add(['barcode' => '4006381333931'])->assertSessionHasErrors(['barcode' => 'This barcode is already used by Pen.']);
        $add(['barcode' => '9638 5074'])->assertSessionHasErrors('barcode');
        $add(['barcode' => '', 'cost_price' => '1.234'])->assertSessionHasErrors(['cost_price' => 'Use at most 2 decimal places, like 8.40.']);
        $add(['barcode' => ''])->assertSessionHasNoErrors();
    }

    public function test_scanning_a_barcode_or_sku_opens_the_product_ready_for_an_amount(): void
    {
        $pen = Product::firstWhere('sku', 'PEN-1');

        $this->get(route('products.index', ['search' => '4006381333931']))->assertRedirect(route('products.show', $pen));
        $this->get(route('products.index', ['search' => 'pen-1']))->assertRedirect(route('products.show', $pen));
        $this->followingRedirects()->get(route('products.index', ['search' => 'PEN-1']))->assertSee('autofocus', false);

        $this->get(route('products.index', ['search' => 'PEN']))->assertOk(); // part of a code is still a search
        $this->get(route('products.index', ['search' => '96385074']))
            ->assertSee(route('products.create', ['barcode' => '96385074']), false);
    }

    public function test_profit_uses_the_cost_when_sold_and_only_admins_and_managers_see_it(): void
    {
        $pen = Product::firstWhere('sku', 'PEN-1');
        $this->post(route('products.movements.store', $pen), ['reason' => 'sold', 'amount' => 3]);
        // A later cost change must not rewrite past profit.
        $this->put(route('products.update', $pen), ['cost_price' => '1.90'] + $this->data)->assertSessionHasNoErrors();
        $this->post(route('products.store'), ['name' => 'Book', 'sku' => 'BOOK-1', 'barcode' => '', 'cost_price' => ''] + $this->data);
        $this->post(route('products.movements.store', Product::firstWhere('sku', 'BOOK-1')), ['reason' => 'sold', 'amount' => 1]);

        // Profit 3 × (2.00 − 1.20) = 2.40. Stock value 7 × 1.90 = 13.30; Book has no cost.
        $this->get(route('reports.index'))->assertSeeInOrder(['Profit', 'RM2.40', '1 sold without a cost price are left out', 'Stock value now', 'RM13.30']);
        $csv = $this->get(route('reports.export'))->streamedContent();
        $this->assertStringContainsString('"Sales value (RM)","Profit (RM)"', $csv);
        $this->assertStringContainsString('Pen,PEN-1,3,6.00,2.40', $csv);

        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('reports.index'))->assertDontSee('Profit')->assertDontSee('Stock value');
        $this->actingAs($staff)->get(route('products.show', $pen))->assertDontSee('cost RM');
        $this->assertStringNotContainsString('Profit', $this->actingAs($staff)->get(route('reports.export'))->streamedContent());
    }
}
