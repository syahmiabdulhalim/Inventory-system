<?php

namespace Tests\Feature;

use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Services\Channels\LazadaClient;
use App\Support\Settings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChannelsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.shopee' => ['partner_id' => '1001', 'partner_key' => 'shopee-key', 'host' => 'https://shopee.test'],
            'services.lazada' => ['app_key' => '123456', 'app_secret' => 'lazada-secret', 'host' => 'https://lazada.test/rest'],
        ]);
        $created = now()->getTimestamp();
        $shopee = fn (array $response) => Http::response(['error' => '', 'message' => '', 'response' => $response]);
        $tokens = fn (string $access) => ['access_token' => $access, 'refresh_token' => 'r-'.$access, 'expires_in' => 864000, 'refresh_expires_in' => 4320000, 'expire_in' => 14400];
        Http::fake([
            'shopee.test/api/v2/auth/token/get*' => Http::response($tokens('shopee-1') + ['error' => '']),
            'shopee.test/api/v2/auth/access_token/get*' => Http::response($tokens('shopee-2') + ['error' => '']),
            'shopee.test/api/v2/shop/get_shop_info*' => Http::response(['error' => '', 'shop_name' => 'Kedai Pen']),
            'shopee.test/api/v2/product/get_item_list*' => $shopee(['item' => [['item_id' => 1], ['item_id' => 2]], 'has_next_page' => false]),
            'shopee.test/api/v2/product/get_item_base_info*' => $shopee(['item_list' => [
                ['item_id' => 1, 'item_sku' => 'PEN-1', 'has_model' => false], ['item_id' => 2, 'item_sku' => '', 'has_model' => true],
            ]]),
            'shopee.test/api/v2/product/get_model_list*' => $shopee(['model' => [['model_id' => 7, 'model_sku' => 'BOOK-1'], ['model_id' => 8, 'model_sku' => 'NOT-HERE']]]),
            'shopee.test/api/v2/product/update_stock*' => $shopee([]),
            'shopee.test/api/v2/order/get_order_list*' => $shopee(['order_list' => [['order_sn' => 'S1'], ['order_sn' => 'S2']], 'more' => false]),
            'shopee.test/api/v2/order/get_order_detail*' => $shopee(['order_list' => [
                ['order_sn' => 'S1', 'order_status' => 'READY_TO_SHIP', 'create_time' => $created, 'item_list' => [['item_id' => 1, 'model_id' => 0, 'item_sku' => 'PEN-1', 'model_sku' => '', 'model_quantity_purchased' => 2]]],
                ['order_sn' => 'S2', 'order_status' => 'UNPAID', 'create_time' => $created, 'item_list' => [['item_id' => 1, 'model_id' => 0, 'item_sku' => 'PEN-1', 'model_quantity_purchased' => 5]]],
            ]]),
            'auth.lazada.com/rest/auth/token/create*' => Http::response(['code' => '0', 'account' => 'seller@example.com', 'country_user_info' => [['seller_id' => '99']]] + $tokens('lazada-1')),
            'lazada.test/rest/products/get*' => Http::response(['code' => '0', 'data' => ['total_products' => 1, 'products' => [['item_id' => 5, 'skus' => [['SkuId' => 55, 'SellerSku' => 'PEN-1']]]]]]),
            'lazada.test/rest/product/stock/sellable/update*' => Http::response(['code' => '0']),
            'lazada.test/rest/orders/get*' => Http::response(['code' => '0', 'data' => ['count' => 1, 'orders' => [['order_id' => 111, 'created_at' => '2026-12-15 10:00:00 +0800']]]]),
            'lazada.test/rest/orders/items/get*' => Http::response(['code' => '0', 'data' => [['order_id' => 111, 'order_items' => [
                ['order_item_id' => 1, 'sku' => 'PEN-1', 'status' => 'pending'], ['order_item_id' => 2, 'sku' => 'PEN-1', 'status' => 'pending'],
                ['order_item_id' => 3, 'sku' => 'PEN-1', 'status' => 'canceled'],
            ]]]]),
        ]);

        $this->seed(RoleSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin);
        foreach (['PEN-1' => 'Pen', 'BOOK-1' => 'Book'] as $sku => $name) {
            $this->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'quantity' => 10, 'low_stock_threshold' => 1, 'price' => 2]);
        }
        $this->pen = Product::firstWhere('sku', 'PEN-1');
    }

    private function connect(string $channel): ChannelConnection
    {
        $location = $this->post(route('channels.connect', $channel))->assertRedirect()->headers->get('Location');
        $state = session("channel_state.{$channel}");
        $this->assertStringContainsString(urlencode($state), $location);
        $this->get(route('channels.callback', [$channel, 'state' => $state, 'code' => 'abc', 'shop_id' => 77]))->assertRedirect(route('channels.index'));

        return ChannelConnection::firstWhere('channel', $channel);
    }

    private function sent(string $path): array
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), $path))->map(fn ($pair) => $pair[0])->values()->all();
    }

    public function test_connecting_needs_the_same_admin_session_and_keeps_tokens_encrypted(): void
    {
        $this->post(route('channels.connect', 'shopee'));
        $this->get(route('channels.callback', ['shopee', 'state' => 'forged', 'code' => 'abc', 'shop_id' => 77]))
            ->assertSessionHasErrors(['channel' => 'That connection link was not started here or has expired. Press Connect again.']);
        $this->assertSame(0, ChannelConnection::count());

        $shopee = $this->connect('shopee');
        $this->assertSame(['77', 'Kedai Pen', 'shopee-1'], [$shopee->shop_id, $shopee->shop_name, $shopee->access_token]);
        $this->assertNotSame('shopee-1', DB::table('channel_connections')->value('access_token'));
        $this->assertSame(Branch::sole()->id, $shopee->branch_id);
        // PEN-1 is an item without variations (model 0); BOOK-1 is a variation; NOT-HERE has no product.
        $this->assertSame([['1', '0', 'PEN-1'], ['2', '7', 'BOOK-1']], $shopee->listings()->orderBy('sku', 'desc')->get()->map(fn ($l) => array_values($l->only('item_id', 'variant_id', 'sku')))->all());

        $manager = User::factory()->create()->assignRole('manager');
        $this->actingAs($manager)->get(route('channels.index'))->assertOk()->assertSee('Kedai Pen')->assertDontSee('Connect Lazada');
        $this->actingAs($manager)->post(route('channels.connect', 'lazada'))->assertForbidden();
        $this->actingAs($manager)->delete(route('channels.destroy', $shopee))->assertForbidden();
    }

    public function test_shopee_signs_calls_and_gets_every_stock_change(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(1700000000));
        $shopee = $this->connect('shopee');
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 2]);

        [$push] = $this->sent('update_stock');
        $this->assertSame(['item_id' => 1, 'stock_list' => [['model_id' => 0, 'seller_stock' => [['stock' => 8]]]]], $push->data());
        parse_str(parse_url($push->url(), PHP_URL_QUERY), $query);
        $this->assertSame(hash_hmac('sha256', '1001/api/v2/product/update_stock1700000000shopee-177', 'shopee-key'), $query['sign']);
        $this->assertSame($shopee->shop_id, $query['shop_id']);
    }

    public function test_marketplace_orders_are_counted_once_and_not_sent_back(): void
    {
        $this->connect('shopee');
        $this->connect('lazada');
        $this->artisan('channels:sync')->expectsOutputToContain('Shopee: recorded 1 sales')->expectsOutputToContain('Lazada: recorded 2 sales')->assertSuccessful();
        $this->artisan('channels:sync')->expectsOutputToContain('Shopee: recorded 0 sales')->assertSuccessful();

        // Shopee 2 (the unpaid order is skipped) and Lazada 2 (one unit per line, the cancelled one skipped).
        $this->assertSame(6, $this->quantity($this->pen));
        $sales = StockMovement::where('reason', 'sold')->orderBy('id')->get();
        $this->assertSame(['shopee', 'lazada', 'lazada'], $sales->pluck('channel')->all());
        $this->assertSame('Shopee', $sales[0]->byName());

        // Each sale goes to the other marketplace, never back to its own.
        $lazadaPushes = collect($this->sent('stock/sellable/update'))->map(fn ($r) => $r['payload']);
        $this->assertStringContainsString('<SkuId>55</SkuId><SellerSku>PEN-1</SellerSku><SellableQuantity>8</SellableQuantity>', $lazadaPushes->first());
        $this->assertSame([7, 6], collect($this->sent('update_stock'))->map(fn ($r) => $r['stock_list'][0]['seller_stock'][0]['stock'])->all());
    }

    public function test_lazada_signature_follows_the_official_example(): void
    {
        Carbon::setTestNow(Carbon::createFromTimestampMs(1517820392000));
        config(['services.lazada.app_key' => '123456']);
        $signed = app(LazadaClient::class)->signed('/order/get', ['access_token' => 'test', 'order_id' => '1234']);

        $base = '/order/getaccess_tokentestapp_key123456order_id1234sign_methodsha256timestamp1517820392000';
        $this->assertSame(strtoupper(hash_hmac('sha256', $base, 'lazada-secret')), $signed['sign']);
    }

    public function test_tokens_are_renewed_before_they_run_out(): void
    {
        $shopee = $this->connect('shopee');
        $shopee->update(['access_expires_at' => now()->addHours(3)]);

        $this->artisan('channels:sync')->assertSuccessful();

        $this->assertSame('shopee-2', $shopee->fresh()->access_token);
        $this->assertTrue($shopee->fresh()->access_expires_at->isAfter(now()->addHours(3)));
    }

    public function test_marketplaces_get_stock_less_the_buffer_and_a_new_buffer_goes_out_at_once(): void
    {
        $this->connect('shopee');
        Settings::set(['marketplaces.buffer' => 3]);
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 2]);
        $stock = fn () => collect($this->sent('update_stock'))->map(fn ($push) => $push->data()['stock_list'][0]['seller_stock'][0]['stock'])->all();
        $this->assertSame([5], $stock()); // 8 here, 3 kept back

        $this->put(route('settings.update', 'marketplaces'), ['marketplaces_buffer' => 9])->assertSessionHasNoErrors();
        // Every listing goes out again: PEN 8 − 9 stops at 0, the other product 10 − 9 = 1.
        $this->assertSame([5, 0, 1], $stock());
    }
}
