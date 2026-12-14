@props(['product'])

@php
    [$label, $dot] = match (true) {
        $product->quantity === 0 => ['Out of stock', 'bg-reorder'],
        $product->isLowStock() => ['Reorder now', 'bg-reorder'],
        default => ['In stock', 'bg-bar'],
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 rounded-full border border-rule bg-white px-2.5 py-1 text-xs font-medium']) }}>
    <span class="h-1.5 w-1.5 rounded-full {{ $dot }}"></span>{{ $label }}
</span>
