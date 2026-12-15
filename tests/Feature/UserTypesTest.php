<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserTypesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Branch $north;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->north = Branch::create(['name' => 'North']);
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
    }

    private function type(string $name, string $preset = 'branch_staff'): Role
    {
        $this->post(route('roles.store'), ['name' => $name, 'preset' => $preset])->assertSessionHasNoErrors();

        return Role::findByName($name);
    }

    private function person(string $role, ?Branch $branch = null): User
    {
        return User::factory()->create(['branch_id' => ($branch ?? $this->main)->id])->assignRole($role);
    }

    public function test_built_in_types_keep_what_they_could_do(): void
    {
        $this->assertEqualsCanonicalizing(Access::presets()['hq_manager'][2], Role::findByName('manager')->permissions->pluck('name')->all());
        $this->assertEqualsCanonicalizing(Access::presets()['branch_staff'][2], Role::findByName('staff')->permissions->pluck('name')->all());
        $this->assertSame(['all', 'own'], [Role::findByName('manager')->branch_scope, Role::findByName('staff')->branch_scope]);
        $this->assertTrue($this->person('manager')->seesAllBranches());
        $this->assertFalse($this->person('staff')->seesAllBranches());
    }

    public function test_ticks_decide_what_a_type_sees_and_changes(): void
    {
        $cashier = $this->type('Cashier');
        // Only reports; ticking change on stock takes adds see too.
        $this->put(route('roles.update', $cashier), ['branch_scope' => 'own', 'permissions' => ['reports.view', 'stock_takes.manage']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['reports.view', 'stock_takes.manage', 'stock_takes.view'], $cashier->fresh()->permissions->pluck('name')->all());

        $this->actingAs($this->person('Cashier'));
        $this->get(route('reports.index'))->assertOk();
        $this->get(route('products.index'))->assertForbidden();
        $this->get(route('purchase-orders.index'))->assertForbidden();
        $this->post(route('stock-takes.store'))->assertRedirect();
        $this->get(route('dashboard'))->assertSee('Stock take')->assertDontSee('Purchase orders')->assertDontSee(route('products.index'));
    }

    public function test_own_branch_types_stay_in_their_branch(): void
    {
        $this->type('Branch boss', 'branch_manager');
        $supplier = Supplier::create(['name' => 'Ali']);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN', 'quantity' => 0, 'low_stock_threshold' => 5, 'price' => 3, 'supplier_id' => $supplier->id]);
        $theirs = PurchaseOrder::create(['supplier_id' => $supplier->id, 'branch_id' => $this->north->id, 'status' => 'ordered', 'ordered_at' => now()]);
        $boss = $this->person('Branch boss');
        $this->flushSession();
        $this->actingAs($boss);

        $this->get(route('purchase-orders.create'))->assertOk()->assertDontSee('>North<', false);
        $line = ['product_id' => Product::sole()->id, 'quantity' => 1, 'unit_cost' => 1];
        $this->post(route('purchase-orders.store'), ['supplier_id' => $supplier->id, 'branch_id' => $this->north->id, 'lines' => [$line]])->assertSessionHasErrors('branch_id');
        $this->get(route('purchase-orders.edit', $theirs))->assertNotFound();
        $this->post(route('purchase-orders.status', $theirs), ['to' => 'cancelled'])->assertNotFound();
        $this->post(route('branch.switch'), ['branch_id' => $this->north->id])->assertForbidden();

        // Drafting from the reorder list only covers their branch.
        $this->post(route('purchase-orders.drafts'));
        $this->assertSame([$this->main->id], PurchaseOrder::where('status', 'draft')->pluck('branch_id')->all());
    }

    public function test_types_are_checked_for_mistakes(): void
    {
        $this->type('Cashier');
        $this->post(route('roles.store'), ['name' => ' cashier ', 'preset' => 'viewer'])->assertSessionHasErrors(['name' => 'There is already a user type with this name.'], null, 'newType');
        $this->post(route('roles.store'), ['name' => '<b>x</b>', 'preset' => 'viewer'])->assertSessionHasErrors('name', null, 'newType');
        $this->post(route('roles.store'), ['name' => 'Ghost', 'preset' => 'god'])->assertSessionHasErrors('preset', null, 'newType');
        $this->put(route('roles.update', Role::findByName('staff')), ['branch_scope' => 'own', 'permissions' => ['everything.manage']])->assertSessionHasErrors();

        $this->put(route('roles.update', Role::findByName('admin')), ['branch_scope' => 'own'])->assertForbidden();
        $this->delete(route('roles.destroy', Role::findByName('staff')))->assertForbidden();
        $this->put(route('roles.update', Role::findByName('staff')), ['name' => 'Crew', 'branch_scope' => 'own'])->assertSessionHasErrors('name', null, 'type'.Role::findByName('staff')->id);

        $this->person('Cashier');
        $this->delete(route('roles.destroy', Role::findByName('Cashier')))->assertSessionHasErrors('type', null, 'type'.Role::findByName('Cashier')->id);
        $this->get(route('settings.show', 'roles'))->assertOk()->assertSee('Cashier')->assertSee('Admins always see and change everything');
    }

    public function test_nobody_hands_out_more_than_they_have(): void
    {
        $hr = $this->type('People lead', 'viewer');
        $this->put(route('roles.update', $hr), ['branch_scope' => 'all', 'permissions' => ['branches.manage', 'reports.view']]);
        $lead = $this->person('People lead');
        $this->actingAs($lead);
        $new = ['name' => 'Sam', 'email' => 'sam@example.com', 'branch_id' => $this->main->id];

        $this->post(route('users.store'), $new + ['role' => 'admin'])->assertSessionHasErrors('role', null, 'newPerson');
        $this->post(route('users.store'), $new + ['role' => 'manager'])->assertSessionHasErrors('role', null, 'newPerson');
        $this->post(route('users.store'), $new + ['role' => 'People lead'])->assertSessionHasNoErrors();
        $this->get(route('settings.show', 'roles'))->assertForbidden();
    }

    public function test_you_cant_lock_yourself_out_of_settings(): void
    {
        $owner = $this->type('Co-owner', 'owner');
        $this->actingAs($this->person('Co-owner'));
        $this->put(route('roles.update', $owner), ['branch_scope' => 'all', 'permissions' => ['reports.view']])
            ->assertSessionHasErrors('permissions', null, 'type'.$owner->id);
        $this->assertTrue($owner->fresh()->hasPermissionTo('settings.manage'));
    }
}
