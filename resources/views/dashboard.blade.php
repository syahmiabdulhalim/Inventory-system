<x-shop-layout title="Dashboard">
    <x-shortcuts :reorder-count="$reorderCount" />

    {{-- Stock and sales here come from products; without them, the shortcuts are the whole page. --}}
    @can('products.view')

    <x-panel aria-labelledby="overview-heading">
        <h2 id="overview-heading" class="font-semibold">Stock overview, {{ $branch->name }}</h2>
        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-6 xl:grid-cols-4">
            @foreach ([
                ['box', 'Products', $productCount, 'In your shop'],
                ['cart', 'To reorder', $reorderCount, 'At or below reorder point'],
                ['empty', 'Out of stock', $outCount, 'None left on the shelf'],
                ['clock', 'Stock changes', $changesToday, 'Recorded today'],
            ] as [$icon, $label, $number, $note])
                <div class="border-l-2 border-rule pl-3">
                    <dt class="flex items-center gap-2 text-sm text-steel"><x-icon :name="$icon" class="!h-4 !w-4" />{{ $label }}</dt>
                    <dd class="mt-3 text-2xl font-semibold tabular-nums">{{ number_format($number) }}<span class="mt-0.5 block text-sm font-normal text-steel">{{ $note }}</span></dd>
                </div>
            @endforeach
        </dl>
    </x-panel>

    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_24rem]">
        <x-panel aria-labelledby="trend-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="trend-heading" class="font-semibold">Units sold, last {{ $trendDays }} days</h2>
                <p class="text-sm text-steel"><span class="font-semibold text-ink tabular-nums">{{ number_format($trend->sum('value')) }}</span> in total</p>
            </div>
            @if ($trend->sum('value') === 0)
                <p class="mt-3 text-steel">Nothing was sold at {{ $branch->name }} in the last {{ $trendDays }} days.</p>
            @else
                <x-chart.bars class="mt-4" :bars="$trend" :every="2" name="Units sold by day" />
            @endif
        </x-panel>

        <x-panel aria-labelledby="health-heading">
            <h2 id="health-heading" class="font-semibold">Stock health</h2>
            <p class="mt-1 text-sm text-steel">Products at {{ $branch->name }}, by stock level</p>
            <x-chart.health class="mt-4" :parts="$health" />
        </x-panel>
    </div>

    <div class="grid items-start gap-3 lg:grid-cols-2">
        <x-panel aria-labelledby="channels-heading">
            <h2 id="channels-heading" class="font-semibold">Where it sold, last {{ $recentDays }} days</h2>
            @if ($byChannel->isEmpty())
                <p class="mt-3 text-steel">No sales yet.</p>
            @else
                <x-chart.ranking class="mt-4" :rows="$byChannel" name="Units sold by sales channel" />
            @endif
        </x-panel>

        <x-panel aria-labelledby="top-heading">
            <h2 id="top-heading" class="font-semibold">Best sellers, last {{ $recentDays }} days</h2>
            @if ($topProducts->isEmpty())
                <p class="mt-3 text-steel">No sales yet.</p>
            @else
                <x-chart.ranking class="mt-4" :rows="$topProducts" name="Top 5 products by units sold" />
            @endif
        </x-panel>
    </div>

    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_24rem]">
        <x-panel aria-labelledby="reorder-heading">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="reorder-heading" class="font-semibold">To reorder</h2>
                @if ($reorderCount > $toReorder->count())
                    <a href="{{ route('products.index', ['reorder' => 1]) }}" class="text-sm font-medium text-board underline-offset-4 hover:underline">See all {{ number_format($reorderCount) }}</a>
                @endif
            </div>
            @if ($toReorder->isEmpty())
                <p class="mt-3 text-steel">Nothing to reorder.</p>
            @else
                <x-table class="mt-2" caption="Products to reorder, emptiest first" :columns="['Product', 'In stock' => 'right', 'Reorder at' => 'right']">
                    @foreach ($toReorder as $product)
                        <tr class="relative border-t border-rule hover:bg-mist focus-within:bg-mist">
                            <td class="py-2 pr-4">
                                <a href="{{ route('products.show', $product) }}" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $product->name }}</a>
                                <span class="block text-steel">SKU {{ $product->sku }}</span>
                            </td>
                            <td class="py-2 pl-4 text-right font-semibold text-reorder">{{ $product->quantity === 0 ? 'Out' : number_format($product->quantity) }}</td>
                            <td class="py-2 pl-4 text-right text-steel">{{ number_format($product->low_stock_threshold) }}</td>
                        </tr>
                    @endforeach
                </x-table>
            @endif
        </x-panel>

        <x-panel aria-labelledby="recent-heading">
            <h2 id="recent-heading" class="font-semibold">Recent stock changes</h2>
            <ul class="mt-1">
                @forelse ($movements as $movement)
                    <x-stock-movement :movement="$movement" show-product />
                @empty
                    <li class="py-3 text-steel">No stock changes yet. Open a <a href="{{ route('products.index') }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">product</a> to record one.</li>
                @endforelse
            </ul>
        </x-panel>
    </div>
    @endcan
</x-shop-layout>
