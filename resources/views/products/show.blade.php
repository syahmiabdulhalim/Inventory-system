@php
    $low = $product->isLowStock();
@endphp

<x-shop-layout :title="$product->name">
    @if (session('status'))
        <p role="status" class="mb-8 border-l-4 border-board bg-white px-4 py-3 font-medium">{{ session('status') }}</p>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <h1 class="break-words text-3xl font-bold">{{ $product->name }}</h1>
            <p class="mt-1 break-words text-steel">SKU {{ $product->sku }}, RM{{ number_format($product->price, 2) }}</p>
            @if ($product->description)
                <p class="mt-3 max-w-prose break-words">{{ $product->description }}</p>
            @endif
        </div>
        @hasanyrole('admin|manager')
            <a href="{{ route('products.edit', $product) }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Edit product</a>
        @endhasanyrole
    </div>

    <div class="mt-8 flex items-baseline justify-between gap-6 tabular-nums">
        <p class="text-3xl font-bold {{ $low ? 'text-reorder' : '' }}">{{ number_format($product->quantity) }} <span class="text-lg font-medium">in stock</span></p>
        <p class="{{ $low ? 'font-semibold text-reorder' : 'text-steel' }}">{{ $low ? 'Reorder now, at or below ' : 'Reorder at ' }}{{ number_format($product->low_stock_threshold) }}</p>
    </div>
    <x-stock-bar :product="$product" class="h-10" />

    <div class="mt-10 grid gap-12 md:grid-cols-2">
        @hasanyrole('admin|manager|staff')
            <section aria-labelledby="record-heading">
                <h2 id="record-heading" class="text-xl font-bold">Record a stock change</h2>
                <form action="{{ route('products.movements.store', $product) }}" method="POST" class="mt-5 space-y-6">
                    @csrf
                    <fieldset @error('reason') aria-describedby="reason-error" @enderror>
                        <legend class="font-medium">Reason</legend>
                        <div class="mt-2 grid grid-cols-2 gap-x-4 gap-y-3">
                            @foreach (App\Models\StockMovement::REASONS as $value => $label)
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="reason" value="{{ $value }}" required @checked(old('reason') === $value) class="border-steel text-board focus:ring-board">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        @error('reason')
                            <p id="reason-error" class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>
                        @enderror
                    </fieldset>
                    <x-product-field name="amount" label="Amount" type="number" hint="For a stock count, enter the number on the shelf." required min="0" max="1000000" />
                    <x-product-field name="note" label="Note (optional)" maxlength="255" />
                    <button type="submit" class="rounded-sm bg-board px-5 py-2.5 font-semibold text-white hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-board">Record change</button>
                </form>
            </section>
        @endhasanyrole

        <section aria-labelledby="history-heading">
            <h2 id="history-heading" class="text-xl font-bold">History</h2>
            <ul class="mt-2">
                @forelse ($movements as $movement)
                    <x-stock-movement :movement="$movement" />
                @empty
                    <li class="py-3">No stock changes yet.</li>
                @endforelse
            </ul>
            @if ($movements->hasPages())
                <nav aria-label="History pages" class="mt-4 flex gap-6 font-medium text-board">
                    @if ($movements->previousPageUrl())<a href="{{ $movements->previousPageUrl() }}" class="underline underline-offset-4 hover:text-ink">Newer</a>@endif
                    @if ($movements->nextPageUrl())<a href="{{ $movements->nextPageUrl() }}" class="underline underline-offset-4 hover:text-ink">Older</a>@endif
                </nav>
            @endif
        </section>
    </div>
</x-shop-layout>
