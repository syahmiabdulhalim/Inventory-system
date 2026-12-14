@props(['product'])

@php($latest = $product->latestMovement)

<li class="relative flex flex-col rounded-xl bg-mist p-1 focus-within:outline focus-within:outline-2 focus-within:outline-board hover:bg-rule">
    <div class="flex flex-1 items-stretch justify-between gap-3 p-3">
        <div class="flex min-w-0 flex-col items-start">
            <x-stock-status :product="$product" />
            <h3 class="mt-auto break-words pt-6 font-semibold">
                <a href="{{ route('products.show', $product) }}" class="outline-none after:absolute after:inset-0">{{ $product->name }}</a>
            </h3>
            <p class="mt-0.5 break-all text-sm text-steel">{{ $product->sku }}</p>
            <p class="text-sm text-steel">RM{{ number_format($product->price, 2) }}</p>
        </div>
        <x-product-photo :product="$product" class="h-28 w-28" />
    </div>
    <div class="rounded-lg border border-rule bg-white p-3 text-sm">
        <div class="flex items-baseline justify-between gap-3 tabular-nums">
            <p><span class="font-semibold {{ $product->isLowStock() ? 'text-reorder' : '' }}">{{ number_format($product->quantity) }}</span> in stock</p>
            <p class="text-steel">Reorder at {{ number_format($product->low_stock_threshold) }}</p>
        </div>
        <x-stock-bar :product="$product" class="my-3" />
        @if ($latest)
            <div class="flex justify-between gap-3">
                <p class="shrink-0">{{ $latest->label() }}</p>
                <p class="truncate text-steel">{{ $latest->reason === 'existing' ? '' : ($latest->user->name ?? 'Deleted user').', ' }}{{ $latest->created_at->diffForHumans() }}</p>
            </div>
        @else
            <p class="text-steel">No stock changes yet</p>
        @endif
    </div>
</li>
