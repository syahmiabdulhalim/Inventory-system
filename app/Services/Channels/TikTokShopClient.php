<?php

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelListing;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TikTok Shop Partner API (202309; product search is 202502).
 * Signing and tokens follow the EcomPHP tiktokshop-php SDK; paths and fields follow the OpenAPI spec generated
 * from TikTok's docs. Not verified: the seller authorization URL (TIKTOK_SHOP_AUTH_URL) and that one order line item is one unit.
 */
class TikTokShopClient implements Marketplace
{
    private const AUTH_HOST = 'https://auth.tiktok-shops.com';

    public function enabled(): bool
    {
        return filled(config('services.tiktok_shop.app_key')) && filled(config('services.tiktok_shop.app_secret'))
            && filled(config('services.tiktok_shop.service_id'));
    }

    public function authorizeUrl(string $callback, string $state): string
    {
        // The redirect URL is the one set on the app in Partner Center, so $callback is not sent.
        return config('services.tiktok_shop.auth_url').'?'.http_build_query(['service_id' => config('services.tiktok_shop.service_id'), 'state' => $state]);
    }

    public function connect(array $callback): array
    {
        $tokens = $this->tokens('/api/v2/token/get', ['auth_code' => $callback['code'] ?? '', 'grant_type' => 'authorized_code']);
        $shop = collect($this->call('GET', '/authorization/202309/shops', [], [], $tokens['access_token'])['shops'] ?? [])->first()
            ?? throw new RuntimeException('TikTok Shop: this account has no shop.');

        return ['shop_id' => (string) $shop['id'], 'shop_name' => $shop['name'] ?? null, 'shop_cipher' => $shop['cipher']] + $tokens;
    }

    public function refresh(ChannelConnection $connection): array
    {
        return $this->tokens('/api/v2/token/refresh', ['refresh_token' => $connection->refresh_token, 'grant_type' => 'refresh_token']);
    }

    public function listings(ChannelConnection $connection): iterable
    {
        $token = '';
        do {
            $data = $this->shop($connection, 'POST', '/product/202502/products/search', ['page_size' => 100, 'page_token' => $token], (object) []);
            foreach ($data['products'] ?? [] as $product) {
                foreach ($product['skus'] ?? [] as $sku) {
                    yield ['item_id' => (string) $product['id'], 'variant_id' => (string) $sku['id'], 'sku' => (string) ($sku['seller_sku'] ?? '')];
                }
            }
            $token = $data['next_page_token'] ?? '';
        } while ($token !== '');
    }

    public function setStock(ChannelConnection $connection, ChannelListing $listing, int $quantity): void
    {
        // Without warehouse_id this sets the shop's only warehouse; shops with several warehouses need it.
        $data = $this->shop($connection, 'POST', "/product/202309/products/{$listing->item_id}/inventory/update", [], [
            'skus' => [['id' => $listing->variant_id, 'inventory' => [['quantity' => min($quantity, 99999)]]]],
        ]);
        if (! empty($data['errors'])) {
            throw new RuntimeException('TikTok Shop: '.($data['errors'][0]['message'] ?? 'stock not updated'));
        }
    }

    public function orderLinesSince(ChannelConnection $connection, \DateTimeInterface $since): iterable
    {
        $token = '';
        do {
            $data = $this->shop($connection, 'POST', '/order/202309/orders/search',
                ['page_size' => 100, 'sort_field' => 'update_time', 'sort_order' => 'ASC', 'page_token' => $token],
                ['update_time_ge' => Carbon::instance($since)->getTimestamp()]);
            foreach ($data['orders'] ?? [] as $order) {
                // ON_HOLD is TikTok's cancel window after payment; the order comes back once it moves on.
                if (in_array($order['status'] ?? '', ['UNPAID', 'ON_HOLD', 'CANCELLED'], true)) {
                    continue;
                }
                foreach ($order['line_items'] ?? [] as $item) {
                    if (($item['package_status'] ?? '') === 'CANCELLED') {
                        continue;
                    }
                    yield [
                        'order_id' => (string) $order['id'],
                        'line_key' => (string) $item['id'],
                        'sku' => (string) ($item['seller_sku'] ?? ''),
                        'quantity' => 1, // each line item is one unit; there is no quantity field
                        'ordered_at' => Carbon::createFromTimestamp($order['create_time']),
                    ];
                }
            }
            $token = $data['next_page_token'] ?? '';
        } while ($token !== '');
    }

    private function tokens(string $path, array $params): array
    {
        $response = Http::acceptJson()->timeout(30)->get(self::AUTH_HOST.$path, $params + [
            'app_key' => config('services.tiktok_shop.app_key'), 'app_secret' => config('services.tiktok_shop.app_secret'),
        ]);
        $data = $this->unwrap($response);

        // TikTok gives expiry as a moment (Unix seconds), not a duration.
        return [
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'],
            'access_expires_at' => Carbon::createFromTimestamp($data['access_token_expire_in']),
            'refresh_expires_at' => Carbon::createFromTimestamp($data['refresh_token_expire_in']),
        ];
    }

    private function shop(ChannelConnection $connection, string $method, string $path, array $query, array|object $body = []): array
    {
        return $this->call($method, $path, $query + ['shop_cipher' => $connection->shop_cipher], $body, $connection->access_token);
    }

    private function call(string $method, string $path, array $query, array|object $body, string $token): array
    {
        $query = array_filter($query, fn ($value) => $value !== '' && $value !== null)
            + ['app_key' => config('services.tiktok_shop.app_key'), 'timestamp' => now()->getTimestamp()];
        $json = $method === 'GET' ? '' : json_encode($body);
        $query['sign'] = $this->sign($path, $query, $json);

        $request = Http::acceptJson()->timeout(30)->withHeaders(['x-tts-access-token' => $token]);
        $url = config('services.tiktok_shop.host').$path.'?'.http_build_query($query);
        $response = $method === 'GET' ? $request->get($url) : $request->withBody($json, 'application/json')->post($url);

        return $this->unwrap($response);
    }

    private function unwrap(Response $response): array
    {
        $json = $response->json() ?? [];
        if ($response->failed() || (int) ($json['code'] ?? -1) !== 0) {
            throw new RuntimeException('TikTok Shop: '.($json['message'] ?? 'HTTP '.$response->status()));
        }

        return (array) ($json['data'] ?? []);
    }

    /** secret + path + sorted key/value pairs + body + secret, HMAC-SHA256 with the secret, lowercase hex. */
    public function sign(string $path, array $query, string $body): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query, SORT_STRING);
        $base = $path;
        foreach ($query as $key => $value) {
            $base .= $key.$value;
        }
        $secret = (string) config('services.tiktok_shop.app_secret');

        return hash_hmac('sha256', $secret.$base.$body.$secret, $secret);
    }
}
