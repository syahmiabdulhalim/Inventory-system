@php
    $checked = isset($rows);
    $count = fn (string $action) => $checked ? collect($rows)->where('action', $action)->count() : 0;
    $fieldLabel = ['name' => 'name', 'barcode' => 'barcode', 'description' => 'description', 'price' => 'price', 'cost_price' => 'cost', 'quantity' => 'quantity', 'low_stock_threshold' => 'reorder point', 'supplier_id' => 'supplier'];
@endphp

<x-shop-layout title="Import products">
    <x-panel aria-labelledby="upload-heading">
        <h2 id="upload-heading" class="font-semibold">{{ $checked ? 'Checked '.$fileName : 'Add or change many products from a spreadsheet' }}</h2>
        @unless ($checked)
            <ol class="mt-2 max-w-prose list-decimal space-y-1 pl-5 text-sm">
                <li><a href="{{ route('products.import.template') }}" class="font-medium text-board underline-offset-4 hover:underline">Download the template</a>, or use your own sheet with a header row. Only <strong>SKU</strong> is a must; Name and Price too for new products.</li>
                <li>A SKU already here changes that product, using only the cells you filled in. A new SKU adds a product.</li>
                <li>Quantity is the stock at <strong>{{ $branch->name }}</strong>. For a product already here it is saved as a stock count.</li>
                <li>In Excel: File, Save as, <strong>CSV UTF-8</strong>. Up to {{ number_format(App\Services\Products\ProductImport::MAX_ROWS) }} rows.</li>
            </ol>
        @endunless

        <form action="{{ route('products.import.check') }}" method="POST" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-[16rem] flex-1">
                <x-product-field name="file" :label="$checked ? 'Choose the file again after fixing it' : 'CSV file'" type="file" accept=".csv,text/csv" required />
            </div>
            <x-shop-button>Check file</x-shop-button>
        </form>
        <p class="mt-2 text-sm text-steel">Checking saves nothing. You see every change first.</p>
    </x-panel>

    @if ($checked && $problems)
        <x-panel aria-labelledby="problems-heading" class="!border-reorder">
            <h2 id="problems-heading" class="font-semibold text-reorder">{{ count($problems) }} {{ Str::plural('row', count($problems)) }} to fix first. Nothing was saved.</h2>
            <p class="mt-1 text-sm text-steel">Fix these in your spreadsheet, save it as CSV again, and check it again.</p>
            <ul class="mt-3 max-h-96 space-y-1 overflow-y-auto text-sm">
                @foreach (array_slice($problems, 0, 200) as $problem)
                    <li class="break-words">{{ $problem }}</li>
                @endforeach
                @if (count($problems) > 200)<li class="text-steel">and {{ count($problems) - 200 }} more.</li>@endif
            </ul>
        </x-panel>
    @elseif ($checked && $rows)
        <x-panel aria-labelledby="preview-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="preview-heading" class="font-semibold">{{ $count('new') }} to add, {{ $count('update') }} to change, {{ $count('same') }} the same</h2>
                @if ($count('new') + $count('update'))
                    <form action="{{ route('products.import.store') }}" method="POST"
                        data-confirm="Save {{ $count('new') + $count('update') }} products?" data-confirm-detail="{{ $count('new') }} added and {{ $count('update') }} changed at {{ $branch->name }}. Stock changes go in each product's history." data-confirm-button="Save" data-confirm-tone="go">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <x-shop-button>Save all</x-shop-button>
                    </form>
                @endif
            </div>
            <x-table class="mt-4" caption="What the file will do" :columns="['Row' => 'right', 'SKU', 'Name', 'Result']">
                @foreach (array_slice($rows, 0, 300) as $row)
                    <tr class="border-t border-rule align-top">
                        <td class="py-2 pr-4 text-right tabular-nums text-steel">{{ $row['line'] }}</td>
                        <td class="break-all py-2 pl-4">{{ $row['sku'] }}</td>
                        <td class="break-words py-2 pl-4">{{ $row['name'] }}</td>
                        <td class="py-2 pl-4">
                            @if ($row['action'] === 'new')
                                <span class="font-medium text-board">New</span>, {{ number_format((int) $row['data']['quantity']) }} in stock
                            @elseif ($row['action'] === 'update')
                                <span class="font-medium">Changes</span> {{ collect($row['changes'])->map(fn ($field) => $fieldLabel[$field] ?? $field)->implode(', ') }}
                            @else
                                <span class="text-steel">No change</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-table>
            @if (count($rows) > 300)<p class="mt-2 text-sm text-steel">Showing the first 300 of {{ number_format(count($rows)) }} rows.</p>@endif
        </x-panel>
    @elseif ($checked)
        <x-panel><p class="text-sm">The file has a header row but no products under it.</p></x-panel>
    @endif
</x-shop-layout>
