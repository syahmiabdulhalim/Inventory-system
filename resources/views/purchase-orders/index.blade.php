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

    @if ($moves->isNotEmpty())
        {{-- Cheaper than buying: another branch has more than it needs (see Rebalance). --}}
        <x-panel aria-labelledby="moves-heading">
            <x-list-header id="moves-heading" :title="'Move before you buy: '.$moves->count().' '.Str::plural('product', $moves->count())" />
            <p class="mt-1 max-w-prose text-sm text-steel">These are at or below their reorder point at one branch while another has more than it needs. Moving leaves the giver above its own reorder point. Press Move once the stock is on its way.</p>
            @error('amount')<p role="alert" class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>@enderror
            <x-table class="mt-3" caption="Stock to move between branches" :columns="['Product', 'From', 'To', 'Amount' => 'right', 'Actions' => 'right']">
                @foreach ($moves->take(25) as $move)
                    <tr class="border-t border-rule align-middle">
                        <td class="py-3 pr-4"><a href="{{ route('products.show', $move['product']) }}" data-popout-page="view" class="font-medium hover:underline">{{ $move['product']->name }}</a><span class="block text-steel">SKU {{ $move['product']->sku }}</span></td>
                        <td class="py-3 pr-4">{{ $move['from']->name }}</td>
                        <td class="py-3 pr-4">{{ $move['to']->name }}</td>
                        <td class="py-3 pl-4 text-right font-semibold">{{ number_format($move['amount']) }}</td>
                        <td class="py-3 pl-4 text-right">
                            <form action="{{ route('stock.moves.store') }}" method="POST"
                                data-confirm="Move {{ $move['amount'] }} {{ $move['product']->name }} from {{ $move['from']->name }} to {{ $move['to']->name }}?"
                                data-confirm-detail="{{ $move['from']->name }} goes down by {{ $move['amount'] }} and {{ $move['to']->name }} goes up, both now. Do it once the stock is on its way."
                                data-confirm-button="Move" data-confirm-tone="go">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $move['product']->id }}">
                                <input type="hidden" name="from_branch_id" value="{{ $move['from']->id }}">
                                <input type="hidden" name="to_branch_id" value="{{ $move['to']->id }}">
                                <input type="hidden" name="amount" value="{{ $move['amount'] }}">
                                <button type="submit" class="rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Move<span class="sr-only"> {{ $move['product']->name }}</span></button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </x-table>
            @if ($moves->count() > 25)<p class="mt-3 text-sm text-steel">And {{ $moves->count() - 25 }} more after these.</p>@endif
        </x-panel>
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
                :columns="['Order', 'Supplier', 'Status', 'Arrived' => 'right', 'Total' => 'right wide', 'Deliver to' => 'left wide', 'Expected' => 'left wide', 'Actions' => 'right wide']">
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
                        <td class="relative z-10 whitespace-nowrap py-3 pl-4 text-right max-sm:hidden"><div class="flex justify-end gap-0.5">
                            <x-row-action icon="eye" :label="'View '.$order->number()" :href="route('purchase-orders.show', $order)" />
                            {{-- Same rule as the order page: only before anything has arrived. --}}
                            @if ($canBuy && in_array($order->status, ['draft', 'ordered']) && ! $got)
                                <x-row-action icon="pencil" :label="'Edit '.$order->number()" :href="route('purchase-orders.edit', $order)" />
                            @endif
                            <x-row-action icon="download" :label="'PDF of '.$order->number()" :href="route('purchase-orders.pdf', $order)" />
                        </div></td>
                    </tr>
                @endforeach
            </x-table>
            {{ $orders->links() }}
        @endif
    </x-panel>
</x-shop-layout>
