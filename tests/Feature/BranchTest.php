<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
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

        $this->get(route('products.index'))->assertSee('">10</td>', false);
        $this->post(route('branch.switch'), ['branch_id' => $north->id])->assertRedirect();
        $this->get(route('products.index'))->assertSee('">0</td>', false);
        $this->get(route('dashboard'))->assertSee('Stock overview, North')->assertSee('No stock changes yet.');

        $this->post(route('products.movements.store', $this->pen), ['reason' => 'received', 'amount' => 3]);
        $this->assertSame([10, 3], [$this->quantity($this->pen), $this->quantity($this->pen, $north)]);
        $this->get(route('products.show', $this->pen))->assertSee('3 <span class="text-base font-normal text-ink">in stock at North', false)
            ->assertSee('Received')->assertDontSee('Opening stock');

        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->post(route('branch.switch'), ['branch_id' => $north->id])->assertRedirect();
        $this->actingAs($manager)->get(route('products.index'))->assertSee('">3</td>', false);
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

        $this->get(route('branches.index', ['tab' => 'people']))->assertOk()->assertSee('North')->assertSee($staff->email);
        $this->put(route('users.update', $staff), ['role' => 'staff', 'branch_id' => $north->id])->assertRedirect(route('branches.index', ['tab' => 'people']));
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

    public function test_branches_and_people_are_paged_tables_and_people_filter_by_branch_and_role(): void
    {
        $north = $this->addBranch('North');
        foreach (range(1, 11) as $n) {
            Branch::create(['name' => sprintf('Outlet %02d', $n)]);
        }
        $ali = User::factory()->create(['name' => 'Ali Staff', 'branch_id' => $north->id])->assignRole('staff');
        User::factory()->count(15)->create(['branch_id' => $this->main->id])->each->assignRole('staff');

        $this->get(route('branches.index'))->assertOk()
            ->assertSee('13 branches')->assertSee('branches_page=2', false)->assertDontSee('Add a person');
        $this->get(route('branches.index', ['tab' => 'people']))
            ->assertSee('People <span class="font-normal text-steel">(17)</span>', false)->assertSee('people_page=2', false)
            ->assertDontSee('13 branches');
        $this->get(route('branches.index', ['branches_page' => 2]))->assertSee('Outlet 11');

        $this->get(route('branches.index', ['branch' => $north->id]))->assertSee($ali->email)->assertSee('(1)</span>', false);
        $this->get(route('branches.index', ['search' => 'ali staff']))->assertSee($ali->email)->assertSee('(1)</span>', false);
        $this->get(route('branches.index', ['role' => 'admin']))->assertSee($this->admin->email)->assertDontSee($ali->email);
        $this->get(route('branches.index', ['branch' => 'none', 'role' => 'manager']))->assertSee('No one matches.');
        $this->get(route('branches.index', ['branch' => 9999]))->assertSessionHasErrors('branch');

        // Saving a row goes back to the same filtered list.
        $from = route('branches.index', ['branch' => $north->id]);
        $this->from($from)->put(route('users.update', $ali), ['role' => 'staff', 'branch_id' => $this->main->id])->assertRedirect($from);
    }

    public function test_branch_table_shows_stock_reorder_value_and_where_it_sells(): void
    {
        $north = $this->addBranch('North');
        $this->pen->update(['cost_price' => 1.5]);
        $this->post(route('products.store'), ['name' => 'Gone', 'sku' => 'GONE-1', 'quantity' => 50, 'low_stock_threshold' => 99, 'price' => 1]);
        $this->delete(route('products.destroy', Product::firstWhere('sku', 'GONE-1')));
        $this->main->update(['shopify_location_id' => 'gid://shopify/Location/1']);

        // Main: 10 pens at 1.50 = RM15.00, nothing to reorder, deleted product left out.
        $this->get(route('branches.index'))->assertOk()
            ->assertSeeInOrder(['Main branch', 'Viewing', '>10</td>', '>0</td>', 'RM15.00', 'Shopify'], false)
            ->assertSeeInOrder(['North', '>0</td>', '>1</td>', 'RM0.00', 'In shop only'], false);

        $this->get(route('branches.index', ['branch_search' => 'nor']))->assertSee('1 branch')->assertDontSee('Main branch</span>', false);
        $this->get(route('branches.index', ['branch_search' => 'zzz']))->assertSee('No branch matches');
    }

    public function test_each_branch_opens_to_its_people_and_sales_channels(): void
    {
        $north = $this->addBranch('North');
        $this->staffAt($north)->update(['name' => 'Ali Staff']);
        User::factory()->create(['name' => 'Nobody Yet'])->assignRole('staff');
        ChannelConnection::create(['channel' => 'shopee', 'shop_id' => '1', 'shop_name' => 'Ali Mart', 'branch_id' => $north->id,
            'access_token' => 'a', 'refresh_token' => 'r', 'last_error' => 'Token expired']);
        $north->forceFill(['walmart_linked' => true])->save();

        $page = $this->get(route('branches.index'))->assertOk();
        // North's children: its people, then where it sells, with how each is doing.
        $page->assertSeeInOrder(['id="branch-'.$north->id.'-children"', 'People', 'Ali Staff', 'Staff', 'Sells on', 'In shop', 'Walmart', 'Linked', 'Shopee · Ali Mart', 'Needs attention'], false);
        $page->assertSee('2 people not in a branch yet.');
        $this->assertStringNotContainsString('Nobody Yet', $page->getContent());
    }
}
