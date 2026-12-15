<?php

namespace App\Services\Purchasing;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\PurchaseOrderLine;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Notifications\Alert;
use App\Services\Stock\Rebalance;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reorder points from real sales, and how much to order:
 *   reorder point = sold per day × (days the supplier takes + safety days)
 *   order amount  = enough for that plus "days an order should last", minus stock and what is already on order.
 */
class Reorder
{
    /** product_id => units sold per day at the branch, over the last history days. */
    public function dailySales(Branch $branch, ?array $productIds = null): Collection
    {
        $days = (int) Settings::get('reorder.history_days');

        return StockMovement::where('branch_id', $branch->id)->where('created_at', '>=', now()->subDays($days))
            // Shopify sends a new total rather than a sale, so its drops count as sales.
            ->where(fn ($query) => $query->where('reason', 'sold')->orWhere(fn ($query) => $query->where('reason', 'shopify')->where('change', '<', 0)))
            ->when($productIds !== null, fn ($query) => $query->whereIn('product_id', $productIds))
            ->groupBy('product_id')->selectRaw('product_id, -sum(change) as sold')->pluck('sold', 'product_id')
            ->map(fn ($sold) => $sold / $days);
    }

    /** Average days from ordered to all arrived, over the supplier's last 5 orders; the setting until there are any. */
    public function leadDays(?int $supplierId): float
    {
        $days = PurchaseOrder::where('supplier_id', $supplierId)->whereNotNull('ordered_at')->whereNotNull('received_at')
            ->latest('received_at')->limit(5)->get(['ordered_at', 'received_at'])
            ->map(fn ($order) => max(0, $order->ordered_at->diffInHours($order->received_at)) / 24);

        return $days->isEmpty() ? (float) Settings::get('reorder.lead_days') : round($days->avg(), 1);
    }

    /** product_id => units still to arrive at the branch on open orders, drafts included. */
    public function onOrder(Branch $branch): Collection
    {
        return PurchaseOrderLine::whereHas('purchaseOrder', fn ($order) => $order->where('branch_id', $branch->id)->whereIn('status', ['draft', 'ordered', 'partial']))
            ->groupBy('product_id')->selectRaw('product_id, sum(quantity - received) as remaining')->pluck('remaining', 'product_id')->map(fn ($n) => (int) $n);
    }

    public function point(float $daily, float $leadDays): int
    {
        return (int) ceil($daily * ($leadDays + (int) Settings::get('reorder.safety_days')));
    }

    /** How many to order. Without sales history: back to twice the reorder point. */
    public function quantity(int $inStock, int $reorderPoint, int $onOrder, float $daily, float $leadDays): int
    {
        $target = $daily > 0
            ? (int) ceil($daily * ($leadDays + (int) Settings::get('reorder.safety_days') + (int) Settings::get('reorder.cover_days')))
            : $reorderPoint * 2;

        return max(1, $target - $inStock - $onOrder);
    }

    /**
     * Sets reorder points from sales, for products old enough to have a history and sold at least once in it.
     * Products with reorder_auto off, new products and products with no sales keep their number.
     */
    public function updatePoints(): int
    {
        $changed = 0;
        $since = now()->subDays((int) Settings::get('reorder.history_days'));
        foreach (Branch::all() as $branch) {
            $daily = $this->dailySales($branch);
            $leads = [];
            Stock::where('branch_id', $branch->id)->where('reorder_auto', true)->whereIn('product_id', $daily->keys())
                ->whereHas('product', fn ($product) => $product->withoutTrashed()->where('created_at', '<=', $since))
                ->with('product:id,supplier_id')->get()
                ->each(function (Stock $stock) use ($daily, &$leads, &$changed) {
                    $lead = $leads[$stock->product->supplier_id ?? 0] ??= $this->leadDays($stock->product->supplier_id);
                    $point = $this->point($daily[$stock->product_id], $lead);
                    if ($point !== $stock->low_stock_threshold) {
                        $stock->update(['low_stock_threshold' => $point]);
                        $changed++;
                    }
                });
        }

        return $changed;
    }

    /**
     * One draft order per supplier and branch for what is at or below its reorder point, counting what is
     * already on order. Products on an open order already, and products without a supplier, are left out.
     * What another branch can spare is taken off first: moving is cheaper than buying (Rebalance).
     *
     * @return array{0: Collection<int, PurchaseOrder>, 1: int} the new drafts, and how many products had no supplier
     */
    public function draftOrders(?Branch $only = null): array
    {
        $drafts = collect();
        [$noSupplier, $moving] = [0, 0];
        $spare = (new Rebalance($this))->suggestions()->groupBy(fn ($move) => $move['to']->id.'-'.$move['product']->id)->map->sum('amount');
        foreach ($only ? [$only] : Branch::all() as $branch) {
            $onOrder = $this->onOrder($branch);
            $due = Product::atBranch($branch)->whereNotIn('products.id', $onOrder->keys())
                ->whereColumn('stocks.quantity', '<=', 'stocks.low_stock_threshold')->get();
            $noSupplier += $due->whereNull('supplier_id')->count();
            $daily = $this->dailySales($branch, $due->pluck('id')->all());

            foreach ($due->whereNotNull('supplier_id')->groupBy('supplier_id') as $supplierId => $products) {
                $lead = $this->leadDays($supplierId);
                $lines = $products->map(fn ($product) => [
                    'product_id' => $product->id,
                    'quantity' => $this->quantity($product->quantity, $product->low_stock_threshold, 0, $daily[$product->id] ?? 0, $lead)
                        - ($spare[$branch->id.'-'.$product->id] ?? 0),
                    'unit_cost' => $product->cost_price ?? 0,
                ])->filter(fn ($line) => $line['quantity'] > 0);
                $moving += $products->count() - $lines->count();
                if ($lines->isEmpty()) {
                    continue;
                }
                $drafts->push(DB::transaction(function () use ($branch, $supplierId, $lines) {
                    $order = PurchaseOrder::create([
                        'supplier_id' => $supplierId, 'branch_id' => $branch->id, 'status' => 'draft',
                        'note' => 'Made automatically on '.now(config('app.shop_timezone'))->format('j M Y').' from the reorder list. Check the amounts, then mark it as ordered.',
                    ]);
                    $order->lines()->createMany($lines->values());

                    return $order;
                }));
            }
        }

        if ($drafts->isNotEmpty() || $noSupplier || $moving) {
            Alert::toPermission('purchase_orders.manage',
                $drafts->count().' draft '.str('order')->plural($drafts->count()).' ready',
                trim(($drafts->isNotEmpty() ? 'Check the amounts and send them. ' : '').($noSupplier ? $noSupplier.' '.str('product')->plural($noSupplier).' to reorder '.($noSupplier === 1 ? 'has' : 'have').' no supplier set. ' : '')
                    .($moving ? $moving.' '.str('product')->plural($moving).' left out: another branch can spare them. See "Move before you buy".' : '')),
                route('purchase-orders.index'), 'info');
        }

        return [$drafts, $noSupplier];
    }
}
