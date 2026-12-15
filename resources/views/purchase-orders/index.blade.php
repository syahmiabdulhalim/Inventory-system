@php($canBuy = auth()->user()->can('purchase_orders.manage'))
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

    <x-panel aria-labelledby="orders-heading">
        <x-list-header id="orders-heading" :title="number_format($orders->total()).' '.Str::plural('order', $orders->total())">
            <x-list-search :action="route('purchase-orders.index')" :value="$search" :keep="['tab' => $tab]" placeholder="PO number or supplier" />
            <x-filter-pills label="Order status" :options="collect($tabs)->mapWithKeys(fn ($label, $key) => [route('purchase-orders.index', ['tab' => $key]) => [$label, $tab === $key]])->all()" />
        </x-list-header>

        @if ($orders->isEmpty())
            <p class="mt-6">
                @if ($search !== '')
                    No order matches "{{ $search }}". <a href="{{ route('purchase-orders.index', ['tab' => $tab]) }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Show all orders</a>
                @elseif ($tab === 'open')
                    Nothing on order.@if ($canBuy) <a href="{{ route('purchase-orders.create', ['reorder' => 1]) }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Order what needs reordering</a>@endif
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
            {{ $orders->links() }}
        @endif
    </x-panel>
</x-shop-layout>
