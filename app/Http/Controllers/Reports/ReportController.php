<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Stock\Stock;
use App\Models\Stock\StockMovement;
use App\Services\Stock\DeadStock;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public const PERIODS = ['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'];

    public function index(Request $request)
    {
        return view('reports.index', $this->report($request));
    }

    /** The whole report as an A4 PDF. */
    public function pdf(Request $request)
    {
        $report = $this->report($request);

        return Pdf::loadView('reports.pdf', $report)->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->download($this->fileName($report, 'pdf'));
    }

    /** The product table as a CSV file. */
    public function export(Request $request)
    {
        $report = $this->report($request);
        $name = $this->fileName($report, 'csv');

        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Branch', $report['branchLabel']]);
            fputcsv($out, ['Period', $report['start']->format('j M Y').' to '.$report['end']->format('j M Y')]);
            fputcsv($out, []);
            $cost = $report['showCost'];
            fputcsv($out, ['Product', 'SKU', 'Sold', 'Sales value ('.Settings::currencySymbol().')', ...($cost ? ['Profit ('.Settings::currencySymbol().')'] : []), 'Received', 'Damaged or lost', 'Sent to branches', 'Received from branches', 'Stock counts', 'Changed in Shopify', 'Your own reasons', 'Net change', 'Stock now']);
            foreach ($report['products'] as $row) {
                fputcsv($out, array_map(fn ($cell) => $this->safeCell($cell), [
                    $row['product']->name, $row['product']->sku, $row['sold'], number_format($row['sales'], 2, '.', ''),
                    ...($cost ? [$row['sold'] > $row['no_cost'] ? number_format($row['profit'], 2, '.', '') : ''] : []),
                    $row['received'], $row['damaged'], $row['sent'], $row['transferred_in'], $row['counts'], $row['shopify'], $row['custom'], $row['net'], $row['stock_now'],
                ]));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    /** Products with stock and no sale for a while, and where else they sell. */
    public function deadStock(Request $request, DeadStock $dead)
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', Rule::in(DeadStock::DAYS)],
            'branch' => ['nullable', 'string', 'max:20'],
        ]);
        $days = (int) ($validated['days'] ?? Settings::get('stock.dead_after_days'));
        $branches = $this->branches($request, $validated['branch'] ?? null);
        // Only people who see every branch are shown another branch's sales.
        $rows = $dead->rows($branches, $days, $request->user()->seesAllBranches() ? Branch::all() : collect());

        return view('reports.dead-stock', [
            'rows' => $rows,
            'days' => $days,
            'branchChoice' => $branches->count() > 1 ? 'all' : (string) $branches->first()->id,
            'branchLabel' => $branches->count() > 1 ? 'All branches' : $branches->first()->name,
            'branchOptions' => $request->user()->seesAllBranches() ? Branch::orderBy('name')->get() : null,
            'showCost' => $request->user()->can('costs.view'),
        ]);
    }

    private function report(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'branch' => ['nullable', 'string', 'max:20'],
        ]);
        $period = $validated['period'] ?? 'month';
        $tz = config('app.shop_timezone');
        $date = isset($validated['date']) ? Carbon::createFromFormat('Y-m-d', $validated['date'], $tz) : now($tz);
        // Weeks run Monday to Sunday.
        $start = $period === 'week' ? $date->copy()->startOfWeek(Carbon::MONDAY) : $date->copy()->startOf($period);
        $end = $period === 'week' ? $date->copy()->endOfWeek(Carbon::SUNDAY) : $date->copy()->endOf($period);

        $branches = $this->branches($request, $validated['branch'] ?? null);
        $ids = $branches->pluck('id');

        // shortcut: adds up in PHP so periods follow Malaysian time on SQLite; move to SQL GROUP BY past ~100k changes a year.
        $movements = StockMovement::whereIn('branch_id', $ids)->where('reason', '!=', 'existing')
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->with('product')->get();

        // Stock value at today's cost; products without a cost are left out.
        $stockValue = (float) Stock::whereIn('stocks.branch_id', $ids)->join('products', 'products.id', '=', 'stocks.product_id')
            ->whereNull('products.deleted_at')->whereNotNull('products.cost_price')->sum(DB::raw('stocks.quantity * products.cost_price'));

        $stockNow = Stock::whereIn('branch_id', $ids)->selectRaw('product_id, sum(quantity) as quantity')
            ->groupBy('product_id')->pluck('quantity', 'product_id');

        $products = $movements->groupBy('product_id')
            ->map(fn ($group) => ['product' => $group->first()->product, 'stock_now' => (int) ($stockNow[$group->first()->product_id] ?? 0)] + $this->totals($group))
            ->sortBy([['sold', 'desc'], [fn ($a, $b) => strcmp($a['product']->name, $b['product']->name)]])->values();

        return [
            'period' => $period,
            'date' => $date,
            'start' => $start,
            'end' => $end,
            'previous' => $start->copy()->subDay()->format('Y-m-d'),
            'next' => $end->copy()->addDay()->isFuture() ? null : $end->copy()->addDay()->format('Y-m-d'),
            'branchChoice' => $branches->count() > 1 ? 'all' : (string) $branches->first()->id,
            'branchLabel' => $branches->count() > 1 ? 'All branches' : $branches->first()->name,
            'branchOptions' => $request->user()->seesAllBranches() ? Branch::orderBy('name')->get() : null,
            'totals' => $this->totals($movements),
            'showCost' => $request->user()->can('costs.view'),
            'stockValue' => $stockValue,
            'trend' => $this->trend($movements, $period, $start, $tz),
            'products' => $products,
            'byBranch' => $branches->count() > 1
                ? $branches->map(fn ($branch) => ['branch' => $branch] + $this->totals($movements->where('branch_id', $branch->id)))
                : null,
        ];
    }

    /** People who see all branches pick any branch or all of them; everyone else gets their own. */
    private function branches(Request $request, ?string $choice): Collection
    {
        if ($request->user()->seesAllBranches()) {
            if ($choice === 'all') {
                return Branch::orderBy('name')->get();
            }
            if ($choice && ctype_digit($choice) && $branch = Branch::find($choice)) {
                return collect([$branch]);
            }
        }

        return collect([Branch::currentOrFail()]);
    }

    private function totals(Collection $movements): array
    {
        $sum = fn (array $reasons) => (int) $movements->whereIn('reason', $reasons)->sum('change');

        return [
            'sold' => -$sum(['sold']),
            'sales' => (float) $movements->where('reason', 'sold')->sum(fn ($m) => -$m->change * $m->unit_price),
            // Only sales with a known cost count toward profit; the rest are counted so the report can say so.
            'profit' => (float) $movements->where('reason', 'sold')->whereNotNull('unit_cost')->sum(fn ($m) => -$m->change * ($m->unit_price - $m->unit_cost)),
            'no_cost' => -(int) $movements->where('reason', 'sold')->whereNull('unit_cost')->sum('change'),
            'received' => $sum(['received', 'opening']),
            'damaged' => -$sum(['damaged']),
            'sent' => -$sum(['transfer_out']),
            'transferred_in' => $sum(['transfer_in']),
            'counts' => $sum(['count']),
            'shopify' => $sum(['shopify']),
            'custom' => $sum(['custom_in', 'custom_out']),
            'net' => (int) $movements->sum('change'),
        ];
    }

    /** Units sold in each hour, day or month of the period. */
    private function trend(Collection $movements, string $period, Carbon $start, string $tz): Collection
    {
        [$unit, $count, $key, $label] = match ($period) {
            'day' => ['hours', 24, 'Y-m-d H', 'ga'],
            'week' => ['days', 7, 'Y-m-d', 'D j'],
            'month' => ['days', $start->daysInMonth, 'Y-m-d', 'j'],
            'year' => ['months', 12, 'Y-m', 'M'],
        };

        $sold = $movements->where('reason', 'sold')
            ->groupBy(fn ($m) => $m->created_at->copy()->tz($tz)->format($key))
            ->map(fn ($group) => -$group->sum('change'));

        return collect(range(0, $count - 1))->map(function ($i) use ($start, $unit, $key, $label, $sold) {
            $at = $start->copy()->add($i, $unit);

            return ['label' => $at->format($label), 'long' => $at->format($unit === 'hours' ? 'g a, j M' : ($unit === 'months' ? 'F Y' : 'D j M Y')), 'sold' => (int) ($sold[$at->format($key)] ?? 0)];
        });
    }

    private function fileName(array $report, string $extension): string
    {
        return 'stock-report-'.str($report['branchLabel'])->slug().'-'.$report['start']->format('Y-m-d').'-'.$report['period'].'.'.$extension;
    }

    /** Stops spreadsheet apps running a product name like "=HYPERLINK(...)" as a formula. */
    private function safeCell(mixed $cell): mixed
    {
        return is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}
