<?php

namespace App\Services\Purchasing;

use App\Models\Branches\Branch;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Models\Stock\StockTake;
use App\Notifications\Alert;
use App\Services\Stock\DeadStock;
use App\Services\Stock\Rebalance;
use App\Support\Settings;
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
            'moves' => app(Rebalance::class)->suggestions()->count(),
            // Once a week is enough for stock that does not move.
            'dead' => today($tz)->isMonday() ? $this->dead() : null,
            'late' => $this->late()->take(10)->map(fn ($order) => [
                'number' => $order->number(), 'supplier' => $order->supplier->name, 'branch' => $order->branch->name,
                'due' => $order->expected_on->format('j M'), 'days' => $order->daysLate(),
            ])->all(),
        ];
    }

    /** @return array{products: int, units: int, days: int} */
    private function dead(): array
    {
        $days = (int) Settings::get('stock.dead_after_days');
        $rows = app(DeadStock::class)->rows(Branch::all(), $days, collect());

        return ['products' => $rows->count(), 'units' => (int) $rows->sum(fn ($row) => $row['stock']->quantity), 'days' => $days];
    }

    /** Still waiting for goods after the expected day, the latest first. */
    public function late()
    {
        return PurchaseOrder::with('supplier', 'branch')->late()->orderBy('expected_on')->get();
    }

    /** Days late on which buyers hear about an order again. */
    public const REMIND_ON = [1, 3, 7];

    /**
     * A bell alert on the 1st, 3rd and 7th day an order is late. On the 1st, the supplier is asked by email
     * when it comes (if switched on in Settings), with replies to whoever made the order.
     */
    public function alertNewlyLate(): int
    {
        $orders = $this->late()->filter(fn ($order) => in_array($order->daysLate(), self::REMIND_ON, true));
        foreach ($orders as $order) {
            $days = $order->daysLate();
            $asked = $days === 1 && ! $order->chased_at && $order->user && Settings::get('alerts.chase_late') && $order->supplier->email
                && ! $order->load('lines.product')->emailToSupplier($order->user, late: true);
            Alert::toPermission('purchase_orders.manage', $days === 1 ? "{$order->number()} is late" : "{$order->number()} is {$days} days late",
                "{$order->supplier->name} was due to deliver to {$order->branch->name} on {$order->expected_on->format('j M')} and it has not all arrived. "
                    .($asked ? 'They were emailed to ask when it comes.' : 'Call or email them to check.'),
                route('purchase-orders.show', $order), $days >= 7 ? 'critical' : 'warning');
        }

        return $orders->count();
    }
}
