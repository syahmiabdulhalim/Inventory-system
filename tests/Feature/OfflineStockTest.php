<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineStockTest extends TestCase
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
        $this->admin = User::factory()->create(['branch_id' => $this->main->id])->assignRole('admin');
        $this->actingAs($this->admin);
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN', 'barcode' => '4006381333931', 'quantity' => 10, 'low_stock_threshold' => 0, 'price' => 3, 'cost_price' => 2]);
        $this->pen = Product::sole();
    }

    private function change(array $data = []): array
    {
        return $data + ['id' => (string) Str::uuid(), 'product_id' => $this->pen->id, 'branch_id' => $this->main->id, 'reason' => 'sold', 'amount' => 2, 'note' => '', 'at' => now()->subHour()->toIso8601String()];
    }

    public function test_the_page_and_product_list_are_ready_for_offline_without_costs(): void
    {
        $this->get(route('stock.offline'))->assertOk()->assertSee('Record a stock change')->assertSee('sbx-queue-'.$this->admin->id, false);
        $this->getJson(route('stock.offline.catalog'))->assertOk()
            ->assertJsonPath('branch.name', $this->main->name)
            ->assertJsonPath('products.0', ['id' => $this->pen->id, 'name' => 'Pen', 'sku' => 'PEN', 'barcode' => '4006381333931', 'quantity' => 10])
            ->assertDontSee('cost_price');
    }

    public function test_a_change_sent_twice_is_recorded_once_with_when_it_was_saved(): void
    {
        $change = $this->change();
        $this->postJson(route('stock.offline.sync'), $change)->assertOk()->assertJson(['status' => 'done', 'quantity' => 8]);
        $this->postJson(route('stock.offline.sync'), $change)->assertOk()->assertJson(['status' => 'done', 'quantity' => 8]);
        $this->assertSame(8, $this->pen->stockAt($this->main)->quantity);
        $movement = StockMovement::where('client_id', $change['id'])->sole();
        $this->assertStringContainsString('(saved offline '.now()->subHour()->tz(config('app.shop_timezone'))->format('j M g:i a').')', $movement->note);
        $this->assertSame($this->admin->id, $movement->user_id);
    }

    public function test_mistakes_come_back_as_a_message_to_fix(): void
    {
        $this->postJson(route('stock.offline.sync'), $this->change(['amount' => 50]))->assertUnprocessable()->assertJsonValidationErrors(['amount' => 'Only 10 in stock.']);
        $this->postJson(route('stock.offline.sync'), $this->change(['amount' => 0]))->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->postJson(route('stock.offline.sync'), $this->change(['reason' => 'transfer_out']))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson(route('stock.offline.sync'), $this->change(['id' => 'not-an-id']))->assertUnprocessable()->assertJsonValidationErrors('id');

        Settings::set(['stock.note_for_damaged' => true, 'stock.photo_for_damaged' => false]);
        $this->postJson(route('stock.offline.sync'), $this->change(['reason' => 'damaged']))->assertJsonValidationErrors(['note' => 'Say what happened']);
        $this->postJson(route('stock.offline.sync'), $this->change(['reason' => 'damaged', 'note' => 'dropped']))->assertOk();
        Settings::set(['stock.photo_for_damaged' => true]);
        $this->postJson(route('stock.offline.sync'), $this->change(['reason' => 'damaged', 'note' => 'dropped']))->assertJsonValidationErrors(['note' => 'Damage needs a photo']);
        $this->assertSame(8, $this->pen->stockAt($this->main)->quantity);
    }

    public function test_staff_send_only_for_their_own_branch_and_viewers_cannot_send(): void
    {
        $other = Branch::create(['name' => 'Kiosk']);
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->actingAs($staff)->postJson(route('stock.offline.sync'), $this->change(['branch_id' => $other->id]))->assertForbidden();
        $this->actingAs($staff)->postJson(route('stock.offline.sync'), $this->change())->assertOk();

        $viewer = User::factory()->create(['branch_id' => $this->main->id]);
        $this->actingAs($viewer)->postJson(route('stock.offline.sync'), $this->change())->assertForbidden();
        $this->actingAs($viewer)->get(route('stock.offline'))->assertForbidden();
    }
}
