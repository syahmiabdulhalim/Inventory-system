<?php

namespace App\Services\Stock;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\Stock;
use App\Services\Purchasing\Reorder;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Stock to move between branches before buying more. A branch at or below its reorder point takes from
 * branches holding more than they need; a giver keeps its reorder point plus "each order should last"
 * days of its own sales (Settings, Reordering), so giving never makes it reorder. Products already on
 * order at the branch that needs them are left to that order.
 */
class Rebalance
{
    public function __construct(private Reorder $reorder) {}

    /** @return Collection<int, array{product: Product, from: Branch, to: Branch, amount: int}> */
    public function suggestions(?Branch $from = null): Collection
    {
        $branches = Branch::all()->keyBy('id');
        if ($branches->count() < 2) {
            return collect();
        }
        $cover = (int) Settings::get('reorder.cover_days');
        $stocks = Stock::whereHas('product', fn ($product) => $product->withoutTrashed())->get()->groupBy('product_id')
            ->filter(fn ($atBranches) => $atBranches->contains(fn (Stock $stock) => $stock->quantity <= $stock->low_stock_threshold));
        if ($stocks->isEmpty()) {
            return collect();
        }
        $daily = $branches->map(fn (Branch $branch) => $this->reorder->dailySales($branch, $stocks->keys()->all()));
        $onOrder = $branches->map(fn (Branch $branch) => $this->reorder->onOrder($branch));
        $products = Product::whereIn('id', $stocks->keys())->get()->keyBy('id');

        $moves = collect();
        foreach ($stocks as $productId => $atBranches) {
            $spare = $atBranches->mapWithKeys(fn (Stock $stock) => [$stock->branch_id => $stock->quantity - $stock->low_stock_threshold
                - (int) ceil(($daily[$stock->branch_id][$productId] ?? 0) * $cover)])->filter(fn ($n) => $n > 0);
            $needs = $atBranches->filter(fn (Stock $stock) => $stock->quantity <= $stock->low_stock_threshold && ! ($onOrder[$stock->branch_id][$productId] ?? 0))
                ->sortBy(fn (Stock $stock) => $stock->quantity - $stock->low_stock_threshold); // emptiest first

            foreach ($needs as $need) {
                // As much as an order would bring; moving takes no supplier days.
                $want = $this->reorder->quantity($need->quantity, $need->low_stock_threshold, 0, $daily[$need->branch_id][$productId] ?? 0, 0);
                foreach ($spare->sortDesc() as $branchId => $n) {
                    if ($want <= 0) {
                        break;
                    }
                    $amount = min($want, $spare[$branchId]);
                    $moves->push(['product' => $products[$productId], 'from' => $branches[$branchId], 'to' => $branches[$need->branch_id], 'amount' => $amount]);
                    $spare[$branchId] -= $amount;
                    $want -= $amount;
                }
                $spare = $spare->filter(fn ($n) => $n > 0);
            }
        }

        return $moves->when($from, fn ($moves) => $moves->filter(fn ($move) => $move['from']->is($from)))
            ->sortBy(fn ($move) => $move['product']->name)->values();
    }
}
