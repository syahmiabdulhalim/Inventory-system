<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_labels_print_the_barcode_or_the_sku(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $data = ['quantity' => 10, 'low_stock_threshold' => 2, 'price' => '4.50'];
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'barcode' => '4006381333931'] + $data);
        $this->post(route('products.store'), ['name' => 'Book <b>', 'sku' => 'BOOK-1'] + $data);
        $pen = Product::firstWhere('sku', 'PEN-1');
        $book = Product::firstWhere('sku', 'BOOK-1');

        $this->get(route('products.show', $pen))->assertSee('Print barcode labels');
        $page = $this->get(route('products.labels', [$pen, 'copies' => 25, 'size' => 'sheet']))->assertOk();
        $this->assertSame(25, substr_count($page->content(), 'class="label"'));
        $this->assertSame(2, substr_count($page->content(), 'class="sheet"')); // 24 a sheet
        $page->assertSee('Barcode 4006381333931')->assertSee('RM4.50')->assertSee('<svg', false);

        $roll = $this->get(route('products.labels', [$book, 'copies' => 2, 'size' => 'roll']))->assertOk();
        $roll->assertSee('Barcode BOOK-1')->assertSee('size: 50mm 30mm', false)->assertSee('Book &lt;b&gt;', false);

        $this->get(route('products.labels', [$pen, 'copies' => 501, 'size' => 'sheet']))->assertSessionHasErrors('copies');
        $this->get(route('products.labels', [$pen, 'copies' => 1, 'size' => 'huge']))->assertSessionHasErrors('size');

        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('products.labels', [$pen, 'copies' => 1, 'size' => 'roll']))->assertOk();
    }
}
