@props(['movement', 'showProduct' => false])

<li class="flex justify-between gap-6 border-b border-rule py-3 last:border-b-0">
    <div class="min-w-0">
        @if ($showProduct)
            <p class="break-words font-semibold">
                @if ($movement->product->trashed())
                    {{ $movement->product->name }} <span class="text-sm font-normal text-steel">(deleted)</span>
                @else
                    <a href="{{ route('products.show', $movement->product) }}" class="underline-offset-4 hover:underline">{{ $movement->product->name }}</a>
                @endif
            </p>
            <p class="text-sm">{{ $movement->label() }}</p>
        @else
            <p class="font-semibold">{{ $movement->label() }}</p>
        @endif
        <p class="break-words text-sm text-steel">
            @if ($movement->byName()){{ $movement->byName() }},@endif
            <time datetime="{{ $movement->created_at->toIso8601String() }}">{{ $showProduct ? $movement->created_at->diffForHumans() : $movement->created_at->timezone(config('app.shop_timezone'))->format('j M Y, g:i a') }}</time>
        </p>
        @if ($movement->unit_price !== null)
            <p class="text-sm text-steel">{{ App\Support\Settings::money($movement->unit_price) }} each</p>
        @endif
        @if ($movement->note)
            <p class="mt-1 break-words text-sm">{{ $movement->note }}</p>
        @endif
        @if ($movement->photo)
            <a href="{{ route('movements.photo', $movement) }}" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-sm font-medium text-board underline-offset-4 hover:underline"><x-icon name="camera" class="!h-4 !w-4" />Photo</a>
        @endif
    </div>
    <div class="shrink-0 text-right tabular-nums">
        <p class="font-bold">{{ $movement->change === 0 ? 'No change' : ($movement->change > 0 ? '+' : '−').number_format(abs($movement->change)) }}</p>
        <p class="text-sm text-steel">{{ number_format($movement->quantity_after) }} in stock</p>
    </div>
</li>
