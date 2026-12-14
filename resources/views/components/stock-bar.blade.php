@props(['product'])

@php
    // The reorder point sits at 40% of every bar.
    $fill = $product->low_stock_threshold > 0
        ? min(100, $product->quantity / $product->low_stock_threshold * 40)
        : ($product->quantity > 0 ? 100 : 0);
@endphp

<div {{ $attributes->merge(['class' => 'relative']) }} aria-hidden="true">
    <div class="h-1.5 overflow-hidden rounded-full bg-hatch">
        <div class="h-full rounded-full {{ $product->isLowStock() ? 'bg-reorder' : 'bg-bar' }}" style="width: {{ round($fill, 1) }}%"></div>
    </div>
    <div class="absolute -inset-y-1 left-[40%] w-0.5 rounded-full bg-ink"></div>
</div>
