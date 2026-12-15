<?php

namespace App\Services\Shopify;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Talks to the Shopify Admin GraphQL API as a Dev Dashboard app in the shop's own organization. */
class ShopifyClient
{
    public static function enabled(): bool
    {
        $config = config('services.shopify');

        return filled($config['store']) && filled($config['client_id']) && filled($config['client_secret']);
    }

    /** True when a webhook body really came from Shopify, signed with this app's client secret. */
    public static function verifyWebhook(string $body, ?string $hmac): bool
    {
        return static::enabled() && filled($hmac)
            && hash_equals(base64_encode(hash_hmac('sha256', $body, config('services.shopify.client_secret'), true)), $hmac);
    }

    /** @return array<string, string> location ID => name */
    public function locations(): array
    {
        $data = $this->query('{ locations(first: 100) { nodes { id name } } }');

        return collect($data['locations']['nodes'])->pluck('name', 'id')->all();
    }

    public function inventoryItemIdForSku(string $sku): ?string
    {
        $data = $this->query(
            'query ($q: String!) { productVariants(first: 1, query: $q) { nodes { sku inventoryItem { id } } } }',
            ['q' => 'sku:"'.addcslashes($sku, '"\\').'"'],
        );
        $variant = $data['productVariants']['nodes'][0] ?? null;

        // Shopify's search is loose, so check the match is exact.
        return $variant && $variant['sku'] === $sku ? $variant['inventoryItem']['id'] : null;
    }

    public function skuForInventoryItem(string $inventoryItemId): ?string
    {
        $data = $this->query('query ($id: ID!) { inventoryItem(id: $id) { sku } }', ['id' => $inventoryItemId]);

        return $data['inventoryItem']['sku'] ?? null;
    }

    /** Sets the "available" number at one location to exactly $quantity. */
    public function setAvailable(string $inventoryItemId, string $locationId, int $quantity): void
    {
        // changeFromQuantity null: this system's number wins, whatever Shopify had.
        $data = $this->query(
            'mutation ($input: InventorySetQuantitiesInput!, $key: String!) {
                inventorySetQuantities(input: $input) @idempotent(key: $key) { userErrors { field message code } }
            }',
            ['key' => (string) Str::uuid(), 'input' => [
                'name' => 'available',
                'reason' => 'correction',
                'quantities' => [[
                    'inventoryItemId' => $inventoryItemId,
                    'locationId' => $locationId,
                    'quantity' => $quantity,
                    'changeFromQuantity' => null,
                ]],
            ]],
        );

        if ($errors = $data['inventorySetQuantities']['userErrors']) {
            throw new RuntimeException('Shopify refused the stock update: '.collect($errors)->pluck('message')->implode(' '));
        }
    }

    public function subscribeToInventoryUpdates(string $url): void
    {
        $data = $this->query(
            'mutation ($url: String!) {
                webhookSubscriptionCreate(topic: INVENTORY_LEVELS_UPDATE, webhookSubscription: { uri: $url, format: JSON }) {
                    userErrors { field message }
                }
            }',
            ['url' => $url],
        );

        if ($errors = $data['webhookSubscriptionCreate']['userErrors']) {
            throw new RuntimeException('Shopify refused the webhook: '.collect($errors)->pluck('message')->implode(' '));
        }
    }

    public function query(string $query, array $variables = [], bool $retried = false): array
    {
        $config = config('services.shopify');
        $response = Http::withHeaders(['X-Shopify-Access-Token' => $this->token()])
            ->timeout(20)
            ->post("https://{$config['store']}/admin/api/{$config['api_version']}/graphql.json", array_filter([
                'query' => $query,
                'variables' => $variables ?: null,
            ]));

        // The token lasts 24 hours; get a new one once if Shopify no longer accepts it.
        if ($response->status() === 401 && ! $retried) {
            Cache::forget('shopify.token');

            return $this->query($query, $variables, true);
        }

        $response->throw();
        if ($errors = $response->json('errors')) {
            throw new RuntimeException('Shopify error: '.collect($errors)->pluck('message')->implode(' '));
        }

        return $response->json('data');
    }

    private function token(): string
    {
        return Cache::remember('shopify.token', now()->addHours(23), function () {
            $config = config('services.shopify');

            return Http::asForm()->timeout(20)->post("https://{$config['store']}/admin/oauth/access_token", [
                'grant_type' => 'client_credentials',
                'client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'],
            ])->throw()->json('access_token');
        });
    }
}
