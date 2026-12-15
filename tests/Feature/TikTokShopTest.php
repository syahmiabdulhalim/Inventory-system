<?php

namespace Tests\Feature;

use App\Models\Channels\ChannelConnection;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use App\Models\User;
use App\Services\Channels\TikTokShopClient;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TikTokShopTest extends TestCase
{
    use RefreshDatabase;

    private Product $pen;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::createFromTimestamp(1765000000));
        config(['services.tiktok_shop' => [
            'app_key' => 'tt-key', 'app_secret' => 'tt-secret', 'service_id' => '7000',
            'auth_url' => 'https://services.tiktokshop.com/open/authorize', 'host' => 'https://tiktok.test',
        ]]);
        $ok = fn (array $data) => Http::response(['code' => 0, 'message' => 'Success', 'data' => $data]);
        $line = fn (string $id, string $sku, string $status = 'TO_FULFILL') => ['id' => $id, 'sku_id' => '501', 'seller_sku' => $sku, 'package_status' => $status];
        Http::fake([
            'auth.tiktok-shops.com/api/v2/token/get*' => $ok(['access_token' => 'tt-1', 'refresh_token' => 'tt-r1', 'access_token_expire_in' => 1765600000, 'refresh_token_expire_in' => 1770000000]),
            'auth.tiktok-shops.com/api/v2/token/refresh*' => $ok(['access_token' => 'tt-2', 'refresh_token' => 'tt-r2', 'access_token_expire_in' => 1765700000, 'refresh_token_expire_in' => 1770000000]),
            'tiktok.test/authorization/202309/shops*' => $ok(['shops' => [['id' => '7495', 'name' => 'Kedai TikTok', 'cipher' => 'ROW_abc', 'region' => 'MY']]]),
            'tiktok.test/product/202502/products/search*' => $ok(['products' => [['id' => '900', 'skus' => [['id' => '501', 'seller_sku' => 'PEN-1']]]], 'next_page_token' => '']),
            'tiktok.test/product/202309/products/900/inventory/update*' => $ok([]),
            'tiktok.test/order/202309/orders/search*' => $ok(['next_page_token' => '', 'orders' => [
                ['id' => 'T1', 'status' => 'AWAITING_SHIPMENT', 'create_time' => 1764990000, 'line_items' => [$line('L1', 'PEN-1'), $line('L2', 'PEN-1'), $line('L3', 'PEN-1', 'CANCELLED')]],
                ['id' => 'T2', 'status' => 'ON_HOLD', 'create_time' => 1764990000, 'line_items' => [$line('L4', 'PEN-1')]],
                ['id' => 'T3', 'status' => 'UNPAID', 'create_time' => 1764990000, 'line_items' => [$line('L5', 'PEN-1')]],
            ]]),
        ]);

        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->post(route('products.store'), ['name' => 'Pen', 'sku' => 'PEN-1', 'quantity' => 10, 'low_stock_threshold' => 1, 'price' => 2]);
        $this->pen = Product::sole();
    }

    private function connect(): ChannelConnection
    {
        $location = $this->post(route('channels.connect', 'tiktok'))->headers->get('Location');
        $this->assertStringStartsWith('https://services.tiktokshop.com/open/authorize?service_id=7000&state=', $location);
        $this->get(route('channels.callback', ['tiktok', 'state' => session('channel_state.tiktok'), 'code' => 'auth-1']))->assertSessionHasNoErrors();

        return ChannelConnection::firstWhere('channel', 'tiktok');
    }

    public function test_connecting_finds_the_shop_and_its_listings(): void
    {
        $shop = $this->connect();

        $this->assertSame(['7495', 'Kedai TikTok', 'ROW_abc', 'tt-1'], [$shop->shop_id, $shop->shop_name, $shop->shop_cipher, $shop->access_token]);
        $this->assertSame(1765600000, $shop->access_expires_at->getTimestamp());
        $this->assertSame(['900', '501'], [$shop->listings()->sole()->item_id, $shop->listings()->sole()->variant_id]);
        $this->get(route('channels.index'))->assertSee('Kedai TikTok');
    }

    public function test_stock_changes_are_signed_and_sent(): void
    {
        $this->connect();
        $this->post(route('products.movements.store', $this->pen), ['reason' => 'sold', 'amount' => 3]);

        $push = Http::recorded(fn (Request $request) => str_contains($request->url(), 'inventory/update'))->sole()[0];
        $this->assertSame(['skus' => [['id' => '501', 'inventory' => [['quantity' => 7]]]]], $push->data());
        $this->assertTrue($push->hasHeader('x-tts-access-token', 'tt-1'));
        parse_str(parse_url($push->url(), PHP_URL_QUERY), $query);
        $base = 'tt-secret/product/202309/products/900/inventory/updateapp_keytt-keyshop_cipherROW_abctimestamp1765000000'.$push->body().'tt-secret';
        $this->assertSame(hash_hmac('sha256', $base, 'tt-secret'), $query['sign']);
    }

    public function test_paid_orders_count_once_one_unit_per_line(): void
    {
        $this->connect();
        $this->artisan('channels:sync')->expectsOutputToContain('TikTok Shop: recorded 2 sales')->assertSuccessful();
        $this->artisan('channels:sync')->expectsOutputToContain('TikTok Shop: recorded 0 sales')->assertSuccessful();

        // Two units from T1; the cancelled line, the order on hold and the unpaid order are skipped.
        $this->assertSame(8, $this->quantity($this->pen));
        $this->assertSame('TikTok Shop', StockMovement::where('channel', 'tiktok')->first()->byName());
    }

    public function test_tokens_are_renewed_before_they_run_out(): void
    {
        $shop = $this->connect();
        $shop->update(['access_expires_at' => now()->addHours(2)]);
        $this->artisan('channels:sync')->assertSuccessful();

        $this->assertSame(['tt-2', 1765700000], [$shop->fresh()->access_token, $shop->fresh()->access_expires_at->getTimestamp()]);
    }

    public function test_signature_wraps_the_secret_and_skips_the_access_token(): void
    {
        $sign = app(TikTokShopClient::class)->sign('/order/202309/orders/search', ['timestamp' => 1, 'app_key' => 'k', 'access_token' => 'x', 'sign' => 'old'], '{"a":1}');

        $this->assertSame(hash_hmac('sha256', 'tt-secret/order/202309/orders/searchapp_keyktimestamp1{"a":1}tt-secret', 'tt-secret'), $sign);
    }
}
