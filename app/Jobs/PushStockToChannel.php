<?php

namespace App\Jobs;

use App\Models\Channels\ChannelListing;
use App\Models\Stock\Stock;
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
        $connection->marketplace()->setStock($connection, $listing, (int) $quantity);
        $listing->update(['error' => null]);
    }

    public function failed(\Throwable $e): void
    {
        ChannelListing::whereKey($this->listingId)->update(['error' => str($e->getMessage())->limit(250)->toString()]);
    }
}
