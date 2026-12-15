<?php

namespace App\Services\Walmart;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\Stock;
use App\Models\Walmart\WalmartOrderLine;
use App\Notifications\Alert;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Brings Walmart orders in as sales, and compares Walmart's numbers with ours. */
class WalmartSync
{
    public function __construct(private WalmartClient $walmart) {}

    /** @return array{0: int, 1: int} sales recorded, lines with a problem */
    public function importOrders(Branch $branch): array
    {
        // Look back a day past the newest order we have; lines already kept are skipped.
        $since = WalmartOrderLine::max('ordered_at');
        $since = $since ? Carbon::parse($since)->subDay() : now()->subDays(2);

        foreach ($this->walmart->ordersSince($since) as $order) {
            foreach ($order['orderLines']['orderLine'] ?? [] as $line) {
                $statuses = collect($line['orderLineStatuses']['orderLineStatus'] ?? [])->pluck('status');
                if ($statuses->isNotEmpty() && $statuses->every(fn ($status) => $status === 'Cancelled')) {
                    continue;
                }
                WalmartOrderLine::firstOrCreate(
                    ['purchase_order_id' => $order['purchaseOrderId'], 'line_number' => (string) $line['lineNumber']],
                    [
                        'sku' => $line['item']['sku'],
                        'quantity' => (int) $line['orderLineQuantity']['amount'],
                        'ordered_at' => Carbon::createFromTimestampMs($order['orderDate']),
                    ],
                );
            }
        }

        // Lines that failed before are tried again, so fixing the SKU or the count clears them.
        $recorded = 0;
        foreach (WalmartOrderLine::whereNull('stock_movement_id')->orderBy('ordered_at')->get() as $line) {
            $recorded += $this->record($line, $branch) ? 1 : 0;
        }

        return [$recorded, WalmartOrderLine::whereNull('stock_movement_id')->count()];
    }

    private function record(WalmartOrderLine $line, Branch $branch): bool
    {
        $product = Product::where('sku', $line->sku)->first();
        if (! $product) {
            return tap(false, fn () => $this->problem($line, "No product has the SKU {$line->sku}. Add it, or fix the SKU on Walmart."));
        }

        try {
            $movement = $product->stockAt($branch)->record('sold', $line->quantity, null, "Walmart order {$line->purchase_order_id}", null, 'walmart');
        } catch (ValidationException) {
            $have = $product->stockAt($branch)->quantity;

            return tap(false, fn () => $this->problem($line, "Walmart sold {$line->quantity} but {$branch->name} has {$have}. Record a stock count, then it is added."));
        }

        return tap(true, fn () => $line->update(['stock_movement_id' => $movement->id, 'problem' => null]));
    }

    /** Reads Walmart's number for each product. @return int how many differ from ours */
    public function checkQuantities(Branch $branch): int
    {
        // shortcut: one API call per product; switch to Walmart's inventory report past a few thousand SKUs.
        $stocks = Stock::where('branch_id', $branch->id)->whereHas('product')->with('product')->get();
        foreach ($stocks as $stock) {
            try {
                $theirs = $this->walmart->quantity($stock->product->sku, $branch->walmart_ship_node);
                $stock->forceFill(['walmart_quantity' => $theirs, 'walmart_checked_at' => now(), 'walmart_error' => null])->save();
            } catch (\Throwable $e) {
                $stock->forceFill(['walmart_error' => str($e->getMessage())->limit(250)->toString()])->save();
            }
        }

        return $stocks->filter(fn (Stock $stock) => $stock->walmart_quantity !== null && $stock->walmart_quantity !== Stock::forSale($stock->quantity))->count();
    }

    /** Notes why a line was not counted, and alerts people the first time only (it is retried every 15 minutes). */
    private function problem(WalmartOrderLine $line, string $problem): void
    {
        if ($line->problem === null) {
            Alert::toPermission('channels.view', 'Walmart order not counted', $problem, route('walmart.index'));
        }
        $line->update(['problem' => $problem]);
    }
}
