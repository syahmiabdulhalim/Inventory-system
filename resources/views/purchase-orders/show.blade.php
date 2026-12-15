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
            <form action="{{ route('purchase-orders.status', $order) }}" method="POST" class="flex flex-wrap items-center gap-3">
                @csrf
                <input type="hidden" name="to" value="ordered">
                @if ($order->supplier->email)
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="email" value="1" checked class="h-4 w-4 rounded border-steel text-board focus:ring-board">Email the PDF to {{ $order->supplier->email }}</label>
                @endif
                <x-shop-button>Mark as ordered</x-shop-button>
            </form>
        @endif
    </x-slot:actions>

    @error('email')
        <p role="alert" class="rounded-2xl border border-reorder bg-white px-5 py-3 text-sm font-medium text-reorder shadow-card">{{ $message }}</p>
    @enderror

    <x-panel aria-label="Order">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <x-po-status :order="$order" />
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ $money($order->total()) }}</p>
                <p class="text-sm text-steel">{{ $order->lines->count() }} {{ Str::plural('item', $order->lines->count()) }}, {{ number_format($order->lines->sum('received')) }} of {{ number_format($order->lines->sum('quantity')) }} arrived</p>
            </div>
            @if ($order->status === 'draft')
                <p class="max-w-sm rounded-lg bg-mist px-3 py-2 text-sm">
                    Not sent yet. <strong>Mark as ordered</strong> {{ $order->supplier->email ? 'emails the PDF to the supplier.' : 'when you have sent the PDF. Add an email to the supplier to send it from here.' }}
                </p>
            @elseif ($order->isOpen())
                {{-- Whether the supplier has it: when it went, and a way to send it (again). --}}
                <div class="max-w-sm rounded-lg bg-mist px-3 py-2 text-sm">
                    @if ($order->emailed_at)
                        Emailed to {{ $order->emailed_to }} on {{ $order->emailed_at->tz(config('app.shop_timezone'))->format('j M Y, g:i a') }}.
                    @else
                        Not emailed from here.
                    @endif
                    @if ($canBuy && $order->supplier->email)
                        <form action="{{ route('purchase-orders.email', $order) }}" method="POST" class="mt-1"
                            data-confirm="Email {{ $order->number() }} to {{ $order->supplier->email }}?" data-confirm-detail="The supplier gets the PDF again. Replies come to you." data-confirm-button="Send" data-confirm-tone="go">
                            @csrf
                            <button type="submit" class="font-medium text-board underline-offset-4 hover:underline">{{ $order->emailed_at ? 'Send again' : 'Email it to the supplier' }}</button>
                        </form>
                    @endif
                </div>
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
                <dd class="mt-0.5 {{ $order->isLate() ? 'font-medium text-reorder' : '' }}">{{ $order->expected_on?->format('j M Y') ?? 'Not set' }}{{ $order->isLate() ? ', '.$order->daysLate().' '.Str::plural('day', $order->daysLate()).' late' : '' }}</dd>
                @if ($order->isLate())
                    @if ($order->chased_at)
                        <dd class="text-steel">Supplier asked {{ $order->chased_at->tz(config('app.shop_timezone'))->format('j M, g:i a') }}</dd>
                    @endif
                    @if ($canBuy && $order->supplier->email)
                        <dd>
                            <form action="{{ route('purchase-orders.chase', $order) }}" method="POST"
                                data-confirm="Ask {{ $order->supplier->name }} when it comes?" data-confirm-detail="They get an email to {{ $order->supplier->email }} with what is still to come and the PDF. Replies come to you." data-confirm-button="Send" data-confirm-tone="go">
                                @csrf
                                <button type="submit" class="font-medium text-board underline-offset-4 hover:underline">{{ $order->chased_at ? 'Ask again' : 'Ask the supplier when it comes' }}</button>
                            </form>
                        </dd>
                    @endif
                @endif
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
            <form action="{{ route('purchase-orders.receive', $order) }}" method="POST" enctype="multipart/form-data" x-data>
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
                    <div class="min-w-[14rem] flex-1">
                        @include('purchase-orders.file-input', ['id' => 'receive-files', 'label' => 'Delivery order or invoice (optional)'])
                    </div>
                    <x-shop-button>Add to stock</x-shop-button>
                </div>
            </form>
        </x-panel>
    @endif

    {{-- The supplier's paperwork. Private: opened through the app, never by a public link. --}}
    @php($canAttach = auth()->user()->can('purchase_orders.manage') || auth()->user()->can('stock.manage'))
    @if ($order->files->isNotEmpty() || $canAttach)
        <x-panel aria-labelledby="files-heading">
            <h2 id="files-heading" class="font-semibold">Invoices and delivery orders</h2>
            @if ($order->files->isNotEmpty())
                <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach ($order->files as $file)
                        <li class="flex items-center gap-3 rounded-lg border border-rule p-2">
                            <a href="{{ route('purchase-orders.files.show', [$order, $file]) }}" target="_blank" rel="noopener" class="flex min-w-0 flex-1 items-center gap-3 underline-offset-4 hover:underline">
                                @if ($file->isImage())
                                    <img src="{{ route('purchase-orders.files.show', [$order, $file]) }}" alt="" loading="lazy" class="h-12 w-12 shrink-0 rounded-md bg-mist object-cover">
                                @else
                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md bg-mist text-xs font-semibold text-steel">PDF</span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium">{{ $file->name }}</span>
                                    <span class="block text-xs text-steel">{{ $file->user?->name ?? 'Someone' }}, {{ $file->created_at->tz(config('app.shop_timezone'))->format('j M Y') }}</span>
                                </span>
                            </a>
                            @if ($canBuy)
                                <x-row-action icon="trash" :label="'Remove '.$file->name" :action="route('purchase-orders.files.destroy', [$order, $file])" method="DELETE"
                                    :confirm="'Remove '.$file->name.'?'" confirm-detail="The file is deleted from this order." confirm-button="Remove file" danger />
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-1 text-sm text-steel">Nothing yet. Add the supplier's invoice or delivery order so it is easy to find later.</p>
            @endif
            @if ($canAttach)
                <form action="{{ route('purchase-orders.files.store', $order) }}" method="POST" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-[14rem] flex-1">
                        @include('purchase-orders.file-input', ['id' => 'files', 'label' => 'Add photos or PDFs'])
                    </div>
                    <x-shop-button>Add</x-shop-button>
                </form>
            @endif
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
                data-confirm="{{ ($order->status === 'partial' ? 'Close ' : 'Cancel ').$order->number() }}?" data-confirm-button="{{ $order->status === 'partial' ? 'Close order' : 'Cancel order' }}"
                data-confirm-detail="{{ $order->status === 'partial' ? 'What has not arrived is no longer expected. What arrived stays in stock.' : 'It stays in the list as cancelled. Nothing changes in stock.' }}">
                @csrf
                <input type="hidden" name="to" value="{{ $order->status === 'partial' ? 'closed' : 'cancelled' }}">
                <button type="submit" class="rounded-lg border border-reorder px-4 py-2 text-sm font-semibold text-reorder hover:bg-reorder hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-reorder">
                    {{ $order->status === 'partial' ? 'Close short' : 'Cancel order' }}
                </button>
            </form>
        </x-panel>
    @endif
</x-shop-layout>
