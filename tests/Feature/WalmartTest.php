<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Notifications\LowStock;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WalmartTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pen;

    private int $walmartHas = 10;

    private array $orderLines = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.walmart' => ['client_id' => 'id', 'client_secret' => 'secret', 'base_url' => 'https://walmart.test']]);
        Http::fake([
            'walmart.test/v3/token' => Http::response(['access_token' => 'token-1', 'token_type' => 'Bearer', 'expires_in' => 900]),
            'walmart.test/v3/inventory*' => fn (Request $request) => $request->method() === 'PUT'
                ? Http::response($request->data())
                : (str_contains($request->url(), 'sku=PEN-1') ? Http::response(['sku' => 'PEN-1', 'quantity' => ['unit' => 'EACH', 'amount' => $this->walmartHas]]) : Http::response([], 404)),
            'walmart.test/v3/orders*' => fn () => Http::response(['list' => [
                'meta' => ['nextCursor' => null],
                'elements' => ['order' => [['purchaseOrderId' => 'PO-1', 'orderDate' => now()->getTimestampMs(), 'orderLines' => ['orderLine' => $this->orderLines]]]],
            ]]),
        ]);

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin)->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 4, 'price' => 2]);
        $this->pen = Product::sole();
        $this->put(route('walmart.link'), ['branch_id' => Branch::sole()->id])->assertSessionHasNoErrors();
    }

    private function line(string $number, string $sku, int $amount, string $status = 'Created'): array
    {
        return ['lineNumber' => $number, 'item' => ['sku' => $sku], 'orderLineQuantity' => ['unit' => 'EACH', 'amount' => (string) $amount],
            'orderLineStatuses' => ['orderLineStatus' => [['status' => $status]]]];
    }

    private function pushes(): array
    {
        return Http::recorded(fn (Request $request) => $request->method() === 'PUT')->map(fn ($pair) => $pair[0]['quantity']['amount'])->values()->all();
    }

    public function test_only_admins_choose_the_walmart_branch(): void
    {
        $this->assertTrue(Branch::sole()->walmart_linked);
        $this->put(route('walmart.link'), ['branch_id' => Branch::sole()->id, 'ship_node' => 'node 1'])->assertSessionHasErrors('ship_node');

        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->get(route('walmart.index'))->assertOk()->assertSee('Stock on Walmart');
        $this->actingAs($manager)->put(route('walmart.link'), ['branch_id' => ''])->assertForbidden();
        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $this->actingAs($staff)->get(route('walmart.index'))->assertForbidden();
    }

    public function test_changes_here_are_sent_to_walmart(): void
    {
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 2])->assertSessionHasNoErrors();

        $this->assertSame([8], $this->pushes());
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && str_contains($request->url(), 'sku=PEN-1')
            && $request->hasHeader('WM_SEC.ACCESS_TOKEN', 'token-1'));
    }

    public function test_walmart_orders_are_counted_once_and_problems_are_retried(): void
    {
        $this->orderLines = [$this->line('1', 'PEN-1', 3), $this->line('2', 'BOOK-1', 1), $this->line('3', 'PEN-1', 2, 'Cancelled')];

        $this->artisan('walmart:sync')->expectsOutputToContain('Recorded 1 Walmart sales. 1 order lines need a look.')->assertSuccessful();
        $this->artisan('walmart:sync')->expectsOutputToContain('Recorded 0 Walmart sales.')->assertSuccessful();

        $this->assertSame(7, $this->quantity($this->pen));
        $this->assertSame('walmart', StockMovement::where('reason', 'sold')->sole()->channel);
        $this->assertSame([], $this->pushes()); // Walmart already took its own sale off
        $this->get(route('walmart.index'))->assertSee('No product has the SKU BOOK-1');

        $this->post(route('products.store'), ['name' => 'Book', 'sku' => 'BOOK-1', 'quantity' => 5, 'low_stock_threshold' => 1, 'price' => 9]);
        $this->artisan('walmart:sync')->expectsOutputToContain('Recorded 1 Walmart sales. 0 order lines need a look.');
        $this->assertSame(4, $this->quantity(Product::firstWhere('sku', 'BOOK-1')));
    }

    public function test_an_order_larger_than_the_stock_waits_for_a_count(): void
    {
        $this->orderLines = [$this->line('1', 'PEN-1', 12)];
        $this->artisan('walmart:sync');
        $this->get(route('walmart.index'))->assertSee('Walmart sold 12 but Main branch has 10.');

        $this->post(route('products.movements.store', $this->pen), ['reason' => 'count', 'amount' => 20, 'note' => 'Found a box']);
        $this->artisan('walmart:sync');
        $this->assertSame(8, $this->quantity($this->pen));
    }

    public function test_different_numbers_are_shown_and_can_be_fixed(): void
    {
        $this->walmartHas = 6;
        $this->artisan('walmart:sync')->expectsOutputToContain('1 products differ from Walmart.');

        $this->get(route('walmart.index'))->assertSee('Different')->assertSee('Send 10 to Walmart');
        $stock = $this->pen->stockAt(Branch::sole());
        $this->post(route('walmart.push', $stock))->assertRedirect(route('walmart.index'));

        $this->assertSame([10], $this->pushes());
        $this->assertSame(10, $stock->fresh()->walmart_quantity);
    }

    public function test_days_left_come_from_recent_sales(): void
    {
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 3]);

        // 3 sold in 30 days is 0.1 a day, so 7 last 70 days.
        $this->get(route('walmart.index'))->assertSeeInOrder(['Pen', '7', '70']);
    }

    public function test_admins_and_managers_get_one_email_when_stock_reaches_the_reorder_point(): void
    {
        Notification::fake();
        $manager = User::factory()->create()->assignRole('manager');
        $staff = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');

        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 6]);
        $this->travel(11)->seconds();
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 1]);

        Notification::assertSentToTimes($this->admin, LowStock::class, 1);
        Notification::assertSentToTimes($manager, LowStock::class, 1);
        Notification::assertSentToTimes($staff, LowStock::class, 1); // staff at this branch
        $mail = (new LowStock($this->pen->stockAt(Branch::sole())))->toMail($this->admin);
        $this->assertSame('Reorder: Pen at Main branch', $mail->subject);
    }

    public function test_walmart_gets_stock_less_the_buffer_and_that_is_not_a_difference(): void
    {
        Settings::set(['marketplaces.buffer' => 3]);
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 2])->assertSessionHasNoErrors();

        $this->assertSame([5], $this->pushes());
        $stock = $this->pen->stockAt(Branch::sole());
        $stock->forceFill(['walmart_quantity' => 5])->save();
        $this->get(route('walmart.index'))->assertViewHas('stocks', fn ($stocks) => collect($stocks)->every(fn ($row) => ! $row['differs']));
    }
}
