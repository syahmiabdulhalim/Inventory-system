@php
    $lowCount = $products->filter->isLowStock()->count();
    $canEdit = auth()->user()->hasAnyRole(['admin', 'manager']);
    // The reorder point sits at 40% of every bar, so it forms one line down the list.
    $columns = $canEdit
        ? 'md:grid-cols-[12rem_minmax(0,1fr)_7rem_8rem_7rem]'
        : 'md:grid-cols-[12rem_minmax(0,1fr)_7rem_8rem]';
@endphp

<x-shop-layout title="Products">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold">Products</h1>
            @if ($products->isNotEmpty())
                <p class="mt-1 text-lg {{ $lowCount ? 'font-semibold text-reorder' : 'text-steel' }}">
                    {{ $lowCount ? $lowCount.' '.Str::plural('product', $lowCount).' to reorder' : 'Nothing to reorder' }}
                </p>
            @endif
        </div>
        @if ($canEdit)
            <a href="{{ route('products.create') }}" class="rounded-sm bg-board px-5 py-2.5 font-semibold text-white hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-board">Add product</a>
        @endif
    </div>

    @if ($products->isEmpty())
        <p class="mt-10 text-lg">{{ $canEdit ? 'No products yet. Add your first one to start tracking stock.' : 'No products yet. They will show here once a manager adds them.' }}</p>
    @else
        <div class="mt-10 hidden gap-x-6 pb-2 text-sm text-steel md:grid {{ $columns }}" aria-hidden="true">
            <span>Product</span>
            <span class="relative"><span class="absolute left-[40%] -translate-x-1/2 whitespace-nowrap font-medium text-ink">Reorder point</span></span>
            <span class="text-right">In stock</span>
            <span class="text-right">Price</span>
        </div>
        <ul class="mt-6 border-y border-rule md:mt-0">
            @foreach ($products as $product)
                @php
                    $low = $product->isLowStock();
                    $fill = $product->low_stock_threshold > 0
                        ? min(100, $product->quantity / $product->low_stock_threshold * 40)
                        : ($product->quantity > 0 ? 100 : 0);
                @endphp
                <li class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-6 border-b border-rule last:border-b-0 {{ $columns }}">
                    <div class="pt-4 md:py-4">
                        <h2 class="break-words font-semibold">{{ $product->name }}</h2>
                        <p class="break-words text-sm text-steel">SKU {{ $product->sku }}</p>
                    </div>
                    <div class="relative order-last col-span-2 flex h-12 items-center md:order-none md:col-span-1 md:h-auto" aria-hidden="true">
                        <div class="h-3 w-full bg-rule">
                            <div class="h-full {{ $low ? 'bg-reorder' : 'bg-board' }}" style="width: {{ round($fill, 1) }}%"></div>
                        </div>
                        <div class="absolute -top-px bottom-0 left-[40%] w-0.5 bg-ink"></div>
                    </div>
                    <div class="pt-4 text-right tabular-nums md:py-4">
                        <p class="text-xl font-bold leading-6 {{ $low ? 'text-reorder' : '' }}">{{ number_format($product->quantity) }}<span class="text-sm font-medium md:sr-only"> in stock</span></p>
                        <p class="text-sm {{ $low ? 'font-semibold text-reorder' : 'text-steel' }}">{{ $low ? 'Reorder now' : 'Reorder at '.number_format($product->low_stock_threshold) }}</p>
                    </div>
                    <p class="pt-1 tabular-nums md:py-4 md:text-right">RM{{ number_format($product->price, 2) }}</p>
                    @if ($canEdit)
                        <div class="flex items-start justify-end gap-4 pt-1 md:py-4">
                            <a href="{{ route('products.edit', $product) }}" aria-label="Edit {{ $product->name }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Edit</a>
                            @role('admin')
                                <form action="{{ route('products.destroy', $product) }}" method="POST" onsubmit="return confirm('Delete this product?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" aria-label="Delete {{ $product->name }}" class="font-medium underline underline-offset-4 hover:text-reorder">Delete</button>
                                </form>
                            @endrole
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</x-shop-layout>
