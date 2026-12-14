@php
    $canEdit = auth()->user()->hasAnyRole(['admin', 'manager']);
    $narrowed = $search !== '' || $reorderOnly;
@endphp

<x-shop-layout title="Products">
    @if ($canEdit)
        <x-slot:actions>
            <x-shop-button :href="route('products.create')"><x-icon name="plus" class="!h-4 !w-4" />Add product</x-shop-button>
        </x-slot:actions>
    @endif

    <x-panel aria-labelledby="list-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="list-heading" class="font-semibold">{{ $products->count() }} {{ Str::plural('product', $products->count()) }}{{ $reorderOnly ? ' to reorder' : '' }}</h2>
            <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                <form action="{{ route('products.index') }}" method="GET" role="search" class="relative w-full sm:w-64">
                    @if ($reorderOnly)<input type="hidden" name="reorder" value="1">@endif
                    <button type="submit" aria-label="Search" class="absolute inset-y-0 left-0 px-3 text-steel hover:text-ink"><x-icon name="search" class="!h-4 !w-4" /></button>
                    <input type="search" name="search" value="{{ $search }}" maxlength="255" aria-label="Search by name or SKU" placeholder="Search by name or SKU" class="w-full rounded-lg border-steel py-2 pl-9 text-sm placeholder:text-steel focus:border-board focus:ring-board">
                </form>
                <div class="flex rounded-lg bg-mist p-1 text-sm font-medium">
                    @foreach ([['All', false], ['To reorder', true]] as [$label, $value])
                        <a href="{{ route('products.index', array_filter(['search' => $search, 'reorder' => $value ? 1 : null])) }}" @if ($reorderOnly === $value) aria-current="true" @endif
                            class="rounded-md px-3 py-1.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $reorderOnly === $value ? 'bg-white shadow-sm ring-1 ring-rule' : 'text-steel hover:text-ink' }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
        </div>

        @if ($products->isNotEmpty())
            <ul class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($products as $product)
                    <x-product-card :product="$product" />
                @endforeach
            </ul>
        @elseif ($narrowed)
            <p class="mt-6">No products match. <a href="{{ route('products.index') }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Show all products</a></p>
        @else
            <p class="mt-6">{{ $canEdit ? 'No products yet. Add your first one to start tracking stock.' : 'No products yet. They will show here once a manager adds them.' }}</p>
        @endif
    </x-panel>
</x-shop-layout>
