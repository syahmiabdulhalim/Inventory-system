<?php

namespace App\Jobs;

use App\Models\Channels\ChannelListing;
use App\Models\Stock\Stock;
use App\Notifications\Alert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends one product's number at the connected branch to Shopee or Lazada. */
class PushStockToChannel implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $listingId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        $listing = ChannelListing::with('connection.branch')->find($this->listingId);
        $connection = $listing?->connection;
        if (! $connection?->branch || ! $connection->marketplace()->enabled()) {
            return;
        }

        // Read the number now, not when the job was queued, so the marketplace always gets the latest.
        $quantity = Stock::where(['branch_id' => $connection->branch_id, 'product_id' => $listing->product_id])->value('quantity');
        $connection->marketplace()->setStock($connection, $listing, Stock::forSale((int) $quantity));
        $listing->update(['error' => null]);
    }

    public function failed(\Throwable $e): void
    {
        $listing = ChannelListing::with('product', 'connection')->find($this->listingId);
        if ($listing && $listing->error === null) {
            Alert::toPermission('channels.view', "Stock not sent to {$listing->connection->label()}", "{$listing->product->name}: {$e->getMessage()}", route('channels.index'), 'critical');
        }
        $listing?->update(['error' => str($e->getMessage())->limit(250)->toString()]);
    }
}
