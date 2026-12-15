<?php

namespace App\Services\Stock;

use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Services\Purchasing\Reorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Stock that sits on the shelf: nothing sold for a while, so money is tied up in it. */
class DeadStock
{
    public const DAYS = [30, 60, 90, 180, 365];

    public function __construct(private Reorder $reorder) {}

    /**
     * Stock at $branches with no sale in $days, the most money first. Stock that came in within
     * $days is left out: it has not had its chance yet.
     *
     * @param  Collection  $suggestFrom  branches whose sales may be shown as "sells at"
     * @return Collection<int, array{stock: Stock, last_sold: ?Carbon, value: ?float, sells_at: array<string, float>}>
     */
    public function rows(Collection $branches, int $days, Collection $suggestFrom): Collection
    {
        $since = now()->subDays($days);
        $latest = fn (array $reasons, bool $sale) => StockMovement::selectRaw('max(created_at)')
            ->whereColumn('stock_movements.product_id', 'stocks.product_id')->whereColumn('stock_movements.branch_id', 'stocks.branch_id')
            // Shopify sends a new total rather than a sale, so its drops count as sales (as in Reorder::dailySales).
            ->where(fn ($query) => $query->whereIn('reason', $reasons)
                ->when($sale, fn ($query) => $query->orWhere(fn ($query) => $query->where('reason', 'shopify')->where('change', '<', 0))));

        $stocks = Stock::with('product', 'branch')->whereIn('branch_id', $branches->pluck('id'))->where('quantity', '>', 0)
            ->whereHas('product')->where('created_at', '<=', $since)
            ->addSelect(['stocks.*', 'last_sold' => $latest(['sold'], true), 'last_in' => $latest(['received', 'opening', 'transfer_in', 'custom_in'], false)])
            ->get()
            ->filter(fn ($stock) => (! $stock->last_sold || Carbon::parse($stock->last_sold)->lt($since)) && (! $stock->last_in || Carbon::parse($stock->last_in)->lt($since)));

        // Where else the same products sell: moving them beats a sale price.
        $ids = $stocks->pluck('product_id')->unique()->values()->all();
        $selling = $suggestFrom->mapWithKeys(fn ($branch) => [$branch->id => $ids ? $this->reorder->dailySales($branch, $ids) : collect()]);

        return $stocks->map(fn ($stock) => [
            'stock' => $stock,
            'last_sold' => $stock->last_sold ? Carbon::parse($stock->last_sold) : null,
            'value' => $stock->product->cost_price === null ? null : $stock->quantity * (float) $stock->product->cost_price,
            'sells_at' => $suggestFrom->where('id', '!=', $stock->branch_id)
                ->mapWithKeys(fn ($branch) => [$branch->name => round((float) ($selling[$branch->id][$stock->product_id] ?? 0), 1)])
                ->filter(fn ($daily) => $daily > 0)->sortDesc()->all(),
        ])->sortByDesc(fn ($row) => [$row['value'] ?? -1, $row['stock']->quantity])->values();
    }
}
