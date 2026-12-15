@php
    $canEdit = auth()->user()->can('products.manage');
    $narrowed = $search !== '' || $reorderOnly;
@endphp

<x-shop-layout title="Products">
    @if ($canEdit)
        <x-slot:actions>
            <a href="{{ route('products.import') }}" class="rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Import</a>
            <x-shop-button :href="route('products.create')" data-popout-page="form"><x-icon name="plus" class="!h-4 !w-4" />Add product</x-shop-button>
        </x-slot:actions>
    @endif

    <x-panel aria-labelledby="list-heading">
        <x-list-header id="list-heading" :title="number_format($products->total()).' '.Str::plural('product', $products->total()).($reorderOnly ? ' to reorder' : '')">
            @if ($reorderOnly && $canEdit && $products->total())
                <x-slot:after>
                    <a href="{{ route('purchase-orders.create', ['reorder' => 1]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-board px-2.5 py-1 text-sm font-medium text-board hover:bg-board hover:text-white"><x-icon name="truck" class="!h-4 !w-4" />Order these</a>
                </x-slot:after>
            @endif
            {{-- Focused on load so a scanner can be used straight away. --}}
            <x-list-search :action="route('products.index')" :value="$search" :keep="['reorder' => $reorderOnly ? 1 : null]" placeholder="Search or scan a barcode" :maxlength="255" autofocus data-scan-form>
                <button type="button" hidden data-scan-camera aria-label="Scan with camera" class="absolute inset-y-0 right-0 px-3 text-steel hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board"><x-icon name="camera" class="!h-4 !w-4" /></button>
            </x-list-search>
            <x-filter-pills :options="[
                route('products.index', array_filter(['search' => $search])) => ['All', ! $reorderOnly],
                route('products.index', array_filter(['search' => $search, 'reorder' => 1])) => ['To reorder', $reorderOnly],
            ]" />
        </x-list-header>

        @if ($products->isNotEmpty())
            <x-table class="mt-3" caption="Products at {{ $branch->name }}"
                :columns="['Product', 'Status', 'In stock' => 'right', 'Reorder at' => 'right wide', 'Price' => 'right wide', 'Last change' => 'left wide', 'Actions' => 'right wide']">
                @foreach ($products as $product)
                    @php($latest = $product->latestMovement)
                    <tr class="relative border-t border-rule align-middle hover:bg-mist focus-within:bg-mist">
                        <td class="py-2 pr-4">
                            <div class="flex items-center gap-3">
                                <x-product-photo :product="$product" class="h-10 w-10 shrink-0" />
                                <div class="min-w-0">
                                    {{-- The whole row opens the product. --}}
                                    <a href="{{ route('products.show', $product) }}" data-popout-page="view" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $product->name }}</a>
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
                        <td class="relative z-10 whitespace-nowrap py-2 pl-4 text-right max-sm:hidden"><div class="flex justify-end gap-0.5">
                            <x-row-action icon="eye" :label="'View '.$product->name" :href="route('products.show', $product)" data-popout-page="view" />
                            @if ($canEdit)
                                <x-row-action icon="pencil" :label="'Edit '.$product->name" :href="route('products.edit', $product)" data-popout-page="form" />
                                <x-row-action icon="trash" :label="'Delete '.$product->name" danger :action="route('products.destroy', $product)" method="DELETE" :confirm="'Delete '.$product->name.'?'" confirm-detail="It disappears from every branch and marketplace sync. Its history stays in reports, and its SKU can't be used again." confirm-button="Delete product" />
                            @endif
                        </div></td>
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
