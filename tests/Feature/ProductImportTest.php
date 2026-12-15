<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\Supplier;
use App\Models\Stock\StockMovement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        Supplier::create(['name' => 'Ali Trading']);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 5, 'low_stock_threshold' => 2, 'price' => 3]);
    }

    private function csv(string $text, string $name = 'products.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $text);
    }

    public function test_a_checked_file_adds_and_changes_products_only_when_saved(): void
    {
        // Excel's BOM, ; separators, money as typed, a known SKU in other case, the supplier by name.
        $file = "\xEF\xBB\xBFName;SKU;Price;Cost;Qty;Reorder point;Supplier\n"
            ."Ink;INK-1;RM 1,200.50;800;12;3;ali trading\n"
            .";pen-1;3.50;;9;;\n"
            ."\n"
            ."Glue;GLUE;2;;;;\n";
        $page = $this->post(route('products.import.check'), ['file' => $this->csv($file)])->assertOk()
            ->assertSee('2 to add, 1 to change, 0 the same')->assertSee('Changes</span> price, quantity', false);
        $this->assertSame(1, Product::count()); // nothing saved yet

        $this->post(route('products.import.store'), ['token' => $page->viewData('token')])->assertRedirect(route('products.index'))
            ->assertSessionHas('status', 'Import done: 2 added, 1 changed.');
        $ink = Product::firstWhere('sku', 'INK-1');
        $this->assertEquals([1200.5, 800, 'Ali Trading'], [$ink->price, $ink->cost_price, $ink->supplier->name]);
        $this->assertSame(12, $ink->stockAt($this->main)->quantity);
        $pen = Product::firstWhere('sku', 'PEN-1');
        $this->assertEquals(['Pen', 3.5, 9], [$pen->name, $pen->price, $pen->stockAt($this->main)->quantity]);
        $this->assertSame('count', StockMovement::where('product_id', $pen->id)->latest('id')->first()->reason);

        // A token works once.
        $this->post(route('products.import.store'), ['token' => $page->viewData('token')])->assertSessionHasErrors('file');
    }

    public function test_mistakes_are_listed_by_row_and_nothing_is_saved(): void
    {
        $file = "Name,SKU,Price,Supplier,Barcode\n"
            ."Ink,INK-1,abc,,\n"
            ."Glue,GLUE,2,Nobody,\n"
            ."Tape,TAPE,2,,\n"
            ."Tape again,tape,2,,\n"
            .",NEW,,,\n"
            ."Clip,CLIP,2,,4006381333932\n"; // a barcode with a wrong last digit (…31 is right)
        $page = $this->post(route('products.import.check'), ['file' => $this->csv($file)])->assertOk()
            ->assertSee('5 rows to fix first')
            ->assertSee('Row 2 (INK-1): The price field must be a number.')
            ->assertSee('Row 3: no supplier called &quot;Nobody&quot;', false)
            ->assertSee('Row 5: SKU tape is also on row 4.')
            ->assertSee('Row 6 (NEW): The name field is required.')
            ->assertSee('Row 7 (CLIP)')
            ->assertDontSee('Save all');
        $this->assertNull($page->viewData('token') ? cache()->get('product-import:'.$this->admin->id.':'.$page->viewData('token')) : null);
        $this->assertSame(1, Product::count());

        $this->post(route('products.import.check'), ['file' => $this->csv("Name,Price\nInk,2\n")])->assertSee('one called SKU');
        $this->post(route('products.import.check'), ['file' => UploadedFile::fake()->image('x.png')])->assertSessionHasErrors('file');
    }

    public function test_only_people_who_change_products_can_import(): void
    {
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('products.import'))->assertForbidden();
        $this->actingAs($staff)->post(route('products.import.check'), ['file' => $this->csv("SKU\nX\n")])->assertForbidden();
        $this->actingAs($this->admin)->get(route('products.import'))->assertOk()->assertSee('Download the template');
        $this->get(route('products.import.template'))->assertOk()->assertDownload('products-template.csv');
    }
}
