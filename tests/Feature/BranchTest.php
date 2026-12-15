<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Branch $main;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin)->post(route('products.store'), [
            'name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 4, 'price' => 2,
        ]);
        $this->pen = Product::sole();
    }

    private function addBranch(string $name): Branch
    {
        $this->actingAs($this->admin)->post(route('branches.store'), ['branch_name' => $name])->assertRedirect(route('branches.index'));

        return Branch::where('name', $name)->sole();
    }

    private function staffAt(?Branch $branch): User
    {
        return User::factory()->create(['branch_id' => $branch?->id])->assignRole('staff');
    }

    public function test_a_new_branch_starts_at_zero_with_the_same_reorder_points(): void
    {
        $north = $this->addBranch('North');

        $stock = $this->pen->stockAt($north);
        $this->assertSame([0, 4], [$stock->quantity, $stock->low_stock_threshold]);
        $this->assertSame(10, $this->quantity($this->pen));

        $this->post(route('branches.store'), ['branch_name' => 'north'])->assertSessionHasErrors(['branch_name' => 'There is already a branch with this name.']);
    }

    public function test_admins_and_managers_switch_branch_and_see_only_its_stock(): void
    {
        $north = $this->addBranch('North');

        $this->get(route('products.index'))->assertSee('10</span> in stock', false);
        $this->post(route('branch.switch'), ['branch_id' => $north->id])->assertRedirect();
        $this->get(route('products.index'))->assertSee('0</span> in stock', false);
        $this->get(route('dashboard'))->assertSee('Stock overview, North')->assertSee('No stock changes yet.');

        $this->post(route('products.movements.store', $this->pen), ['reason' => 'received', 'amount' => 3]);
        $this->assertSame([10, 3], [$this->quantity($this->pen), $this->quantity($this->pen, $north)]);
        $this->get(route('products.show', $this->pen))->assertSee('3 <span class="text-base font-normal text-ink">in stock at North', false)
            ->assertSee('Received')->assertDontSee('Opening stock');

        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->post(route('branch.switch'), ['branch_id' => $north->id])->assertRedirect();
        $this->actingAs($manager)->get(route('products.index'))->assertSee('3</span> in stock', false);
    }

    public function test_staff_only_see_and_change_their_own_branch(): void
    {
        $north = $this->addBranch('North');
        $staff = $this->staffAt($north);

        $this->actingAs($staff)->get(route('products.index'))->assertOk()->assertSee('Branch:</span> North', false);
        $this->actingAs($staff)->post(route('branch.switch'), ['branch_id' => $this->main->id])->assertForbidden();
        $this->actingAs($staff)->withSession(['branch_id' => $this->main->id])
            ->post(route('products.movements.store', $this->pen), ['reason' => 'received', 'amount' => 2]);
        $this->assertSame([10, 2], [$this->quantity($this->pen), $this->quantity($this->pen, $north)]);

        $this->actingAs($staff)->get(route('branches.index'))->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('manager'))->get(route('branches.index'))->assertForbidden();
    }

    public function test_staff_without_a_branch_are_stopped_once_there_are_two_branches(): void
    {
        $staff = $this->staffAt(null);
        $this->actingAs($staff)->get(route('products.index'))->assertOk();

        $this->addBranch('North');
        $this->actingAs($staff)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($staff)->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 1])->assertForbidden();
        $this->assertSame(10, $this->quantity($this->pen));
    }

    public function test_admins_put_people_in_branches(): void
    {
        $north = $this->addBranch('North');
        $staff = $this->staffAt(null);
        $bag = 'person'.$staff->id;

        $this->get(route('branches.index'))->assertOk()->assertSee('North')->assertSee($staff->email);
        $this->put(route('users.update', $staff), ['role' => 'staff', 'branch_id' => $north->id])->assertRedirect(route('branches.index'));
        $this->assertSame($north->id, $staff->fresh()->branch_id);
        $this->put(route('users.update', $staff), ['role' => 'staff', 'branch_id' => 999])->assertSessionHasErrorsIn($bag, 'branch_id');
        $this->put(route('users.update', $staff), ['role' => 'staff', 'branch_id' => ''])
            ->assertSessionHasErrorsIn($bag, ['branch_id' => 'Staff need a branch. Choose the branch they work at.']);
        $this->put(route('users.update', $staff), ['role' => 'manager', 'branch_id' => ''])->assertSessionHasNoErrors();
        $this->assertTrue($staff->fresh()->hasRole('manager'));
        $this->assertNull($staff->fresh()->branch_id);
    }

    public function test_transfers_move_stock_and_show_in_both_histories(): void
    {
        $north = $this->addBranch('North');
        $staff = $this->staffAt($this->main);
        $send = fn ($data) => $this->actingAs($staff)->post(route('products.transfers.store', $this->pen), $data);

        $send(['to_branch_id' => $north->id, 'transfer_amount' => 4, 'transfer_note' => 'For the weekend'])
            ->assertRedirect(route('products.show', $this->pen))->assertSessionHas('status', 'Sent 4 to North. 6 left here.');
        $this->assertSame([6, 4], [$this->quantity($this->pen), $this->quantity($this->pen, $north)]);

        $this->travel(11)->seconds();
        $send(['to_branch_id' => $north->id, 'transfer_amount' => 7])
            ->assertSessionHasErrors(['transfer_amount' => 'Only 6 in stock. If that is wrong, record a stock count first.']);
        $send(['to_branch_id' => $this->main->id, 'transfer_amount' => 1])->assertSessionHasErrors('to_branch_id');
        $send(['to_branch_id' => 999, 'transfer_amount' => 1])->assertSessionHasErrors('to_branch_id');
        $this->assertSame([6, 4], [$this->quantity($this->pen), $this->quantity($this->pen, $north)]);

        $this->actingAs($staff)->get(route('products.show', $this->pen))->assertSee('Sent to North')->assertSee('For the weekend');
        $this->actingAs($this->staffAt($north))->get(route('products.show', $this->pen))->assertSee('Received from Main branch');
    }

    public function test_reorder_points_are_set_per_branch(): void
    {
        $north = $this->addBranch('North');
        $this->post(route('branch.switch'), ['branch_id' => $north->id]);

        $this->get(route('products.edit', $this->pen))->assertSee('For North only.');
        $this->put(route('products.update', $this->pen), ['name' => 'Pen', 'sku' => 'PEN-1', 'low_stock_threshold' => 9, 'price' => 2])
            ->assertSessionHasNoErrors();

        $this->assertSame([4, 9], [$this->pen->stockAt($this->main)->low_stock_threshold, $this->pen->stockAt($north)->low_stock_threshold]);
    }
}
