<x-shop-layout title="Dashboard">
    <x-panel aria-labelledby="overview-heading">
        <h2 id="overview-heading" class="font-semibold">Stock overview, {{ $branch->name }}</h2>
        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-6 xl:grid-cols-4">
            @foreach ([
                ['box', 'Products', $productCount, 'In your shop'],
                ['cart', 'To reorder', $toReorder->count(), 'At or below reorder point'],
                ['empty', 'Out of stock', $toReorder->where('quantity', 0)->count(), 'None left on the shelf'],
                ['clock', 'Stock changes', $changesToday, 'Recorded today'],
            ] as [$icon, $label, $number, $note])
                <div class="border-l-2 border-rule pl-3">
                    <dt class="flex items-center gap-2 text-sm text-steel"><x-icon :name="$icon" class="!h-4 !w-4" />{{ $label }}</dt>
                    <dd class="mt-3 text-2xl font-semibold tabular-nums">{{ number_format($number) }}<span class="mt-0.5 block text-sm font-normal text-steel">{{ $note }}</span></dd>
                </div>
            @endforeach
        </dl>
    </x-panel>

    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <x-panel aria-labelledby="reorder-heading">
            <h2 id="reorder-heading" class="font-semibold">To reorder</h2>
            @if ($toReorder->isEmpty())
                <p class="mt-3 text-steel">Nothing to reorder.</p>
            @else
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($toReorder as $product)
                        <x-product-card :product="$product" />
                    @endforeach
                </ul>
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
</x-shop-layout>
