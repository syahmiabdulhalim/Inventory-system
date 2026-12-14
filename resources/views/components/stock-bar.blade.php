@props(['product'])

@php
    // The reorder point sits at 40% of every bar, so stacked bars share one line.
    $fill = $product->low_stock_threshold > 0
        ? min(100, $product->quantity / $product->low_stock_threshold * 40)
        : ($product->quantity > 0 ? 100 : 0);
@endphp

<div {{ $attributes->merge(['class' => 'relative flex items-center']) }} aria-hidden="true">
    <div class="h-3 w-full bg-rule">
        <div class="h-full {{ $product->isLowStock() ? 'bg-reorder' : 'bg-board' }}" style="width: {{ round($fill, 1) }}%"></div>
    </div>
    <div class="absolute -top-px bottom-0 left-[40%] w-0.5 bg-ink"></div>
</div>
