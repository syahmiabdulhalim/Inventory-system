<?php

namespace App\Http\Controllers;

use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\Products\Product;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;

class DashboardController extends Controller
{
    private const TREND_DAYS = 14;

    private const RECENT_DAYS = 30;

    public function __invoke()
    {
        $branch = Branch::currentOrFail();
        $tz = config('app.shop_timezone');
        $today = now($tz)->startOfDay();

        // Sales in Malaysian days, added up in PHP so SQLite needs no time zone support.
        $sales = StockMovement::where('branch_id', $branch->id)->where('reason', 'sold')
            ->where('created_at', '>=', $today->copy()->subDays(self::RECENT_DAYS - 1)->utc())
            ->with('product')->get();
        $byDay = $sales->groupBy(fn ($m) => $m->created_at->setTimezone($tz)->format('Y-m-d'))->map(fn ($day) => -$day->sum('change'));
        $trend = collect(range(self::TREND_DAYS - 1, 0))->map(function ($ago) use ($today, $byDay) {
            $day = $today->copy()->subDays($ago);

            return ['label' => $day->format('j/n'), 'long' => $day->format('D j M'), 'value' => (int) ($byDay[$day->format('Y-m-d')] ?? 0)];
        });

        $stocks = Stock::where('branch_id', $branch->id)->whereHas('product', fn ($query) => $query->withoutTrashed())->get(['quantity', 'low_stock_threshold']);
        $out = $stocks->where('quantity', 0)->count();
        $low = $stocks->filter(fn ($s) => $s->quantity > 0 && $s->quantity <= $s->low_stock_threshold)->count();

        $channelNames = ChannelConnection::CHANNELS + ['walmart' => 'Walmart'];

        return view('dashboard', [
            'branch' => $branch,
            'productCount' => Product::count(),
            'toReorder' => Product::atBranch($branch)->with('latestMovement.user', 'latestMovement.transferBranch')
                ->whereColumn('stocks.quantity', '<=', 'stocks.low_stock_threshold')->orderBy('stocks.quantity')->orderBy('name')->limit(8)->get(),
            'reorderCount' => $out + $low,
            'outCount' => $out,
            'movements' => StockMovement::where('branch_id', $branch->id)->with('product', 'user', 'transferBranch')->latest('id')->limit(10)->get(),
            'changesToday' => StockMovement::where('branch_id', $branch->id)->where('reason', '!=', 'existing')
                ->where('created_at', '>=', $today->copy()->utc())->count(),
            'trend' => $trend,
            'trendDays' => self::TREND_DAYS,
            'recentDays' => self::RECENT_DAYS,
            'health' => [
                ['label' => 'In stock', 'value' => $stocks->count() - $out - $low, 'color' => 'bg-bar', 'icon' => 'check'],
                ['label' => 'To reorder', 'value' => $low, 'color' => 'bg-warn', 'icon' => 'alert'],
                ['label' => 'Out of stock', 'value' => $out, 'color' => 'bg-reorder', 'icon' => 'empty'],
            ],
            'byChannel' => $sales->groupBy(fn ($m) => $m->channel ?? '')
                ->map(fn ($group, $channel) => ['label' => $channelNames[$channel] ?? 'In shop', 'value' => -$group->sum('change')])
                ->sortByDesc('value')->values(),
            'topProducts' => $sales->groupBy('product_id')
                ->map(fn ($group) => ['label' => $group->first()->product->name, 'value' => -$group->sum('change')])
                ->sortByDesc('value')->take(5)->values(),
        ]);
    }
}
