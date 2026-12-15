@php
    use App\Services\Stock\DeadStock;
    use App\Support\Settings;

    $query = fn (array $change) => route('reports.dead-stock', array_merge(['days' => $days, 'branch' => $branchChoice], $change));
    $units = $rows->sum(fn ($row) => $row['stock']->quantity);
    $value = $rows->sum(fn ($row) => $row['value'] ?? 0);
    $manyBranches = $branchChoice === 'all';
@endphp

<x-shop-layout title="Not selling">
    <x-panel aria-labelledby="dead-heading">
        <x-list-header id="dead-heading" :title="number_format($rows->count()).' '.Str::plural('product', $rows->count()).' with no sale in '.$days.' days'">
            <x-filter-pills label="No sale for" :options="collect(DeadStock::DAYS)->mapWithKeys(fn ($d) => [$query(['days' => $d]) => [$d.' days', $d === $days]])->all()" />
        </x-list-header>
        <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-steel">
                {{ $branchLabel }}: {{ number_format($units) }} {{ Str::plural('unit', $units) }} on the shelf{{ $showCost && $value ? ', '.Settings::money($value).' at cost' : '' }}.
                Stock that came in within {{ $days }} days is left out.
            </p>
            @if ($branchOptions)
                <form action="{{ route('reports.dead-stock') }}" method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="days" value="{{ $days }}">
                    <label for="dead-branch" class="text-sm text-steel">Branch</label>
                    <select id="dead-branch" name="branch" class="rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                        <option value="all" @selected($branchChoice === 'all')>All branches</option>
                        @foreach ($branchOptions as $option)
                            <option value="{{ $option->id }}" @selected($branchChoice === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Show</button>
                </form>
            @endif
        </div>

        @if ($rows->isEmpty())
            <p class="mt-6 rounded-lg bg-mist px-4 py-6 text-center text-sm">Everything in stock has sold in the last {{ $days }} days.</p>
        @else
            <x-table class="mt-4" caption="Products with no sale" :columns="array_merge(['Product'], $manyBranches ? ['Branch'] : [], ['In stock' => 'right', 'Last sold' => 'right'], $showCost ? ['At cost' => 'right'] : [], $branchOptions ? ['Sells at' => 'wide'] : [])">
                @foreach ($rows as $row)
                    @php($stock = $row['stock'])
                    <tr class="border-t border-rule align-top">
                        <td class="py-2 pr-4">
                            <a href="{{ route('products.show', $stock->product) }}" class="font-medium underline-offset-4 hover:underline">{{ $stock->product->name }}</a>
                            <span class="block text-steel">SKU {{ $stock->product->sku }}</span>
                        </td>
                        @if ($manyBranches)
                            <td class="py-2 pl-4">{{ $stock->branch->name }}</td>
                        @endif
                        <td class="py-2 pl-4 text-right tabular-nums">{{ number_format($stock->quantity) }}</td>
                        <td class="whitespace-nowrap py-2 pl-4 text-right">{{ $row['last_sold'] ? $row['last_sold']->tz(config('app.shop_timezone'))->format('j M Y') : 'Never' }}</td>
                        @if ($showCost)
                            <td class="py-2 pl-4 text-right tabular-nums">{{ $row['value'] === null ? 'No cost' : Settings::money($row['value']) }}</td>
                        @endif
                        @if ($branchOptions)
                        <td class="py-2 pl-4 max-sm:hidden">
                            @forelse ($row['sells_at'] as $branch => $daily)
                                <span class="block">{{ $branch }}, {{ $daily }} a day</span>
                            @empty
                                <span class="text-steel">Nowhere</span>
                            @endforelse
                        </td>
                        @endif
                    </tr>
                @endforeach
            </x-table>
            <p class="mt-4 text-sm text-steel">To free the money: send it to a branch where it sells, put it on offer, or lower its reorder point so it is not bought again.</p>
        @endif
    </x-panel>
</x-shop-layout>
