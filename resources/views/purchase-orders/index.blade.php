@php($canBuy = auth()->user()->hasAnyRole(['admin', 'manager']))
<x-shop-layout title="Purchase orders">
    @if ($canBuy)
        <x-slot:actions>
            <form action="{{ route('purchase-orders.drafts') }}" method="POST">
                @csrf
                <button type="submit" class="rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Draft from reorder list</button>
            </form>
            <x-shop-button :href="route('purchase-orders.create')"><x-icon name="plus" class="!h-4 !w-4" />New order</x-shop-button>
        </x-slot:actions>
    @endif

    <nav aria-label="Order status" class="flex gap-1 overflow-x-auto border-b border-rule">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('purchase-orders.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                class="-mb-px whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $tab === $key ? 'border-board text-board' : 'border-transparent text-steel hover:text-ink' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <x-panel aria-labelledby="orders-heading">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="orders-heading" class="font-semibold">{{ number_format($orders->total()) }} {{ Str::plural('order', $orders->total()) }}</h2>
            <form action="{{ route('purchase-orders.index') }}" method="GET" role="search" class="relative w-full sm:w-72">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <button type="submit" aria-label="Search orders" class="absolute inset-y-0 left-0 px-3 text-steel hover:text-ink"><x-icon name="search" class="!h-4 !w-4" /></button>
                <input type="search" name="search" value="{{ $search }}" maxlength="100" autocomplete="off" aria-label="Search orders" placeholder="PO number or supplier"
                    class="w-full rounded-lg border-steel py-2 pl-9 text-sm placeholder:text-steel focus:border-board focus:ring-board">
            </form>
        </div>

        @if ($orders->isEmpty())
            <p class="mt-4 text-steel">
                @if ($search !== '')
                    No order matches "{{ $search }}".
                @elseif ($tab === 'open')
                    Nothing on order.@if ($canBuy) <a href="{{ route('purchase-orders.create', ['reorder' => 1]) }}" class="font-medium text-board underline underline-offset-4">Order what needs reordering</a>@endif
                @else
                    No orders here yet.
                @endif
            </p>
        @else
            <x-table class="mt-3" caption="Purchase orders"
                :columns="['Order', 'Supplier', 'Status', 'Arrived' => 'right', 'Total' => 'right wide', 'Deliver to' => 'left wide', 'Expected' => 'left wide']">
                @foreach ($orders as $order)
                    @php([$got, $want] = [$order->lines->sum('received'), $order->lines->sum('quantity')])
                    <tr class="relative border-t border-rule align-middle hover:bg-mist focus-within:bg-mist">
                        <td class="py-3 pr-4">
                            <a href="{{ route('purchase-orders.show', $order) }}" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $order->number() }}</a>
                        </td>
                        <td class="break-words py-3 pr-4">{{ $order->supplier->name }}</td>
                        <td class="py-3 pr-4"><x-po-status :order="$order" /></td>
                        <td class="whitespace-nowrap py-3 pl-4 text-right">{{ number_format($got) }} <span class="text-steel">of {{ number_format($want) }}</span></td>
                        <td class="py-3 pl-4 text-right max-sm:hidden">{{ App\Support\Settings::money($order->total()) }}</td>
                        <td class="py-3 pl-6 pr-4 max-sm:hidden">{{ $order->branch->name }}</td>
                        <td class="whitespace-nowrap py-3 pl-6 max-sm:hidden {{ $order->isLate() ? 'font-medium text-reorder' : 'text-steel' }}">{{ $order->expected_on?->format('j M Y') ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-table>
            <div class="mt-3">{{ $orders->links() }}</div>
        @endif
    </x-panel>
</x-shop-layout>
