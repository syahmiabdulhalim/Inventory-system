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
            <h2 id="list-heading" class="flex flex-wrap items-center gap-3 font-semibold">{{ number_format($products->total()) }} {{ Str::plural('product', $products->total()) }}{{ $reorderOnly ? ' to reorder' : '' }}
                @if ($reorderOnly && $canEdit && $products->total())
                    <a href="{{ route('purchase-orders.create', ['reorder' => 1]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-board px-2.5 py-1 text-sm font-medium text-board hover:bg-board hover:text-white"><x-icon name="truck" class="!h-4 !w-4" />Order these</a>
                @endif
            </h2>
            <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                <form action="{{ route('products.index') }}" method="GET" role="search" class="relative w-full sm:w-72" data-scan-form>
                    @if ($reorderOnly)<input type="hidden" name="reorder" value="1">@endif
                    <button type="submit" aria-label="Search" class="absolute inset-y-0 left-0 px-3 text-steel hover:text-ink"><x-icon name="search" class="!h-4 !w-4" /></button>
                    {{-- Focused on load so a scanner can be used straight away. --}}
                    <input type="search" name="search" value="{{ $search }}" maxlength="255" autofocus autocomplete="off" aria-label="Search or scan a barcode" placeholder="Search or scan a barcode" class="w-full rounded-lg border-steel py-2 pl-9 pr-11 text-sm placeholder:text-steel focus:border-board focus:ring-board">
                    <button type="button" hidden data-scan-camera aria-label="Scan with camera" class="absolute inset-y-0 right-0 px-3 text-steel hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board"><x-icon name="camera" class="!h-4 !w-4" /></button>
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
            <x-table class="mt-3" caption="Products at {{ $branch->name }}"
                :columns="['Product', 'Status', 'In stock' => 'right', 'Reorder at' => 'right wide', 'Price' => 'right wide', 'Last change' => 'left wide']">
                @foreach ($products as $product)
                    @php($latest = $product->latestMovement)
                    <tr class="relative border-t border-rule align-middle hover:bg-mist focus-within:bg-mist">
                        <td class="py-2 pr-4">
                            <div class="flex items-center gap-3">
                                <x-product-photo :product="$product" class="h-10 w-10 shrink-0" />
                                <div class="min-w-0">
                                    {{-- The whole row opens the product. --}}
                                    <a href="{{ route('products.show', $product) }}" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $product->name }}</a>
                                    <p class="break-all text-steel">SKU {{ $product->sku }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="py-2 pr-4"><x-stock-status :product="$product" /></td>
                        <td class="py-2 pl-4 text-right font-semibold {{ $product->isLowStock() ? 'text-reorder' : '' }}">{{ number_format($product->quantity) }}</td>
                        <td class="py-2 pl-4 text-right text-steel max-sm:hidden">{{ number_format($product->low_stock_threshold) }}</td>
                        <td class="py-2 pl-4 text-right max-sm:hidden">{{ App\Support\Settings::money($product->price) }}</td>
                        <td class="py-2 pl-6 text-steel max-sm:hidden">
                            @if ($latest)
                                <span class="text-ink">{{ $latest->label() }}</span>, {{ $latest->created_at->diffForHumans() }}
                            @else
                                No changes yet
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-table>
            {{ $products->links() }}
        @elseif ($narrowed)
            <p class="mt-6">No products match. <a href="{{ route('products.index') }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Show all products</a>
                @if ($canEdit && preg_match('/^[A-Za-z0-9-]{4,64}$/', $search))
                    or <a href="{{ route('products.create', ['barcode' => $search]) }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">add a product with barcode {{ $search }}</a>
                @endif
            </p>
        @else
            <p class="mt-6">{{ $canEdit ? 'No products yet. Add your first one to start tracking stock.' : 'No products yet. They will show here once a manager adds them.' }}</p>
        @endif
    </x-panel>
</x-shop-layout>
