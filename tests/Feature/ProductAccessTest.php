<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return [
            'admin' => ['admin', true, true],
            'manager' => ['manager', true, false],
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
        $product = Product::create($data);

        $index = $this->get(route('products.index'))->assertOk()->assertSee('PEN-1');
        $canEdit
            ? $index->assertSee('Add Product')->assertSee(route('products.edit', $product))
            : $index->assertDontSee('Add Product')->assertDontSee('Actions');
        $canDelete ? $index->assertSee('Delete') : $index->assertDontSee('Delete');

        $this->get(route('products.create'))->assertStatus($canEdit ? 200 : 403);
        $this->get(route('products.edit', $product))->assertStatus($canEdit ? 200 : 403);
        $this->post(route('products.store'), ['sku' => 'PEN-2'] + $data)->assertStatus($canEdit ? 302 : 403);
        $this->assertSame($canEdit, Product::where('sku', 'PEN-2')->exists());
        $this->put(route('products.update', $product), ['quantity' => 3] + $data)->assertStatus($canEdit ? 302 : 403);
        $this->assertSame($canEdit ? 3 : 10, $product->fresh()->quantity);

        $this->delete(route('products.destroy', $product))->assertStatus($canDelete ? 302 : 403);
        $this->assertSame($canDelete, $product->fresh()->trashed());
    }
}
