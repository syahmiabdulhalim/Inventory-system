<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\Products\Product;
use App\Models\User;
use App\Notifications\Alert;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin)->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 4, 'price' => 2]);
        $this->pen = Product::sole();
    }

    public function test_low_stock_rings_the_bell_for_the_right_people(): void
    {
        $manager = User::factory()->create()->assignRole('manager');
        $staffHere = User::factory()->create(['branch_id' => Branch::sole()->id])->assignRole('staff');
        $staffElsewhere = User::factory()->create(['branch_id' => Branch::create(['name' => 'North'])->id])->assignRole('staff');

        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 6]);

        foreach ([$this->admin, $manager, $staffHere] as $user) {
            $this->assertSame(['Reorder: Pen', 'Down to 4 at Main branch. The reorder point is 4.', 'warning'],
                [$user->notifications()->sole()->data['title'], $user->notifications()->sole()->data['body'], $user->notifications()->sole()->data['level']]);
        }
        $this->assertSame(0, $staffElsewhere->notifications()->count());

        $this->travel(11)->seconds();
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 4]);
        $this->assertSame('Out of stock: Pen', $this->admin->notifications()->latest()->first()->data['title']);
        $this->assertSame('critical', $this->admin->notifications()->latest()->first()->data['level']);
    }

    public function test_the_bell_counts_opens_and_clears_alerts(): void
    {
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 6]);
        $alert = $this->admin->notifications()->sole();

        $this->get(route('dashboard'))->assertSee('Alerts, 1 unread')->assertSee('Reorder: Pen');
        $this->getJson(route('notifications.unread'))->assertExactJson(['count' => 1, 'latest' => [
            'id' => $alert->id, 'title' => 'Reorder: Pen', 'body' => 'Down to 4 at Main branch. The reorder point is 4.', 'level' => 'warning',
        ]]);

        $this->get(route('notifications.open', $alert->id))->assertRedirect(route('products.show', $this->pen));
        $this->assertNotNull($alert->fresh()->read_at);
        $this->getJson(route('notifications.unread'))->assertJson(['count' => 0, 'latest' => null]);

        // Nobody opens someone else's alert.
        $other = User::factory()->create()->assignRole('manager');
        $this->actingAs($other)->get(route('notifications.open', $alert->id))->assertNotFound();

        Alert::toPermission('settings.manage', 'One', 'First', route('dashboard'));
        Alert::toPermission('settings.manage', 'Two', 'Second', route('dashboard'));
        $this->actingAs($this->admin)->post(route('notifications.read'))->assertSessionHas('status', 'All alerts marked as read.');
        $this->assertSame(0, $this->admin->unreadNotifications()->count());
        $this->get(route('notifications.index'))->assertSee('One')->assertSee('Two')->assertSee('Reorder: Pen');
    }

    public function test_opening_an_alert_never_leaves_the_app(): void
    {
        Alert::toPermission('settings.manage', 'Odd', 'Points elsewhere', 'https://evil.example/steal');

        $this->get(route('notifications.open', $this->admin->notifications()->sole()->id))->assertRedirect(route('notifications.index'));
    }

    public function test_marketplace_problems_alert_once_not_every_sync(): void
    {
        config(['services.shopee' => ['partner_id' => '1', 'partner_key' => 'k', 'host' => 'https://shopee.test']]);
        Http::fake(['shopee.test/*' => Http::response(['error' => 'error_auth', 'message' => 'Invalid access_token.'], 403)]);
        ChannelConnection::create(['channel' => 'shopee', 'shop_id' => '1', 'branch_id' => Branch::sole()->id,
            'access_token' => 'a', 'refresh_token' => 'r', 'access_expires_at' => now()->addDays(3), 'listings_synced_at' => now()]);

        $this->artisan('channels:sync');
        $this->artisan('channels:sync');

        $alert = $this->admin->notifications()->sole();
        $this->assertSame(['Shopee sync failed', 'Shopee: Invalid access_token.', 'critical'], [$alert->data['title'], $alert->data['body'], $alert->data['level']]);
    }

    public function test_an_order_that_cannot_be_counted_alerts_once(): void
    {
        config(['services.walmart' => ['client_id' => 'id', 'client_secret' => 's', 'base_url' => 'https://walmart.test']]);
        Http::fake([
            'walmart.test/v3/token' => Http::response(['access_token' => 't', 'expires_in' => 900]),
            'walmart.test/v3/inventory*' => Http::response(['quantity' => ['amount' => 10]]),
            'walmart.test/v3/orders*' => Http::response(['list' => ['meta' => [], 'elements' => ['order' => [['purchaseOrderId' => 'PO-9', 'orderDate' => now()->getTimestampMs(),
                'orderLines' => ['orderLine' => [['lineNumber' => '1', 'item' => ['sku' => 'GHOST'], 'orderLineQuantity' => ['amount' => '1']]]]]]]]]),
        ]);
        $this->put(route('walmart.link'), ['branch_id' => Branch::sole()->id]);

        $this->artisan('walmart:sync');
        $this->artisan('walmart:sync');

        $this->assertSame(['Walmart order not counted'], $this->admin->notifications()->pluck('data')->pluck('title')->all());
    }
}
