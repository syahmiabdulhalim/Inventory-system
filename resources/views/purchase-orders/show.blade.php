@php
    $canBuy = auth()->user()->can('purchase_orders.manage');
    $canReceive = auth()->user()->can('stock.manage');
    $anyArrived = $order->lines->sum('received') > 0;
    $editable = $canBuy && in_array($order->status, ['draft', 'ordered']) && ! $anyArrived;
    $money = fn ($n) => App\Support\Settings::money($n);
    $quiet = 'rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
@endphp
<x-shop-layout :title="$order->number()">
    <x-slot:actions>
        <a href="{{ route('purchase-orders.pdf', $order) }}" class="{{ $quiet }} inline-flex items-center gap-2"><x-icon name="download" class="!h-4 !w-4" />PDF</a>
        @if ($editable)
            <a href="{{ route('purchase-orders.edit', $order) }}" class="{{ $quiet }}">Edit</a>
        @endif
        @if ($canBuy && $order->status === 'draft')
            <form action="{{ route('purchase-orders.status', $order) }}" method="POST">
                @csrf
                <input type="hidden" name="to" value="ordered">
                <x-shop-button>Mark as ordered</x-shop-button>
            </form>
        @endif
    </x-slot:actions>

    <x-panel aria-label="Order">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <x-po-status :order="$order" />
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ $money($order->total()) }}</p>
                <p class="text-sm text-steel">{{ $order->lines->count() }} {{ Str::plural('item', $order->lines->count()) }}, {{ number_format($order->lines->sum('received')) }} of {{ number_format($order->lines->sum('quantity')) }} arrived</p>
            </div>
            @if ($order->status === 'draft')
                <p class="max-w-sm rounded-lg bg-mist px-3 py-2 text-sm">Not sent yet. Send the PDF to the supplier, then press <strong>Mark as ordered</strong>.</p>
            @endif
        </div>
        <dl class="mt-5 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <dt class="text-steel">Supplier</dt>
                <dd class="mt-0.5 break-words">
                    @if ($canBuy && ! $order->supplier->trashed())
                        <a href="{{ route('suppliers.edit', $order->supplier) }}" class="font-medium text-board underline-offset-4 hover:underline">{{ $order->supplier->name }}</a>
                    @else
                        <span class="font-medium">{{ $order->supplier->name }}</span>
                    @endif
                    @foreach ([$order->supplier->contact_name, $order->supplier->phone, $order->supplier->email] as $detail)
                        @if ($detail)<span class="block text-steel">{{ $detail }}</span>@endif
                    @endforeach
                </dd>
            </div>
            <div><dt class="text-steel">Deliver to</dt><dd class="mt-0.5 font-medium">{{ $order->branch->name }}</dd></div>
            <div>
                <dt class="text-steel">Expected</dt>
                <dd class="mt-0.5 {{ $order->isLate() ? 'font-medium text-reorder' : '' }}">{{ $order->expected_on?->format('j M Y') ?? 'Not set' }}{{ $order->isLate() ? ', late' : '' }}</dd>
            </div>
            <div>
                <dt class="text-steel">Ordered</dt>
                <dd class="mt-0.5">{{ $order->ordered_at?->tz(config('app.shop_timezone'))->format('j M Y') ?? 'Not yet' }}<span class="block text-steel">Made by {{ $order->user->name ?? 'a deleted user' }}</span></dd>
            </div>
        </dl>
        @if ($order->note)
            <p class="mt-4 max-w-prose whitespace-pre-line break-words rounded-lg bg-mist px-3 py-2 text-sm">{{ $order->note }}</p>
        @endif
    </x-panel>

    @if ($order->isOpen() && $canReceive)
        {{-- Receiving: type what came in the box. "Everything arrived" fills the rest in. --}}
        <x-panel aria-labelledby="receive-heading">
            <form action="{{ route('purchase-orders.receive', $order) }}" method="POST" x-data>
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="receive-heading" class="font-semibold">Receive goods at {{ $order->branch->name }}</h2>
                    <button type="button" @click="$root.querySelectorAll('[data-remaining]').forEach(i => i.value = i.dataset.remaining)" class="text-sm font-medium text-board underline-offset-4 hover:underline">Everything arrived</button>
                </div>
                <p class="mt-1 text-sm text-steel">Count what is in the delivery. It is added to stock, and the cost each becomes the product's cost price.</p>
                @error('receive')<p class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>@enderror
                <x-table class="mt-3" caption="Items still to come" :columns="['Product', 'To come' => 'right', 'Arrived now' => 'right']">
                    @foreach ($order->lines->filter(fn ($l) => $l->remaining() > 0) as $line)
                        @php($error = $errors->first('receive.'.$line->id))
                        <tr class="border-t border-rule align-top">
                            <td class="py-2 pr-4"><span class="font-medium">{{ $line->product->name }}</span><span class="block text-steel">SKU {{ $line->product->sku }}</span></td>
                            <td class="py-2 pl-4 pt-3 text-right">{{ number_format($line->remaining()) }}</td>
                            <td class="py-2 pl-4 text-right">
                                <label for="receive-{{ $line->id }}" class="sr-only">Arrived now: {{ $line->product->name }}</label>
                                <input type="number" id="receive-{{ $line->id }}" name="receive[{{ $line->id }}]" value="{{ old('receive.'.$line->id) }}" data-remaining="{{ $line->remaining() }}"
                                    min="0" max="{{ $line->remaining() }}" inputmode="numeric" placeholder="0"
                                    class="w-24 rounded-lg bg-white text-right text-sm focus:border-board focus:ring-board {{ $error ? 'border-reorder' : 'border-steel' }}" @if ($error) aria-invalid="true" aria-describedby="receive-{{ $line->id }}-error" @endif>
                                @if ($error)<p id="receive-{{ $line->id }}-error" class="mt-1 max-w-[14rem] text-left text-sm font-medium text-reorder">{{ $error }}</p>@endif
                            </td>
                        </tr>
                    @endforeach
                </x-table>
                <div class="mt-4 flex flex-wrap items-end gap-3">
                    <div class="min-w-[14rem] flex-1">
                        <x-product-field name="note" label="Note (optional)" maxlength="255" hint="Like the delivery order number." />
                    </div>
                    <x-shop-button>Add to stock</x-shop-button>
                </div>
            </form>
        </x-panel>
    @endif

    <x-panel aria-labelledby="lines-heading">
        <h2 id="lines-heading" class="font-semibold">Items</h2>
        <x-table class="mt-3" caption="Items on this order" :columns="['Product', 'Ordered' => 'right', 'Arrived' => 'right', 'Cost each' => 'right wide', 'Line total' => 'right']">
            @foreach ($order->lines as $line)
                <tr class="border-t border-rule">
                    <td class="py-2 pr-4">
                        <a href="{{ route('products.show', $line->product) }}" class="font-medium underline-offset-4 hover:underline">{{ $line->product->name }}</a>{{ $line->product->trashed() ? ' (deleted)' : '' }}
                        <span class="block text-steel">SKU {{ $line->product->sku }}</span>
                    </td>
                    <td class="py-2 pl-4 text-right">{{ number_format($line->quantity) }}</td>
                    <td class="py-2 pl-4 text-right {{ $line->received >= $line->quantity ? 'text-board' : '' }}">{{ number_format($line->received) }}</td>
                    <td class="py-2 pl-4 text-right max-sm:hidden">{{ $money($line->unit_cost) }}</td>
                    <td class="py-2 pl-4 text-right font-medium">{{ $money($line->quantity * $line->unit_cost) }}</td>
                </tr>
            @endforeach
        </x-table>
    </x-panel>

    @if ($canBuy && ($order->status === 'partial' || ($editable && $order->status !== 'received')))
        <x-panel aria-labelledby="finish-heading">
            <h2 id="finish-heading" class="font-semibold">{{ $order->status === 'partial' ? 'The rest is not coming?' : 'Not needed any more?' }}</h2>
            <p class="mt-1 text-sm text-steel">
                {{ $order->status === 'partial' ? 'Closing stops waiting for the missing items. What arrived stays in stock.' : 'Cancelling keeps the order for the record. No stock changes.' }}
            </p>
            <form action="{{ route('purchase-orders.status', $order) }}" method="POST" class="mt-3"
                onsubmit="return confirm(@js(($order->status === 'partial' ? 'Close ' : 'Cancel ').$order->number().'?'))">
                @csrf
                <input type="hidden" name="to" value="{{ $order->status === 'partial' ? 'closed' : 'cancelled' }}">
                <button type="submit" class="rounded-lg border border-reorder px-4 py-2 text-sm font-semibold text-reorder hover:bg-reorder hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-reorder">
                    {{ $order->status === 'partial' ? 'Close short' : 'Cancel order' }}
                </button>
            </form>
        </x-panel>
    @endif
</x-shop-layout>
