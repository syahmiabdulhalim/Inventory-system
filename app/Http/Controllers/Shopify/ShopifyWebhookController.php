<?php

namespace App\Http\Controllers\Shopify;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Services\Shopify\ShopifyClient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Shopify calls this when stock changes there: a sale, a restock or a manual edit. */
class ShopifyWebhookController extends Controller
{
    public function __invoke(Request $request, ShopifyClient $shopify)
    {
        abort_unless(ShopifyClient::verifyWebhook($request->getContent(), $request->header('X-Shopify-Hmac-Sha256')), 401);

        $data = $request->json();
        if ($request->header('X-Shopify-Topic') !== 'inventory_levels/update' || ! is_int($data->get('available'))) {
            return response()->noContent();
        }

        $branch = Branch::where('shopify_location_id', 'gid://shopify/Location/'.$data->get('location_id'))->first();
        $itemId = 'gid://shopify/InventoryItem/'.$data->get('inventory_item_id');
        $product = $branch ? $this->product($itemId, $shopify) : null;
        if (! $product) {
            return response()->noContent();
        }

        // Webhooks can arrive out of order; an older one must not undo a newer one.
        $stock = $product->stockAt($branch);
        $updatedAt = Carbon::parse($data->get('updated_at'))->utc();
        if ($stock->shopify_updated_at && $updatedAt->lte($stock->shopify_updated_at)) {
            return response()->noContent();
        }

        // Shopify can sell more than it has; this system never goes below 0.
        $available = $data->get('available');
        if (max(0, $available) !== $stock->quantity) {
            $stock->record('shopify', max(0, $available), null, $available < 0 ? "Shopify showed {$available}." : null);
        }
        $stock->forceFill(['shopify_updated_at' => $updatedAt])->save();

        return response()->noContent();
    }

    private function product(string $itemId, ShopifyClient $shopify): ?Product
    {
        $product = Product::where('shopify_inventory_item_id', $itemId)->first();
        if ($product) {
            return $product;
        }

        $sku = $shopify->skuForInventoryItem($itemId);
        $product = $sku ? Product::where('sku', $sku)->first() : null;
        $product?->forceFill(['shopify_inventory_item_id' => $itemId])->save();

        return $product;
    }
}
