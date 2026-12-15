<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Products\ProductPhoto;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 20, 'low_stock_threshold' => 2, 'price' => 3,
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]])->assertSessionHasNoErrors();
        $this->pen = Product::sole();
    }

    private function update(array $extra)
    {
        return $this->put(route('products.update', $this->pen), $extra + ['name' => 'Pen', 'sku' => 'PEN-1', 'low_stock_threshold' => 2, 'price' => 3]);
    }

    public function test_a_product_keeps_more_photos_and_any_can_become_the_main_one(): void
    {
        [$a, $b] = $this->pen->photos;
        Storage::disk('public')->assertExists([$a->path, $b->path]);
        $this->get(route('products.show', $this->pen))->assertSee('Photo 2 of Pen')->assertSee('Photo 3 of Pen');

        // Not a photo, or more than the limit: refused with a reason.
        $this->update(['photos' => [UploadedFile::fake()->create('x.html', 1, 'text/html')]])->assertSessionHasErrors(['photos.0' => 'Only photos can go here: JPG, PNG or WebP.']);
        $this->update(['photos' => array_fill(0, ProductPhoto::MAX - 1, UploadedFile::fake()->image('c.jpg'))])
            ->assertSessionHasErrors(['photos' => 'A product can have 8 more photos, and this one has 2. Remove some first, or choose fewer.']);

        // No main photo yet: the chosen one moves up.
        $this->post(route('products.photos.main', [$this->pen, $a]))->assertRedirect(route('products.edit', $this->pen));
        $this->assertSame($a->path, $this->pen->fresh()->photo);
        $this->assertSame([$b->id], $this->pen->photos()->pluck('id')->all());
        // With a main photo: the two swap.
        $this->post(route('products.photos.main', [$this->pen, $b]));
        $this->assertSame([$b->path, $a->path], [$this->pen->fresh()->photo, $b->fresh()->path]);

        $this->delete(route('products.photos.destroy', [$this->pen, $b]));
        $this->assertSame(0, $this->pen->photos()->count());
        Storage::disk('public')->assertMissing($a->path);

        // Another product's photo can't be reached through this one; staff can't change photos.
        $this->post(route('products.store'), ['name' => 'Ink', 'sku' => 'INK-1', 'quantity' => 1, 'low_stock_threshold' => 0, 'price' => 3, 'photos' => [UploadedFile::fake()->image('i.jpg')]]);
        $other = ProductPhoto::sole();
        $this->delete(route('products.photos.destroy', [$this->pen, $other]))->assertNotFound();
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->delete(route('products.photos.destroy', [$other->product, $other]))->assertForbidden();
    }

    public function test_damage_can_need_a_photo_that_stays_private_to_the_branch(): void
    {
        Settings::set(['stock.photo_for_damaged' => true]);
        $damaged = ['reason' => 'damaged', 'amount' => 1, 'note' => 'dropped'];
        $this->post(route('products.movements.store', $this->pen), $damaged)->assertSessionHasErrors(['photo' => 'Take a photo of the damage.']);
        $this->assertSame(20, $this->pen->stockAt($this->main)->quantity);

        $this->post(route('products.movements.store', $this->pen), $damaged + ['photo' => UploadedFile::fake()->image('d.jpg')])->assertSessionHasNoErrors();
        $movement = StockMovement::where('reason', 'damaged')->sole();
        Storage::disk('local')->assertExists($movement->photo);
        $this->assertStringStartsWith('proofs/', $movement->photo);

        $this->get(route('products.show', $this->pen))->assertSee(route('movements.photo', $movement));
        $this->get(route('movements.photo', $movement))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Security-Policy');

        $north = Branch::create(['name' => 'North']);
        $away = User::factory()->create(['branch_id' => $north->id])->assignRole('staff');
        $this->actingAs($away)->get(route('movements.photo', $movement))->assertNotFound();

        // Stock coming in keeps no photo.
        $this->actingAs($this->admin)->post(route('products.movements.store', $this->pen), ['reason' => 'received', 'amount' => 1, 'photo' => UploadedFile::fake()->image('r.jpg')]);
        $this->assertNull(StockMovement::where('reason', 'received')->sole()->photo);
    }

    public function test_orders_keep_the_suppliers_invoices_and_delivery_orders(): void
    {
        $supplier = Supplier::create(['name' => 'Ali Trading']);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'branch_id' => $this->main->id, 'user_id' => $this->admin->id, 'status' => 'ordered']);
        $line = $order->lines()->create(['product_id' => $this->pen->id, 'quantity' => 5, 'unit_cost' => 1]);

        $this->post(route('purchase-orders.files.store', $order), ['files' => [UploadedFile::fake()->create('evil.html', 1, 'text/html')]])
            ->assertSessionHasErrors(['files.0' => 'Only photos (JPG, PNG, WebP) and PDFs can go here.']);
        $this->post(route('purchase-orders.files.store', $order), ['files' => [UploadedFile::fake()->create('INV 77 <b>.pdf', 20, 'application/pdf')]])
            ->assertSessionHas('status', '1 file added.');
        // The delivery order can come with the goods.
        $this->post(route('purchase-orders.receive', $order), ['receive' => [$line->id => 5], 'files' => [UploadedFile::fake()->image('do.jpg')]])->assertSessionHasNoErrors();

        [$photo, $pdf] = $order->files;
        $this->assertSame('INV 77 _b_.pdf', $pdf->name);
        Storage::disk('local')->assertExists($pdf->path);
        $this->get(route('purchase-orders.show', $order))->assertSee('INV 77 _b_.pdf')->assertSee('do.jpg');
        $this->assertStringStartsWith('inline', $this->get(route('purchase-orders.files.show', [$order, $photo]))->assertOk()->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', $this->get(route('purchase-orders.files.show', [$order, $pdf]))->headers->get('Content-Disposition'));

        $north = Branch::create(['name' => 'North']);
        $away = User::factory()->create(['branch_id' => $north->id])->assignRole('staff');
        $this->actingAs($away)->get(route('purchase-orders.files.show', [$order, $pdf]))->assertNotFound();
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->delete(route('purchase-orders.files.destroy', [$order, $pdf]))->assertForbidden();

        $this->actingAs($this->admin)->delete(route('purchase-orders.files.destroy', [$order, $pdf]))->assertSessionHas('status', 'INV 77 _b_.pdf removed.');
        Storage::disk('local')->assertMissing($pdf->path);
    }
}
