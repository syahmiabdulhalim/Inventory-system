<?php

namespace App\Http\Controllers\Walmart;

use App\Http\Controllers\Controller;
use App\Jobs\PushStockToWalmart;
use App\Models\Branches\Branch;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Models\Walmart\WalmartOrderLine;
use App\Services\Walmart\WalmartClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** One seller's Walmart stock at a glance: what differs, what runs out soon, which orders need a look. */
class WalmartController extends Controller
{
    private const DAYS = 30;

    public function index()
    {
        $branch = Branch::where('walmart_linked', true)->first();
        $rows = collect();

        if ($branch) {
            // Units sold per product at the Walmart branch over the last 30 days, from every channel.
            $sold = StockMovement::where('branch_id', $branch->id)->where('reason', 'sold')
                ->where('created_at', '>=', now()->subDays(self::DAYS))
                ->groupBy('product_id')->selectRaw('product_id, -sum(stock_movements.change) as sold')->pluck('sold', 'product_id');
            $walmartSold = StockMovement::where('branch_id', $branch->id)->where('channel', 'walmart')
                ->where('created_at', '>=', now()->subDays(self::DAYS))->sum('change') * -1;

            $rows = Stock::where('branch_id', $branch->id)->whereHas('product')->with('product')->get()
                ->map(function (Stock $stock) use ($sold) {
                    $perDay = ($sold[$stock->product_id] ?? 0) / self::DAYS;

                    return [
                        'stock' => $stock,
                        'differs' => $stock->walmart_quantity !== null && $stock->walmart_quantity !== Stock::forSale($stock->quantity),
                        'daysLeft' => $perDay > 0 ? (int) floor($stock->quantity / $perDay) : null,
                    ];
                })
                // Problems first, then what runs out soonest.
                ->sortBy(fn ($row) => [! ($row['differs'] || $row['stock']->walmart_error), $row['daysLeft'] ?? PHP_INT_MAX, $row['stock']->product->name])
                ->values();
        }

        return view('walmart.index', [
            'enabled' => WalmartClient::enabled(),
            'branch' => $branch,
            'branches' => Branch::orderBy('name')->get(),
            'rows' => $rows,
            'walmartSold' => $walmartSold ?? 0,
            'problems' => WalmartOrderLine::whereNull('stock_movement_id')->latest('ordered_at')->limit(50)->get(),
            'days' => self::DAYS,
        ]);
    }

    public function link(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'ship_node' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ], ['ship_node.regex' => 'A ship node ID has only letters, numbers, dashes or underscores.']);

        // Only one branch sells on Walmart; its stock is the number Walmart shows.
        $branch = DB::transaction(function () use ($validated) {
            Branch::query()->update(['walmart_linked' => false, 'walmart_ship_node' => null]);
            if (! ($validated['branch_id'] ?? null)) {
                return null;
            }

            return tap(Branch::findOrFail($validated['branch_id']))
                ->forceFill(['walmart_linked' => true, 'walmart_ship_node' => $validated['ship_node'] ?? null])->save();
        });

        return redirect()->route('walmart.index')->with('status', $branch
            ? "{$branch->name} now sells on Walmart. Its stock is checked against Walmart every 15 minutes."
            : 'No branch sells on Walmart now.');
    }

    /** Overwrites Walmart's number with ours, for when they differ. */
    public function push(Stock $stock)
    {
        abort_unless($stock->branch->walmart_linked, 404);
        PushStockToWalmart::dispatch($stock->id);

        return redirect()->route('walmart.index')
            ->with('status', "Sending {$stock->quantity} for {$stock->product->name} to Walmart.");
    }
}
