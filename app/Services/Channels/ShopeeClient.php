<?php

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelListing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Shopee Open Platform v2.
 * Signing and tokens follow the shoapi SDK. Product and order field names are from Shopee's v2 reference
 * as remembered, not read: check them in the sandbox (SHOPEE_HOST=https://partner.test-stable.shopeemobile.com).
 */
class ShopeeClient implements Marketplace
{
    public function enabled(): bool
    {
        return filled(config('services.shopee.partner_id')) && filled(config('services.shopee.partner_key'));
    }

    public function authorizeUrl(string $callback, string $state): string
    {
        $path = '/api/v2/shop/auth_partner';

        return config('services.shopee.host').$path.'?'.http_build_query($this->signed($path) + [
            // Shopee sends the seller back here with code and shop_id added; state rides along in the URL.
            'redirect' => $callback.'?'.http_build_query(['state' => $state]),
        ]);
    }

    public function connect(array $callback): array
    {
        $shopId = (int) ($callback['shop_id'] ?? 0);
        $tokens = $this->tokens('/api/v2/auth/token/get', ['code' => $callback['code'] ?? '', 'shop_id' => $shopId]);
        $name = rescue(fn () => $this->call('GET', '/api/v2/shop/get_shop_info', [], $tokens['access_token'], $shopId)['shop_name'] ?? null, null, false);

        return ['shop_id' => (string) $shopId, 'shop_name' => $name] + $tokens;
    }

    public function refresh(ChannelConnection $connection): array
    {
        return $this->tokens('/api/v2/auth/access_token/get', ['refresh_token' => $connection->refresh_token, 'shop_id' => (int) $connection->shop_id]);
    }

    public function listings(ChannelConnection $connection): iterable
    {
        $offset = 0;
        do {
            $page = $this->shop($connection, 'GET', '/api/v2/product/get_item_list', ['offset' => $offset, 'page_size' => 50, 'item_status' => 'NORMAL']);
            $ids = collect($page['item'] ?? [])->pluck('item_id');
            if ($ids->isNotEmpty()) {
                $items = $this->shop($connection, 'GET', '/api/v2/product/get_item_base_info', ['item_id_list' => $ids->implode(',')])['item_list'] ?? [];
                foreach ($items as $item) {
                    if (! ($item['has_model'] ?? false)) {
                        // An item without variations is updated as model 0.
                        yield ['item_id' => (string) $item['item_id'], 'variant_id' => '0', 'sku' => (string) ($item['item_sku'] ?? '')];

                        continue;
                    }
                    $models = $this->shop($connection, 'GET', '/api/v2/product/get_model_list', ['item_id' => $item['item_id']])['model'] ?? [];
                    foreach ($models as $model) {
                        yield ['item_id' => (string) $item['item_id'], 'variant_id' => (string) $model['model_id'], 'sku' => (string) ($model['model_sku'] ?? '')];
                    }
                }
            }
            $offset = $page['next_offset'] ?? 0;
        } while ($page['has_next_page'] ?? false);
    }

    public function setStock(ChannelConnection $connection, ChannelListing $listing, int $quantity): void
    {
        $this->shop($connection, 'POST', '/api/v2/product/update_stock', [
            'item_id' => (int) $listing->item_id,
            'stock_list' => [['model_id' => (int) $listing->variant_id, 'seller_stock' => [['stock' => $quantity]]]],
        ]);
    }

    public function orderLinesSince(ChannelConnection $connection, \DateTimeInterface $since): iterable
    {
        // Shopee allows at most 15 days per request.
        $from = max(Carbon::instance($since)->getTimestamp(), now()->subDays(15)->getTimestamp() + 60);
        $cursor = '';
        do {
            $page = $this->shop($connection, 'GET', '/api/v2/order/get_order_list', [
                'time_range_field' => 'update_time', 'time_from' => $from, 'time_to' => now()->getTimestamp(),
                'page_size' => 50, 'cursor' => $cursor,
            ]);
            $numbers = collect($page['order_list'] ?? [])->pluck('order_sn');
            if ($numbers->isNotEmpty()) {
                $orders = $this->shop($connection, 'GET', '/api/v2/order/get_order_detail', [
                    'order_sn_list' => $numbers->implode(','), 'response_optional_fields' => 'item_list',
                ])['order_list'] ?? [];
                foreach ($orders as $order) {
                    // Unpaid orders come back later as paid; cancelled ones never take stock.
                    if (in_array($order['order_status'] ?? '', ['UNPAID', 'CANCELLED', 'IN_CANCEL'], true)) {
                        continue;
                    }
                    foreach ($order['item_list'] ?? [] as $item) {
                        yield [
                            'order_id' => (string) $order['order_sn'],
                            'line_key' => $item['item_id'].'-'.($item['model_id'] ?? 0),
                            'sku' => (string) (($item['model_sku'] ?? '') ?: ($item['item_sku'] ?? '')),
                            'quantity' => (int) $item['model_quantity_purchased'],
                            'ordered_at' => Carbon::createFromTimestamp($order['create_time']),
                        ];
                    }
                }
            }
            $cursor = $page['next_cursor'] ?? '';
        } while ($page['more'] ?? false);
    }

    private function tokens(string $path, array $body): array
    {
        $response = $this->call('POST', $path, ['partner_id' => (int) config('services.shopee.partner_id')] + $body);

        return [
            'access_token' => $response['access_token'],
            'refresh_token' => $response['refresh_token'],
            'access_expires_at' => now()->addSeconds((int) $response['expire_in']),
            // Shopee refresh tokens last 30 days and are replaced on every refresh.
            'refresh_expires_at' => now()->addDays(30),
        ];
    }

    private function shop(ChannelConnection $connection, string $method, string $path, array $params): array
    {
        return $this->call($method, $path, $params, $connection->access_token, (int) $connection->shop_id);
    }

    /** Signs and sends one call; Shopee puts errors in the body with HTTP 200 as often as not. */
    private function call(string $method, string $path, array $params, ?string $token = null, ?int $shopId = null): array
    {
        $url = config('services.shopee.host').$path.'?'.http_build_query($this->signed($path, $token, $shopId));
        $request = Http::acceptJson()->timeout(30);
        $response = $method === 'GET' ? $request->get($url.'&'.http_build_query($params)) : $request->post($url, $params);
        $json = $response->json() ?? [];

        if ($response->failed() || filled($json['error'] ?? null)) {
            throw new RuntimeException('Shopee: '.($json['message'] ?? $json['error'] ?? 'HTTP '.$response->status()));
        }

        return array_key_exists('response', $json) ? (array) $json['response'] : $json;
    }

    /** partner_id + path + timestamp (+ access_token + shop_id for shop calls), HMAC-SHA256 with the partner key, lowercase hex. */
    private function signed(string $path, ?string $token = null, ?int $shopId = null): array
    {
        $partnerId = (int) config('services.shopee.partner_id');
        $time = now()->getTimestamp();
        $base = $partnerId.$path.$time.($token ?? '').($shopId ?? '');

        return array_filter([
            'partner_id' => $partnerId,
            'timestamp' => $time,
            'access_token' => $token,
            'shop_id' => $shopId,
            'sign' => hash_hmac('sha256', $base, (string) config('services.shopee.partner_key')),
        ], fn ($value) => $value !== null);
    }
}
