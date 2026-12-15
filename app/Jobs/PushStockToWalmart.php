<?php

namespace App\Jobs;

use App\Models\Stock\Stock;
use App\Notifications\Alert;
use App\Services\Walmart\WalmartClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends the Walmart branch's number for one product to Walmart. */
class PushStockToWalmart implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $stockId)
    {
        $this->afterCommit();
    }

    public function handle(WalmartClient $walmart): void
    {
        $stock = Stock::with('branch', 'product')->find($this->stockId);
        if (! WalmartClient::enabled() || ! $stock?->branch->walmart_linked || $stock->product->trashed()) {
            return;
        }

        // Read the number now, not when the job was queued, so Walmart always gets the latest.
        $quantity = Stock::forSale($stock->fresh()->quantity);
        $walmart->setQuantity($stock->product->sku, $stock->branch->walmart_ship_node, $quantity);
        $stock->forceFill(['walmart_quantity' => $quantity, 'walmart_checked_at' => now(), 'walmart_error' => null])->save();
    }

    public function failed(\Throwable $e): void
    {
        // Shown on the Walmart page so someone can act on it.
        $stock = Stock::with('product')->find($this->stockId);
        if ($stock && $stock->walmart_error === null) {
            Alert::toPermission('channels.view', 'Stock not sent to Walmart', "{$stock->product->name}: {$e->getMessage()}", route('walmart.index'), 'critical');
        }
        $stock?->forceFill(['walmart_error' => str($e->getMessage())->limit(250)->toString()])->save();
    }
}
