<x-shop-layout title="Dashboard">
    <h1 class="text-3xl font-bold">Dashboard</h1>

    <div class="mt-10 grid gap-12 md:grid-cols-2">
        <section aria-labelledby="reorder-heading">
            <h2 id="reorder-heading" class="text-xl font-bold">To reorder</h2>
            <ul class="mt-2">
                @forelse ($toReorder as $product)
                    <li class="border-b border-rule pt-3 last:border-b-0">
                        <div class="flex items-baseline justify-between gap-6">
                            <a href="{{ route('products.show', $product) }}" class="min-w-0 break-words font-semibold underline-offset-4 hover:underline">{{ $product->name }}</a>
                            <p class="shrink-0 text-sm tabular-nums"><span class="text-base font-bold text-reorder">{{ number_format($product->quantity) }}</span> in stock, reorder at {{ number_format($product->low_stock_threshold) }}</p>
                        </div>
                        <x-stock-bar :product="$product" class="h-10" />
                    </li>
                @empty
                    <li class="py-3">Nothing to reorder.</li>
                @endforelse
            </ul>
        </section>

        <section aria-labelledby="recent-heading">
            <h2 id="recent-heading" class="text-xl font-bold">Recent stock changes</h2>
            <ul class="mt-2">
                @forelse ($movements as $movement)
                    <x-stock-movement :movement="$movement" show-product />
                @empty
                    <li class="py-3">No stock changes yet. Open a <a href="{{ route('products.index') }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">product</a> to record one.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-shop-layout>
