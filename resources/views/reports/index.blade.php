@php
    use App\Http\Controllers\Reports\ReportController;

    $query = fn (array $change) => route('reports.index', array_merge(['period' => $period, 'date' => $date->format('Y-m-d'), 'branch' => $branchChoice], $change));
    $range = match ($period) {
        'day' => $start->format('l, j M Y'),
        'week' => $start->format('j M').' to '.$end->format('j M Y'),
        'month' => $start->format('F Y'),
        'year' => $start->format('Y'),
    };

    // A clean top for the y-axis: 1, 2 or 5 times a power of ten.
    $peak = max(1, $trend->max('sold'));
    $step = 10 ** floor(log10($peak));
    $top = collect([1, 2, 5, 10])->map(fn ($m) => $m * $step)->first(fn ($v) => $v >= $peak);
    $peakIndex = $trend->search(fn ($b) => $b['sold'] === $trend->max('sold'));
    $every = match ($period) { 'day' => 6, 'month' => 5, default => 1 };
    $num = fn ($n) => number_format($n);
@endphp

<x-shop-layout title="Reports">
    <x-slot:actions>
        @foreach (['reports.pdf' => 'Download PDF', 'reports.export' => 'Download CSV'] as $route => $label)
            <x-shop-button :href="route($route, ['period' => $period, 'date' => $date->format('Y-m-d'), 'branch' => $branchChoice])">
                <x-icon name="download" class="!h-4 !w-4" />{{ $label }}
            </x-shop-button>
        @endforeach
    </x-slot:actions>

    <x-panel aria-label="Report settings">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex rounded-lg bg-mist p-1 text-sm font-medium">
                @foreach (ReportController::PERIODS as $value => $label)
                    <a href="{{ $query(['period' => $value]) }}" @if ($period === $value) aria-current="true" @endif
                        class="rounded-md px-3 py-1.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $period === $value ? 'bg-white shadow-sm ring-1 ring-rule' : 'text-steel hover:text-ink' }}">{{ $label }}</a>
                @endforeach
            </div>
            @if ($branchOptions)
                <form action="{{ route('reports.index') }}" method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="period" value="{{ $period }}">
                    <input type="hidden" name="date" value="{{ $date->format('Y-m-d') }}">
                    <label for="report-branch" class="text-sm text-steel">Branch</label>
                    <select id="report-branch" name="branch" class="rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                        <option value="all" @selected($branchChoice === 'all')>All branches</option>
                        @foreach ($branchOptions as $option)
                            <option value="{{ $option->id }}" @selected($branchChoice === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Show</button>
                </form>
            @endif
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold">{{ $branchLabel }}, {{ $range }}</h2>
            <nav aria-label="Other periods" class="flex gap-5 text-sm font-medium text-board">
                <a href="{{ $query(['date' => $previous]) }}" class="underline-offset-4 hover:underline">Previous</a>
                @if ($next)
                    <a href="{{ $query(['date' => $next]) }}" class="underline-offset-4 hover:underline">Next</a>
                @endif
            </nav>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-6 xl:grid-cols-4">
            @foreach ([
                ['Units sold', $num($totals['sold']), 'Recorded as sold'],
                ['Sales value', 'RM'.number_format($totals['sales'], 2), 'At the price when sold'],
                ['Received', $num($totals['received']), 'Deliveries and opening stock'],
                ['Damaged or lost', $num($totals['damaged']), 'Taken off the shelf'],
                ...($showCost ? [
                    ['Profit', 'RM'.number_format($totals['profit'], 2), $totals['no_cost'] ? $num($totals['no_cost']).' sold without a cost price are left out' : 'Sales value minus cost when sold'],
                    ['Stock value now', 'RM'.number_format($stockValue, 2), 'Stock on hand at cost price'],
                ] : []),
            ] as [$label, $value, $note])
                <div class="border-l-2 border-rule pl-3">
                    <dt class="text-sm text-steel">{{ $label }}</dt>
                    <dd class="mt-2 text-2xl font-semibold tabular-nums">{{ $value }}<span class="mt-0.5 block text-sm font-normal text-steel">{{ $note }}</span></dd>
                </div>
            @endforeach
        </dl>
    </x-panel>

    <x-panel aria-labelledby="trend-heading">
        <h2 id="trend-heading" class="font-semibold">Units sold</h2>
        @if ($totals['sold'] === 0)
            <p class="mt-3 text-steel">Nothing was recorded as sold in this period.</p>
        @else
            <figure class="mt-4">
                <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2">
                    <div class="flex h-48 flex-col justify-between text-right text-xs tabular-nums text-steel" aria-hidden="true">
                        <span class="-mt-2">{{ $num($top) }}</span><span>{{ $num($top / 2) }}</span><span class="-mb-2">0</span>
                    </div>
                    <div class="relative h-48">
                        @foreach ([0, 50, 100] as $line)
                            <div class="absolute inset-x-0 h-px bg-rule" style="top: {{ $line }}%"></div>
                        @endforeach
                        <ol class="relative flex h-full items-end gap-[2px]" aria-label="Units sold by {{ ['day' => 'hour', 'week' => 'day', 'month' => 'day', 'year' => 'month'][$period] }}">
                            @foreach ($trend as $i => $bucket)
                                <li tabindex="0" aria-label="{{ $bucket['long'] }}: {{ $num($bucket['sold']) }} sold"
                                    class="group relative flex h-full min-w-0 flex-1 items-end justify-center outline-none hover:bg-mist focus-visible:bg-mist">
                                    @if ($bucket['sold'] > 0)
                                        <div class="w-full max-w-[24px] rounded-t bg-bar" style="height: {{ round($bucket['sold'] / $top * 100, 2) }}%"></div>
                                    @endif
                                    @if ($i === $peakIndex)
                                        <span class="pointer-events-none absolute text-xs font-semibold tabular-nums group-hover:hidden group-focus-visible:hidden" style="bottom: calc({{ round($bucket['sold'] / $top * 100, 2) }}% + 4px)" aria-hidden="true">{{ $num($bucket['sold']) }}</span>
                                    @endif
                                    <span class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg bg-ink px-2 py-1 text-xs text-white group-hover:block group-focus-visible:block" aria-hidden="true"><strong>{{ $num($bucket['sold']) }} sold</strong> {{ $bucket['long'] }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <div></div>
                    <div class="mt-1 flex gap-[2px] text-xs text-steel" aria-hidden="true">
                        @foreach ($trend as $i => $bucket)
                            <span class="min-w-0 flex-1 overflow-visible whitespace-nowrap text-center">{{ $i % $every === 0 ? $bucket['label'] : '' }}</span>
                        @endforeach
                    </div>
                </div>
                <details class="mt-4 text-sm">
                    <summary class="cursor-pointer font-medium text-board">Show as a table</summary>
                    <table class="mt-2 w-full max-w-sm tabular-nums">
                        <thead><tr class="text-left text-steel"><th class="py-1 font-medium">When</th><th class="py-1 text-right font-medium">Sold</th></tr></thead>
                        <tbody>
                            @foreach ($trend as $bucket)
                                <tr class="border-t border-rule"><td class="py-1">{{ $bucket['long'] }}</td><td class="py-1 text-right">{{ $num($bucket['sold']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            </figure>
        @endif
    </x-panel>

    @if ($byBranch)
        <x-panel aria-labelledby="branches-heading">
            <h2 id="branches-heading" class="font-semibold">By branch</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead>
                        <tr class="text-left text-steel">
                            <th class="py-2 pr-4 font-medium">Branch</th>
                            @foreach (['Sold', 'Sales value', 'Received', 'Damaged or lost', 'Net change'] as $heading)
                                <th class="py-2 pl-4 text-right font-medium">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($byBranch as $row)
                            <tr class="border-t border-rule">
                                <th scope="row" class="py-2 pr-4 text-left font-medium">{{ $row['branch']->name }}</th>
                                <td class="py-2 pl-4 text-right">{{ $num($row['sold']) }}</td>
                                <td class="py-2 pl-4 text-right">RM{{ number_format($row['sales'], 2) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $num($row['received']) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $num($row['damaged']) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $row['net'] > 0 ? '+' : '' }}{{ $num($row['net']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>
    @endif

    <x-panel aria-labelledby="products-heading">
        <h2 id="products-heading" class="font-semibold">By product</h2>
        @if ($products->isEmpty())
            <p class="mt-3 text-steel">No stock changes in this period.</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm tabular-nums">
                    <thead>
                        <tr class="text-left text-steel">
                            <th class="py-2 pr-4 font-medium">Product</th>
                            @foreach (['Sold', 'Sales value', 'Received', 'Damaged or lost', 'Other changes', 'Net change', 'Stock now'] as $heading)
                                <th class="py-2 pl-4 text-right font-medium">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $row)
                            @php($other = $row['transferred_in'] - $row['sent'] + $row['counts'] + $row['shopify'])
                            <tr class="border-t border-rule">
                                <th scope="row" class="py-2 pr-4 text-left font-medium">
                                    {{ $row['product']->name }}{{ $row['product']->trashed() ? ' (deleted)' : '' }}
                                    <span class="block text-xs font-normal text-steel">{{ $row['product']->sku }}</span>
                                </th>
                                <td class="py-2 pl-4 text-right">{{ $num($row['sold']) }}</td>
                                <td class="py-2 pl-4 text-right">RM{{ number_format($row['sales'], 2) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $num($row['received']) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $num($row['damaged']) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $other > 0 ? '+' : '' }}{{ $num($other) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $row['net'] > 0 ? '+' : '' }}{{ $num($row['net']) }}</td>
                                <td class="py-2 pl-4 text-right">{{ $num($row['stock_now']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-sm text-steel">Other changes are transfers between branches, stock counts and changes made in Shopify. The CSV splits them out.</p>
        @endif
    </x-panel>
</x-shop-layout>
