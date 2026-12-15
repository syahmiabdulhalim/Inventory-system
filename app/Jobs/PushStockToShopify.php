<?php

namespace App\Jobs;

use App\Models\Stock\Stock;
use App\Services\Shopify\ShopifyClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Sends one branch's number for one product to its Shopify location. */
class PushStockToShopify implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $stockId)
    {
        $this->afterCommit();
    }

    public function handle(ShopifyClient $shopify): void
    {
        $stock = Stock::with('branch', 'product')->find($this->stockId);
        $location = $stock?->branch->shopify_location_id;
        if (! ShopifyClient::enabled() || ! $location || $stock->product->trashed()) {
            return;
        }

        $product = $stock->product;
        if (! $product->shopify_inventory_item_id) {
            $product->shopify_inventory_item_id = $shopify->inventoryItemIdForSku($product->sku);
            $product->save();
        }
        if (! $product->shopify_inventory_item_id) {
            Log::info("Shopify has no product with SKU {$product->sku}; its stock is not synced.");

            return;
        }

        // Read the number now, not when the job was queued, so Shopify always gets the latest.
        $shopify->setAvailable($product->shopify_inventory_item_id, $location, $stock->fresh()->quantity);
    }
}
