<?php

namespace Tests\Feature;

use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return [
            // Products: change includes delete, so managers can delete (soft delete; the history stays).
            'admin' => ['admin', true, true],
            'manager' => ['manager', true, true],
            'staff' => ['staff', false, false],
            'no role' => [null, false, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_product_access_by_role(?string $role, bool $canEdit, bool $canDelete): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        if ($role) {
            $user->assignRole($role);
        }
        $this->actingAs($user);

        $data = ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 5, 'price' => 2];
        $product = $this->makeProduct($data);

        // Someone with no user type sees nothing.
        if (! $role) {
            $this->get(route('products.index'))->assertForbidden();
            $this->get(route('products.show', $product))->assertForbidden();
            $this->post(route('products.movements.store', $product), ['reason' => 'sold', 'amount' => 1])->assertForbidden();
            $this->assertSame(10, $this->quantity($product));

            return;
        }

        $index = $this->get(route('products.index'))->assertOk()->assertSee('PEN-1');
        $canEdit ? $index->assertSee('Add product') : $index->assertDontSee('Add product');
        // The Actions column only offers what this person may do.
        $index->assertSee('View Pen');
        $canEdit ? $index->assertSee('Edit Pen') : $index->assertDontSee('Edit Pen');
        $canDelete ? $index->assertSee('Delete Pen') : $index->assertDontSee('Delete Pen');

        // Viewed in the pop-out, a product is only looked at: no stock forms.
        $this->get(route('products.show', $product), ['X-Popout' => '1'])->assertOk()->assertSee('History')->assertDontSee('Record a stock change');
        $this->get(route('products.show', $product))->assertSee('Record a stock change');

        $this->get(route('products.create'))->assertStatus($canEdit ? 200 : 403);
        $this->get(route('products.edit', $product))->assertStatus($canEdit ? 200 : 403);
        $this->post(route('products.store'), ['sku' => 'PEN-2'] + $data)->assertStatus($canEdit ? 302 : 403);
        $this->assertSame($canEdit, Product::where('sku', 'PEN-2')->exists());
        $this->put(route('products.update', $product), ['name' => 'Blue pen', 'quantity' => 3] + $data)->assertStatus($canEdit ? 302 : 403);
        $this->assertSame($canEdit ? 'Blue pen' : 'Pen', $product->fresh()->name);
        $this->assertSame(10, $this->quantity($product), 'Editing must not change stock.');

        $show = $this->get(route('products.show', $product))->assertOk();
        $canEdit ? $show->assertSee('Edit product') : $show->assertDontSee('Edit product');
        $show->assertDontSee('Delete'); // only on the edit page, away from everyday buttons
        if ($canEdit) {
            $edit = $this->get(route('products.edit', $product));
            $canDelete ? $edit->assertSee('Delete Blue pen') : $edit->assertDontSee('Delete');
        }
        $role ? $show->assertSee('Record change') : $show->assertDontSee('Record change');
        $this->post(route('products.movements.store', $product), ['reason' => 'sold', 'amount' => 1])->assertStatus($role ? 302 : 403);
        $this->assertSame($role ? 9 : 10, $this->quantity($product));

        $this->delete(route('products.destroy', $product))->assertStatus($canDelete ? 302 : 403);
        $this->assertSame($canDelete, $product->fresh()->trashed());
    }

    public function test_low_stock_is_listed_first_and_form_errors_are_shown(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));

        $data = ['quantity' => 6, 'low_stock_threshold' => 5, 'price' => 2];
        $this->makeProduct(['name' => 'Apple', 'sku' => 'A'] + $data);
        $this->makeProduct(['name' => 'Zinc', 'sku' => 'Z', 'quantity' => 5] + $data);

        $this->get(route('products.index'))->assertSeeInOrder(['2 products', 'Zinc', 'Apple']);

        $this->from(route('products.create'))->followingRedirects()
            ->post(route('products.store'), ['name' => 'Pen'])
            ->assertSee('value="Pen"', false)
            ->assertSee('The opening stock field is required.')
            ->assertSee('The reorder point field is required.')
            ->assertSee('The price field is required.');
    }

    public function test_products_can_be_searched_and_filtered(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('staff'));
        $data = ['quantity' => 6, 'low_stock_threshold' => 5, 'price' => 2];
        $this->makeProduct(['name' => 'Apple', 'sku' => 'FRT-1'] + $data);
        $this->makeProduct(['name' => 'Zinc', 'sku' => 'MTL-1', 'quantity' => 5] + $data);

        $this->get(route('products.index', ['search' => 'appl']))->assertSee('Apple')->assertDontSee('Zinc');
        $this->get(route('products.index', ['search' => 'MTL']))->assertSee('Zinc')->assertDontSee('Apple');
        $this->get(route('products.index', ['reorder' => 1]))->assertSee('1 product to reorder')->assertDontSee('Apple');
        $this->get(route('products.index', ['search' => 'appl', 'reorder' => 1]))->assertSee('No products match.');
        $this->get(route('products.index', ['search' => ['x']]))->assertRedirect();
    }

    public function test_photos_are_saved_kept_replaced_and_checked(): void
    {
        $disk = Storage::fake('public');
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('manager'));
        $data = ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 6, 'low_stock_threshold' => 5, 'price' => 2];

        $this->post(route('products.store'), $data + ['photo' => UploadedFile::fake()->image('pen.jpg')])->assertSessionHasNoErrors();
        $product = Product::sole();
        $first = $product->photo;
        $disk->assertExists($first);
        $this->get(route('products.index'))->assertSee('storage/'.$first);

        // Saving with an empty file box keeps the photo.
        $this->put(route('products.update', $product), $data + ['photo' => ''])->assertSessionHasNoErrors();
        $this->assertSame($first, $product->fresh()->photo);

        foreach ([UploadedFile::fake()->create('x.php', 1, 'application/x-php'), UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'), UploadedFile::fake()->image('big.jpg')->size(2049)] as $bad) {
            $this->put(route('products.update', $product), $data + ['photo' => $bad])->assertSessionHasErrors('photo');
        }
        $disk->assertExists($first);

        $this->put(route('products.update', $product), $data + ['photo' => UploadedFile::fake()->image('new.png')])->assertSessionHasNoErrors();
        $disk->assertMissing($first);
        $disk->assertExists($product->fresh()->photo);
    }
}
