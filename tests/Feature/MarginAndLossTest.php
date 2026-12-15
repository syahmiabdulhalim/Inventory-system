<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Models\User;
use App\Services\Stock\LossWatch;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarginAndLossTest extends TestCase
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
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN', 'quantity' => 100, 'low_stock_threshold' => 0, 'price' => 3, 'cost_price' => 2]);
        $this->pen = Product::sole();
    }

    private function alerts(?User $user = null)
    {
        return ($user ?? $this->admin)->fresh()->notifications->pluck('data');
    }

    public function test_a_dearer_delivery_that_leaves_too_little_profit_is_flagged_with_a_price(): void
    {
        $order = PurchaseOrder::create(['supplier_id' => Supplier::create(['name' => 'Ali'])->id, 'branch_id' => $this->main->id, 'status' => 'ordered']);
        $line = $order->lines()->create(['product_id' => $this->pen->id, 'quantity' => 10, 'unit_cost' => 2.8]);
        $this->post(route('purchase-orders.receive', $order), ['receive' => [$line->id => 10]])->assertSessionHasNoErrors();

        $alert = $this->alerts()->sole();
        $this->assertSame('Pen: profit is down to 6.7%', $alert['title']);
        // 2.80 / 0.80 = 3.50 keeps 20%.
        $this->assertSame('Cost went from RM2.00 to RM2.80. At RM3.00, that is under your 20%. To keep 20%, sell at RM3.50 or more.', $alert['body']);
        $this->assertSame(route('products.edit', $this->pen), $alert['url']);
        $this->assertSame(6.7, $this->pen->fresh()->margin());

        // Cheaper, or still above the line, or switched off: quiet. Staff don't see costs, so they are never told.
        $staff = User::factory()->create(['branch_id' => $this->main->id])->assignRole('staff');
        $this->pen->refresh()->update(['cost_price' => 2.5]); // cheaper than 2.80
        $this->pen->update(['price' => 10]);
        $this->pen->update(['cost_price' => 7.9]);
        Settings::set(['alerts.min_margin' => 0]);
        $this->pen->update(['cost_price' => 9.9]);
        $this->assertSame(['Pen: profit is down to 6.7%'], $this->alerts()->pluck('title')->all());
        $this->assertCount(0, $this->alerts($staff));

        // A cost above the price: critical.
        Settings::set(['alerts.min_margin' => 20]);
        $this->put(route('products.update', $this->pen), ['name' => 'Pen', 'sku' => 'PEN', 'low_stock_threshold' => 0, 'price' => 10, 'cost_price' => 12]);
        $this->assertSame('critical', $this->alerts()->firstWhere('title', 'Pen: profit is down to -20%')['level']);
    }

    public function test_losses_far_above_normal_are_raised_by_product_and_person_on_monday(): void
    {
        $ali = User::factory()->create(['name' => 'Ali', 'branch_id' => $this->main->id])->assignRole('staff');
        $this->post(route('products.store'), ['name' => 'Ink', 'sku' => 'INK', 'quantity' => 100, 'low_stock_threshold' => 0, 'price' => 3]);
        $ink = Product::firstWhere('sku', 'INK');
        $monday = CarbonImmutable::now(config('app.shop_timezone'))->next('Monday')->setTime(7, 0);
        $lose = function (Product $product, int $daysBefore, int $units, User $by, string $reason = 'damaged') use ($monday) {
            $this->travelTo($monday->subDays($daysBefore));
            $stock = $product->stockAt($this->main);
            $reason === 'count'
                ? $stock->record('count', $stock->quantity - $units, $by, 'short')
                : $stock->record('damaged', $units, $by, 'broken');
        };
        // Normal: Ink loses about 2 a week, every week. Pen: about 1 a week.
        foreach (range(1, 12) as $week) {
            $lose($ink, 7 + 7 * $week - 3, 2, $this->admin);
            $lose($this->pen, 7 + 7 * $week - 2, 1, $this->admin);
        }
        // Last week: Pen 9 (counted short by Ali), Ink 4 (normal-ish, under the minimum).
        $lose($this->pen, 3, 6, $ali, 'count');
        $lose($this->pen, 2, 3, $ali);
        $lose($ink, 2, 4, $this->admin);
        $this->travelTo($monday);

        $rows = app(LossWatch::class)->unusual()->map(fn ($row) => [$row['by'], $row['name'], $row['units'], $row['usual']])->all();
        $this->assertSame([['product', 'Pen', 9, 1.0], ['person', 'Ali', 9, 0.0]], $rows);

        $this->artisan('inventory:morning')->expectsOutputToContain('Branches with unusual losses: 1')->assertSuccessful();
        $alert = $this->alerts()->firstWhere('title', 'Unusual losses at Main branch last week');
        $this->assertStringStartsWith('Pen: 9 lost or short (usually 1 a week). Ali recorded 9 lost or short (usually none).', $alert['body']);
        $this->assertCount(0, $this->alerts($ali)); // staff see one branch: not sent

        // Not on other days, and not when switched off.
        $this->travelTo($monday->addDay());
        $this->artisan('inventory:morning')->doesntExpectOutputToContain('unusual losses')->assertSuccessful();
        $this->travelTo($monday->addWeek());
        Settings::set(['alerts.unusual_loss' => false]);
        $this->artisan('inventory:morning')->doesntExpectOutputToContain('unusual losses')->assertSuccessful();
    }
}
