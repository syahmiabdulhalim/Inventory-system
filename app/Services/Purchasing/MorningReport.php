<?php

namespace App\Services\Purchasing;

use App\Models\Branches\Branch;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Models\Stock\StockTake;
use App\Notifications\Alert;
use Carbon\CarbonImmutable;

/** What the shop needs to know first thing: yesterday's sales, what to reorder, and late deliveries. */
class MorningReport
{
    public function summary(): array
    {
        $tz = config('app.shop_timezone');
        $yesterday = CarbonImmutable::yesterday($tz);
        $range = [$yesterday->startOfDay()->utc(), $yesterday->endOfDay()->utc()];

        $sales = StockMovement::where('reason', 'sold')->whereBetween('created_at', $range)
            ->groupBy('branch_id')->selectRaw('branch_id, -sum(change) as units, sum(-change * coalesce(unit_price, 0)) as sales')->get()->keyBy('branch_id');
        $stock = Stock::whereHas('product', fn ($product) => $product->withoutTrashed())->groupBy('branch_id')
            ->selectRaw('branch_id, sum(case when quantity <= low_stock_threshold then 1 else 0 end) as reorder, sum(case when quantity = 0 then 1 else 0 end) as out_of_stock')
            ->get()->keyBy('branch_id');

        $branches = Branch::orderBy('name')->get()->map(fn ($branch) => [
            'name' => $branch->name,
            'units' => (int) ($sales[$branch->id]->units ?? 0),
            'sales' => (float) ($sales[$branch->id]->sales ?? 0),
            'reorder' => (int) ($stock[$branch->id]->reorder ?? 0),
            'out' => (int) ($stock[$branch->id]->out_of_stock ?? 0),
        ]);

        return [
            'date' => $yesterday->format('j M Y'),
            'units' => $branches->sum('units'),
            'sales' => $branches->sum('sales'),
            'branches' => $branches->all(),
            'drafts' => PurchaseOrder::where('status', 'draft')->count(),
            'counts' => StockTake::where('status', 'counting')->count(),
            'late' => $this->late()->take(10)->map(fn ($order) => [
                'number' => $order->number(), 'supplier' => $order->supplier->name, 'branch' => $order->branch->name,
                'due' => $order->expected_on->format('j M'), 'days' => (int) $order->expected_on->diffInDays(CarbonImmutable::parse(today($tz)->toDateString())),
            ])->all(),
        ];
    }

    /** Still waiting for goods after the expected day, the latest first. */
    public function late()
    {
        return PurchaseOrder::with('supplier', 'branch')->whereIn('status', ['ordered', 'partial'])
            ->whereDate('expected_on', '<', today(config('app.shop_timezone'))->toDateString())->orderBy('expected_on')->get();
    }

    /** One bell alert per order, on the day it becomes late: expected yesterday, still not all here. */
    public function alertNewlyLate(): int
    {
        $yesterday = today(config('app.shop_timezone'))->subDay()->toDateString();
        $orders = $this->late()->filter(fn ($order) => $order->expected_on->toDateString() === $yesterday);
        foreach ($orders as $order) {
            Alert::toPermission('purchase_orders.manage', "{$order->number()} is late",
                "{$order->supplier->name} was due to deliver to {$order->branch->name} yesterday and it has not all arrived. Call them to check.",
                route('purchase-orders.show', $order));
        }

        return $orders->count();
    }
}
