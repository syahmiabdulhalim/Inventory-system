<x-shop-layout title="Suppliers">
    <x-slot:actions>
        <x-shop-button :href="route('suppliers.create')"><x-icon name="plus" class="!h-4 !w-4" />Add supplier</x-shop-button>
    </x-slot:actions>

    @error('supplier')
        <p role="alert" class="rounded-lg border border-reorder bg-white p-3 text-sm font-medium text-reorder">{{ $message }}</p>
    @enderror

    <x-panel aria-labelledby="suppliers-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="suppliers-heading" class="font-semibold">{{ number_format($suppliers->total()) }} {{ Str::plural('supplier', $suppliers->total()) }}</h2>
            <form action="{{ route('suppliers.index') }}" method="GET" role="search" class="relative w-full sm:w-72">
                <button type="submit" aria-label="Search suppliers" class="absolute inset-y-0 left-0 px-3 text-steel hover:text-ink"><x-icon name="search" class="!h-4 !w-4" /></button>
                <input type="search" name="search" value="{{ $search }}" maxlength="100" autocomplete="off" aria-label="Search suppliers" placeholder="Name, contact, phone or email"
                    class="w-full rounded-lg border-steel py-2 pl-9 text-sm placeholder:text-steel focus:border-board focus:ring-board">
            </form>
        </div>

        @if ($suppliers->isEmpty())
            <p class="mt-4 text-steel">
                @if ($search !== '')
                    No supplier matches "{{ $search }}". <a href="{{ route('suppliers.index') }}" class="font-medium text-board underline underline-offset-4">Show all</a>
                @else
                    No suppliers yet. Add the people you buy from, then make purchase orders to them.
                @endif
            </p>
        @else
            <x-table class="mt-3" caption="Suppliers" :columns="['Supplier', 'Contact' => 'left wide', 'Products' => 'right wide', 'Open orders' => 'right', 'On time' => 'right wide', 'Days to arrive' => 'right wide', '']">
                @foreach ($suppliers as $supplier)
                    <tr class="relative border-t border-rule align-middle hover:bg-mist focus-within:bg-mist">
                        <td class="py-3 pr-4">
                            <a href="{{ route('suppliers.edit', $supplier) }}" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $supplier->name }}</a>
                        </td>
                        <td class="py-3 pl-6 pr-4 text-steel max-sm:hidden">
                            {{ collect([$supplier->contact_name, $supplier->phone, $supplier->email])->filter()->implode(' · ') ?: '—' }}
                        </td>
                        @php($score = $supplier->performance())
                        <td class="py-3 pl-4 text-right max-sm:hidden">{{ number_format($supplier->products_count) }}</td>
                        <td class="py-3 pl-4 text-right {{ $supplier->open_orders_count ? 'font-semibold' : 'text-steel' }}">{{ number_format($supplier->open_orders_count) }}</td>
                        <td class="py-3 pl-4 text-right max-sm:hidden {{ $score['on_time'] !== null && $score['on_time'] < 80 ? 'font-semibold text-reorder' : '' }}">{{ $score['on_time'] === null ? '—' : $score['on_time'].'%' }}</td>
                        <td class="py-3 pl-4 text-right max-sm:hidden">{{ $score['days'] ?? '—' }}</td>
                        <td class="relative z-10 py-3 pl-4 text-right">
                            <a href="{{ route('purchase-orders.create', ['supplier' => $supplier->id, 'reorder' => 1]) }}" class="whitespace-nowrap text-sm font-medium text-board underline-offset-4 hover:underline">New order<span class="sr-only"> to {{ $supplier->name }}</span></a>
                        </td>
                    </tr>
                @endforeach
            </x-table>
            <div class="mt-3">{{ $suppliers->links() }}</div>
        @endif
    </x-panel>
</x-shop-layout>
