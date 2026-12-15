<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Stock\Stock;
use App\Models\Stock\StockTake;
use App\Services\Stock\CycleCount;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Count a whole branch. Staff count blind (they don't see the system's number);
 * admins and managers start a count, check the differences and apply them.
 */
class StockTakeController extends Controller
{
    public function index(Request $request, CycleCount $cycle)
    {
        $branch = Branch::currentOrFail();

        return view('stock-takes.index', [
            // No "count what's due" while the branch is already counting.
            'due' => $request->user()->can('stock_takes.manage') && ! StockTake::where('branch_id', $branch->id)->where('status', 'counting')->exists()
                ? $cycle->due($branch, (int) Settings::get('stock.cycle_per_day'))->count() : 0,
            'takes' => StockTake::visibleTo($request->user())->with('branch', 'user')
                ->withCount(['lines', 'lines as counted_count' => fn ($query) => $query->whereNotNull('counted'),
                    'lines as differences_count' => fn ($query) => $query->whereNotNull('counted')->whereColumn('counted', '!=', 'expected')])
                ->latest('id')->paginate(20),
            'branch' => $branch,
        ]);
    }

    /** Today's count: only the products due (see CycleCount). */
    public function cycle(Request $request, CycleCount $cycle)
    {
        $take = $cycle->start(Branch::currentOrFail(), $request->user());

        return redirect()->route('stock-takes.show', $take)->with('status', $take->number().' started with the '.$take->lines()->count().' products due. Count them, then apply.');
    }

    public function store(Request $request)
    {
        $note = $request->validate(['note' => 'nullable|string|max:255'])['note'] ?? null;
        $branch = Branch::currentOrFail();

        // One count per branch at a time: two would set the same shelves twice. Also stops a double click.
        $take = DB::transaction(function () use ($branch, $request, $note) {
            Branch::lockForUpdate()->find($branch->id);
            if ($open = StockTake::where('branch_id', $branch->id)->where('status', 'counting')->first()) {
                throw ValidationException::withMessages(['note' => "{$branch->name} is already counting in {$open->number()}. Finish or cancel it first."]);
            }
            $take = StockTake::create(['branch_id' => $branch->id, 'user_id' => $request->user()->id, 'note' => trim((string) $note) ?: null]);
            DB::table('stock_take_lines')->insertUsing(['stock_take_id', 'product_id'],
                DB::table('products')->whereNull('deleted_at')->selectRaw('?, id', [$take->id]));

            return $take;
        });

        return redirect()->route('stock-takes.show', $take)->with('status', $take->number().' started. Everyone at '.$branch->name.' can count now.');
    }

    /** ?show=todo|counted|differences|all and ?search= by name, SKU or a scanned barcode. */
    public function show(Request $request, StockTake $stockTake)
    {
        $this->authorizeView($request, $stockTake);
        $filters = $request->validate(['show' => ['nullable', Rule::in(['todo', 'counted', 'differences', 'all'])], 'search' => 'nullable|string|max:100']);
        $search = trim($filters['search'] ?? '');
        $canApply = $request->user()->can('stock_takes.manage');
        // Differences give the system's number away, so only the people who apply see them.
        $show = $filters['show'] ?? ($stockTake->status === 'counting' ? 'todo' : 'differences');
        if ($show === 'differences' && ! $canApply) {
            $show = 'counted';
        }

        $lines = $stockTake->lines()->with('product', 'counter')
            ->join('products', 'products.id', '=', 'stock_take_lines.product_id')->select('stock_take_lines.*')
            ->when($show === 'todo', fn ($query) => $query->whereNull('counted'))
            ->when($show === 'counted', fn ($query) => $query->whereNotNull('counted'))
            ->when($show === 'differences', fn ($query) => $query->whereNotNull('counted')->whereColumn('counted', '!=', 'expected')
                ->orderByRaw('abs(counted - expected) desc'))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query->where('products.name', 'like', "%{$search}%")
                ->orWhere('products.sku', $search)->orWhere('products.barcode', $search)))
            ->orderBy('products.name')->paginate(50)->withQueryString();

        $totals = $stockTake->lines()->toBase()->selectRaw('count(*) as lines, count(counted) as counted, sum(case when counted is not null and counted != expected then 1 else 0 end) as differences')->first();
        $differenceValue = $canApply ? (float) $stockTake->lines()->join('products', 'products.id', '=', 'stock_take_lines.product_id')
            ->whereNotNull('counted')->sum(DB::raw('(counted - expected) * coalesce(products.cost_price, 0)')) : null;

        return view('stock-takes.show', ['take' => $stockTake->load('branch', 'user', 'appliedBy')] + compact('lines', 'show', 'search', 'totals', 'canApply', 'differenceValue'));
    }

    /** Saves the numbers typed on the page; empty boxes are left as they were. */
    public function count(Request $request, StockTake $stockTake)
    {
        $this->authorizeView($request, $stockTake);
        $validated = $request->validate([
            'counts' => 'required|array|max:200',
            // A barcode scanned into the box by mistake is far above this.
            'counts.*' => 'nullable|integer|min:0|max:1000000',
        ], ['counts.*.max' => 'That number is too big. Did a barcode go into this box?'], ['counts.*' => 'count']);
        $counts = array_filter($validated['counts'], fn ($value) => $value !== null);
        if (! $counts) {
            throw ValidationException::withMessages(['counts' => 'Type at least one number first.']);
        }

        $saved = DB::transaction(function () use ($stockTake, $counts, $request) {
            abort_unless(StockTake::lockForUpdate()->find($stockTake->id)->status === 'counting', 409, 'This count is finished. Reload the page.');
            $lines = $stockTake->lines()->whereKey(array_keys($counts))->get();
            $quantities = Stock::where('branch_id', $stockTake->branch_id)->whereIn('product_id', $lines->pluck('product_id'))->pluck('quantity', 'product_id');
            foreach ($lines as $line) {
                $line->update([
                    'counted' => (int) $counts[$line->id],
                    'expected' => (int) ($quantities[$line->product_id] ?? 0),
                    'counted_by' => $request->user()->id,
                    'counted_at' => now(),
                ]);
            }

            return $lines->count();
        });

        // Back to the list without the search, ready for the next scan.
        return redirect()->route('stock-takes.show', ['stock_take' => $stockTake, 'show' => $request->input('show')])
            ->with('status', $saved.' '.str('count')->plural($saved).' saved.')->with('scan', true);
    }

    /** Sets each counted product to what was on the shelf, allowing for sales made since it was counted. */
    public function apply(Request $request, StockTake $stockTake)
    {
        $this->authorizeView($request, $stockTake);
        $applied = DB::transaction(function () use ($stockTake, $request) {
            $take = StockTake::lockForUpdate()->findOrFail($stockTake->id);
            abort_unless($take->status === 'counting', 409, 'This count is already finished. Reload the page.');
            $lines = $take->lines()->with('product')->whereNotNull('counted')->whereColumn('counted', '!=', 'expected')->get();
            if (! $take->lines()->whereNotNull('counted')->exists()) {
                throw ValidationException::withMessages(['apply' => 'Nothing is counted yet.']);
            }

            foreach ($lines as $line) {
                $stock = $line->product->stocks()->where('branch_id', $take->branch_id)->first();
                if (! $stock) {
                    continue;
                }
                // Stock moved since the line was counted: keep those moves, add only the difference found.
                $stock->record('count', max(0, $stock->fresh()->quantity + $line->difference()), $request->user(), 'Stock take '.$take->number());
            }
            // Counted and matching is counted too: the daily counts leave these alone for a while.
            Stock::where('branch_id', $take->branch_id)->whereIn('product_id', $take->lines()->whereNotNull('counted')->select('product_id'))
                ->update(['counted_at' => now()]);
            $take->update(['status' => 'applied', 'applied_by' => $request->user()->id, 'applied_at' => now()]);

            return $lines->count();
        });

        return redirect()->route('stock-takes.show', $stockTake)
            ->with('status', $stockTake->number().' applied. '.$applied.' '.str('product')->plural($applied).' changed; products not counted were left as they were.');
    }

    public function cancel(Request $request, StockTake $stockTake)
    {
        $this->authorizeView($request, $stockTake);
        abort_unless($stockTake->status === 'counting', 409, 'This count is already finished. Reload the page.');
        $stockTake->update(['status' => 'cancelled']);

        return redirect()->route('stock-takes.index')->with('status', $stockTake->number().' cancelled. No stock changed.');
    }

    private function authorizeView(Request $request, StockTake $take): void
    {
        abort_unless(StockTake::visibleTo($request->user())->whereKey($take->id)->exists(), 404);
    }
}
