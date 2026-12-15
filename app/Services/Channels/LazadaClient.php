<?php

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelListing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lazada Open Platform. Signing, hosts, auth and order items follow Lazada's developer guide.
 * /auth/token/refresh and /products/get field names are not verified: check them with a test app.
 */
class LazadaClient implements Marketplace
{
    private const AUTH_HOST = 'https://auth.lazada.com/rest';

    public function enabled(): bool
    {
        return filled(config('services.lazada.app_key')) && filled(config('services.lazada.app_secret'));
    }

    public function authorizeUrl(string $callback, string $state): string
    {
        // redirect_uri must match the callback URL set in the Lazada app console exactly.
        return 'https://auth.lazada.com/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'force_auth' => 'true', 'redirect_uri' => $callback,
            'client_id' => config('services.lazada.app_key'), 'state' => $state,
        ]);
    }

    public function connect(array $callback): array
    {
        $response = $this->call('GET', '/auth/token/create', ['code' => $callback['code'] ?? ''], host: self::AUTH_HOST);
        $seller = collect($response['country_user_info'] ?? [])->first() ?? [];

        return ['shop_id' => (string) ($seller['seller_id'] ?? $response['account'] ?? ''), 'shop_name' => $response['account'] ?? null] + $this->tokens($response);
    }

    public function refresh(ChannelConnection $connection): array
    {
        return $this->tokens($this->call('GET', '/auth/token/refresh', ['refresh_token' => $connection->refresh_token], host: self::AUTH_HOST));
    }

    public function listings(ChannelConnection $connection): iterable
    {
        $offset = 0;
        do {
            $data = $this->call('GET', '/products/get', ['filter' => 'all', 'offset' => $offset, 'limit' => 50], $connection->access_token)['data'] ?? [];
            foreach ($data['products'] ?? [] as $product) {
                foreach ($product['skus'] ?? [] as $sku) {
                    yield ['item_id' => (string) $product['item_id'], 'variant_id' => (string) ($sku['SkuId'] ?? ''), 'sku' => (string) ($sku['SellerSku'] ?? '')];
                }
            }
            $offset += 50;
        } while ($offset < (int) ($data['total_products'] ?? 0));
    }

    public function setStock(ChannelConnection $connection, ChannelListing $listing, int $quantity): void
    {
        // Lazada wants ItemId and SkuId; SellerSku alone is not unique there.
        $sku = '<ItemId>'.e($listing->item_id).'</ItemId><SkuId>'.e($listing->variant_id).'</SkuId>'
            .'<SellerSku>'.e($listing->sku).'</SellerSku><SellableQuantity>'.$quantity.'</SellableQuantity>';
        $this->call('POST', '/product/stock/sellable/update', ['payload' => "<Request><Product><Skus><Sku>{$sku}</Sku></Skus></Product></Request>"], $connection->access_token);
    }

    public function orderLinesSince(ChannelConnection $connection, \DateTimeInterface $since): iterable
    {
        $offset = 0;
        do {
            $data = $this->call('GET', '/orders/get', [
                'update_after' => Carbon::instance($since)->toIso8601String(), 'sort_by' => 'updated_at', 'sort_direction' => 'ASC',
                'offset' => $offset, 'limit' => 100,
            ], $connection->access_token)['data'] ?? [];
            $orders = collect($data['orders'] ?? [])->keyBy('order_id');

            foreach ($orders->keys()->chunk(50) as $ids) {
                $items = $this->call('GET', '/orders/items/get', ['order_ids' => '['.$ids->implode(',').']'], $connection->access_token)['data'] ?? [];
                foreach ($items as $order) {
                    foreach ($order['order_items'] ?? [] as $item) {
                        // Each order item is one unit. Unpaid ones come back later as paid.
                        if (in_array($item['status'] ?? '', ['unpaid', 'canceled', 'cancelled'], true)) {
                            continue;
                        }
                        yield [
                            'order_id' => (string) $order['order_id'],
                            'line_key' => (string) $item['order_item_id'],
                            'sku' => (string) $item['sku'],
                            'quantity' => 1,
                            'ordered_at' => Carbon::parse($orders[$order['order_id']]['created_at'] ?? $item['created_at'] ?? 'now'),
                        ];
                    }
                }
            }
            $offset += 100;
        } while ($offset < (int) ($data['count'] ?? 0));
    }

    private function tokens(array $response): array
    {
        return [
            'access_token' => $response['access_token'],
            'refresh_token' => $response['refresh_token'],
            'access_expires_at' => now()->addSeconds((int) $response['expires_in']),
            'refresh_expires_at' => now()->addSeconds((int) ($response['refresh_expires_in'] ?? 0)),
        ];
    }

    /** Lazada answers HTTP 200 with code "0" on success and anything else on failure. */
    private function call(string $method, string $path, array $params, ?string $token = null, ?string $host = null): array
    {
        $params = $this->signed($path, $params + array_filter(['access_token' => $token]));
        $url = ($host ?? config('services.lazada.host')).$path;
        $request = Http::acceptJson()->timeout(30);
        $response = $method === 'GET' ? $request->get($url, $params) : $request->asForm()->post($url, $params);
        $json = $response->json() ?? [];

        if ($response->failed() || (string) ($json['code'] ?? '0') !== '0') {
            throw new RuntimeException('Lazada: '.($json['message'] ?? $json['code'] ?? 'HTTP '.$response->status()));
        }

        return $json;
    }

    /** path + every key and value sorted by key, HMAC-SHA256 with the app secret, uppercase hex. */
    public function signed(string $path, array $params): array
    {
        $params += ['app_key' => config('services.lazada.app_key'), 'sign_method' => 'sha256', 'timestamp' => (string) now()->getTimestampMs()];
        ksort($params, SORT_STRING);
        $base = $path;
        foreach ($params as $key => $value) {
            if ($value !== null && $value !== '') {
                $base .= $key.$value;
            }
        }

        return $params + ['sign' => strtoupper(hash_hmac('sha256', $base, (string) config('services.lazada.app_secret')))];
    }
}
