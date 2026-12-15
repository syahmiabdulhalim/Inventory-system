<?php

namespace App\Services\Walmart;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Talks to the Walmart Marketplace API with one seller's own Client ID and secret. */
class WalmartClient
{
    public static function enabled(): bool
    {
        return filled(config('services.walmart.client_id')) && filled(config('services.walmart.client_secret'));
    }

    /** Walmart's number for one SKU, or null when Walmart has no such item. */
    public function quantity(string $sku, ?string $shipNode): ?int
    {
        try {
            $response = $this->request()->get('/v3/inventory', array_filter(['sku' => $sku, 'shipNode' => $shipNode]))->throw();
        } catch (RequestException $e) {
            if ($e->response->status() === 404) {
                return null;
            }
            throw $e;
        }

        return (int) $response->json('quantity.amount');
    }

    /** Sets Walmart's number for one SKU; it replaces whatever Walmart had. */
    public function setQuantity(string $sku, ?string $shipNode, int $quantity): void
    {
        $this->request()
            ->withQueryParameters(array_filter(['sku' => $sku, 'shipNode' => $shipNode]))
            ->put('/v3/inventory', ['sku' => $sku, 'quantity' => ['unit' => 'EACH', 'amount' => $quantity]])
            ->throw();
    }

    /**
     * Orders created since a time, one page at a time.
     *
     * @return \Generator<array> each Walmart order
     */
    public function ordersSince(\DateTimeInterface $since): \Generator
    {
        $path = '/v3/orders?'.http_build_query(['createdStartDate' => $since->format('Y-m-d\TH:i:s\Z'), 'limit' => 100]);

        while ($path) {
            $list = $this->request()->get($path)->throw()->json('list');
            yield from $list['elements']['order'] ?? [];

            // nextCursor is a ready-made query string such as "?limit=100&soIndex=…".
            $cursor = $list['meta']['nextCursor'] ?? null;
            $path = $cursor ? '/v3/orders'.$cursor : null;
        }
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config('services.walmart.base_url'))
            ->acceptJson()
            ->timeout(30)
            ->withHeaders($this->headers() + ['WM_SEC.ACCESS_TOKEN' => $this->token()]);
    }

    private function headers(): array
    {
        return ['WM_SVC.NAME' => 'Walmart Marketplace', 'WM_QOS.CORRELATION_ID' => (string) Str::uuid()];
    }

    /** Walmart tokens last 15 minutes; keep one for 14. */
    private function token(): string
    {
        return Cache::remember('walmart.token', now()->addMinutes(14), fn () => Http::baseUrl(config('services.walmart.base_url'))
            ->acceptJson()->asForm()->timeout(30)
            ->withBasicAuth(config('services.walmart.client_id'), config('services.walmart.client_secret'))
            ->withHeaders($this->headers())
            ->post('/v3/token', ['grant_type' => 'client_credentials'])
            ->throw()->json('access_token'));
    }
}
