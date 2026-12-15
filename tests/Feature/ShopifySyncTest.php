<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopifySyncTest extends TestCase
{
    use RefreshDatabase;

    private const LOCATION = 'gid://shopify/Location/11';

    private const ITEM = 'gid://shopify/InventoryItem/22';

    private Branch $main;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.shopify' => [
            'store' => 'shop.myshopify.com', 'client_id' => 'id', 'client_secret' => 'secret', 'api_version' => '2026-10',
        ]]);
        Http::fake([
            'shop.myshopify.com/admin/oauth/access_token' => Http::response(['access_token' => 'token-1', 'expires_in' => 86399]),
            'shop.myshopify.com/admin/api/*' => function (Request $request) {
                $query = $request['query'];

                return Http::response(['data' => match (true) {
                    str_contains($query, 'locations') => ['locations' => ['nodes' => [['id' => self::LOCATION, 'name' => 'KL shop']]]],
                    str_contains($query, 'productVariants') => ['productVariants' => ['nodes' => $request['variables']['q'] === 'sku:"PEN-1"'
                        ? [['sku' => 'PEN-1', 'inventoryItem' => ['id' => self::ITEM]]] : []]],
                    str_contains($query, 'inventoryItem(') => ['inventoryItem' => ['sku' => 'PEN-1']],
                    str_contains($query, 'inventorySetQuantities') => ['inventorySetQuantities' => ['userErrors' => []]],
                    str_contains($query, 'webhookSubscriptionCreate') => ['webhookSubscriptionCreate' => ['userErrors' => []]],
                }]);
            },
        ]);

        $this->seed(RoleSeeder::class);
        $this->main = Branch::sole();
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 4, 'price' => 2]);
        $this->pen = Product::sole();
    }

    /** Quantities sent to Shopify, in order. */
    private function pushed(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r['query'] ?? '', 'inventorySetQuantities'))
            ->map(fn ($pair) => $pair[0]['variables']['input']['quantities'][0])->values()->all();
    }

    private function link(): void
    {
        $this->put(route('branches.shopify.update', $this->main), ['shopify_location_id' => self::LOCATION])
            ->assertRedirect(route('branches.index', ['tab' => 'shopify']));
    }

    private function webhook(array $payload, ?string $secret = 'secret', string $topic = 'inventory_levels/update')
    {
        $body = json_encode($payload + ['inventory_item_id' => 22, 'location_id' => 11, 'updated_at' => '2026-12-15T10:00:00+08:00']);

        return $this->call('POST', route('shopify.webhook'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SHOPIFY_TOPIC' => $topic,
            'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $body, (string) $secret, true)),
        ], content: $body);
    }

    public function test_nothing_is_sent_until_a_branch_is_linked(): void
    {
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 1]);

        Http::assertNothingSent();
    }

    public function test_linking_sends_the_branch_stock_and_every_change_after_it(): void
    {
        $this->get(route('branches.index', ['tab' => 'shopify']))->assertSee('KL shop');
        $this->link();
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 3]);

        $this->assertSame([
            ['inventoryItemId' => self::ITEM, 'locationId' => self::LOCATION, 'quantity' => 10, 'changeFromQuantity' => null],
            ['inventoryItemId' => self::ITEM, 'locationId' => self::LOCATION, 'quantity' => 7, 'changeFromQuantity' => null],
        ], $this->pushed());
        $this->assertSame(self::ITEM, $this->pen->fresh()->shopify_inventory_item_id);
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Shopify-Access-Token', 'token-1')
            && str_contains($r['query'] ?? '', '@idempotent'));
        Http::assertSentCount(5); // one token, one SKU lookup, one locations list, two stock updates
    }

    public function test_only_one_branch_can_use_a_location(): void
    {
        $this->link();
        $north = Branch::create(['name' => 'North']);

        $this->put(route('branches.shopify.update', $north), ['shopify_location_id' => self::LOCATION])
            ->assertSessionHasErrors(['shopify_location_id' => 'Another branch is already linked to that Shopify location.']);
        $this->put(route('branches.shopify.update', $north), ['shopify_location_id' => 'not-a-location'])->assertSessionHasErrors('shopify_location_id');
        $this->put(route('branches.shopify.update', $this->main), ['shopify_location_id' => ''])->assertRedirect();
        $this->assertNull($this->main->fresh()->shopify_location_id);
    }

    public function test_shopify_changes_update_stock_without_echoing_back(): void
    {
        $this->link();
        $before = count($this->pushed());

        $this->webhook(['available' => 6])->assertNoContent();

        $this->assertSame(6, $this->quantity($this->pen));
        $this->assertCount($before, $this->pushed(), 'A change from Shopify must not be sent back.');
        $this->get(route('products.show', $this->pen))->assertSee('Changed in Shopify')->assertSee('Shopify,');
    }

    public function test_bad_signatures_and_other_topics_change_nothing(): void
    {
        $this->link();

        $this->webhook(['available' => 1], 'wrong-secret')->assertUnauthorized();
        $this->webhook(['available' => 1], null)->assertUnauthorized();
        $this->webhook(['available' => 1], topic: 'orders/create')->assertNoContent();
        $this->webhook(['available' => null])->assertNoContent();
        $this->webhook(['available' => 1, 'location_id' => 99])->assertNoContent();

        $this->assertSame(10, $this->quantity($this->pen));
    }

    public function test_older_updates_are_ignored_and_oversold_stock_stops_at_zero(): void
    {
        $this->link();

        $this->webhook(['available' => 5, 'updated_at' => '2026-12-15T10:00:00+08:00']);
        $this->webhook(['available' => 9, 'updated_at' => '2026-12-15T09:59:00+08:00']);
        $this->assertSame(5, $this->quantity($this->pen));

        $this->webhook(['available' => -2, 'updated_at' => '2026-12-15T10:01:00+08:00']);
        $this->assertSame(0, $this->quantity($this->pen));
        $this->get(route('products.show', $this->pen))->assertSee('Shopify showed -2.');
    }

    public function test_unknown_products_are_matched_by_sku_from_shopify(): void
    {
        $this->link();
        $this->pen->forceFill(['shopify_inventory_item_id' => null])->save();

        $this->webhook(['available' => 4]);

        $this->assertSame(4, $this->quantity($this->pen));
        $this->assertSame(self::ITEM, $this->pen->fresh()->shopify_inventory_item_id);
    }

    public function test_webhooks_command_subscribes_to_stock_changes(): void
    {
        $this->artisan('shopify:webhooks')->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_contains($r['query'] ?? '', 'INVENTORY_LEVELS_UPDATE')
            && $r['variables']['url'] === route('shopify.webhook'));
    }

    public function test_branches_page_works_without_shopify(): void
    {
        config(['services.shopify.client_secret' => null]);

        $this->get(route('branches.index', ['tab' => 'shopify']))->assertOk()->assertSee('Not connected. Linking a branch');
        // Shopify is only asked when its tab is open.
        $this->get(route('branches.index'))->assertOk()->assertDontSee('Not connected. Linking a branch');
        $this->webhook(['available' => 1])->assertUnauthorized();
        Http::assertNothingSent();
    }
}
