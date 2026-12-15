<?php

namespace App\Services\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelOrderLine;
use App\Models\Products\Product;
use App\Notifications\Alert;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Keeps a connected Shopee or Lazada shop in step: tokens, which listing is which product, and orders. */
class ChannelSync
{
    /** Renews the access token a day before it runs out. */
    public function refreshTokens(ChannelConnection $connection): void
    {
        if ($connection->access_expires_at?->isAfter(now()->addDay())) {
            return;
        }
        $connection->update($connection->marketplace()->refresh($connection) + ['last_error' => null]);
    }

    /** Matches marketplace listings to products by exact SKU. @return int products matched */
    public function matchListings(ChannelConnection $connection): int
    {
        $products = Product::pluck('id', 'sku');
        $seen = [];
        foreach ($connection->marketplace()->listings($connection) as $listing) {
            $productId = $products[$listing['sku']] ?? null;
            if (! $productId || isset($seen[$productId])) {
                continue; // no product with this SKU, or a second listing for it: the first one wins
            }
            $seen[$productId] = true;
            $connection->listings()->updateOrCreate(['product_id' => $productId], $listing + ['error' => null]);
        }
        // Listings that disappeared from the marketplace stop being updated.
        $connection->listings()->whereNotIn('product_id', array_keys($seen))->delete();
        $connection->update(['listings_synced_at' => now()]);

        return count($seen);
    }

    /** @return array{0: int, 1: int} sales recorded, lines still waiting */
    public function importOrders(ChannelConnection $connection): array
    {
        // Look back an hour past the last sync; lines already kept are skipped.
        $since = $connection->orders_synced_at?->copy()->subHour() ?? now()->subDays(2);
        $startedAt = now();
        foreach ($connection->marketplace()->orderLinesSince($connection, $since) as $line) {
            $connection->orderLines()->firstOrCreate(
                ['order_id' => $line['order_id'], 'line_key' => $line['line_key']],
                ['sku' => $line['sku'], 'quantity' => $line['quantity'], 'ordered_at' => Carbon::instance($line['ordered_at'])],
            );
        }
        $connection->update(['orders_synced_at' => $startedAt]);

        // Lines that failed before are tried again, so fixing the SKU or the count clears them.
        $recorded = 0;
        foreach ($connection->orderLines()->whereNull('stock_movement_id')->orderBy('ordered_at')->get() as $line) {
            $recorded += $this->record($connection, $line) ? 1 : 0;
        }

        return [$recorded, $connection->orderLines()->whereNull('stock_movement_id')->count()];
    }

    private function record(ChannelConnection $connection, ChannelOrderLine $line): bool
    {
        if (! $connection->branch) {
            return tap(false, fn () => $this->problem($line, 'Choose which branch sells on '.$connection->label().'.', $connection));
        }
        $product = Product::where('sku', $line->sku)->first();
        if (! $product) {
            return tap(false, fn () => $this->problem($line, "No product has the SKU {$line->sku}. Add it, or fix the SKU on {$connection->label()}.", $connection));
        }

        try {
            $movement = $product->stockAt($connection->branch)->record('sold', $line->quantity, null, $connection->label()." order {$line->order_id}", null, $connection->channel);
        } catch (ValidationException) {
            $have = $product->stockAt($connection->branch)->quantity;

            return tap(false, fn () => $this->problem($line, "{$connection->label()} sold {$line->quantity} but {$connection->branch->name} has {$have}. Record a stock count, then it is added.", $connection));
        }

        return tap(true, fn () => $line->update(['stock_movement_id' => $movement->id, 'problem' => null]));
    }

    /** Notes why a line was not counted, and alerts people the first time only (it is retried every 15 minutes). */
    private function problem(ChannelOrderLine $line, string $problem, ChannelConnection $connection): void
    {
        if ($line->problem === null) {
            Alert::toPermission('channels.view', $connection->label().' order not counted', $problem, route('channels.index'));
        }
        $line->update(['problem' => $problem]);
    }
}
