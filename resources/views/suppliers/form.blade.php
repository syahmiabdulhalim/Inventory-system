@php($new = ! $supplier->exists)
<x-shop-layout :title="$new ? 'Add supplier' : $supplier->name">
    @unless ($new)
        <x-slot:actions>
            <x-shop-button :href="route('purchase-orders.create', ['supplier' => $supplier->id, 'reorder' => 1])"><x-icon name="plus" class="!h-4 !w-4" />New order</x-shop-button>
        </x-slot:actions>
    @endunless

    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,42rem)_minmax(0,1fr)]">
        <x-panel>
            <form action="{{ $new ? route('suppliers.store') : route('suppliers.update', $supplier) }}" method="POST">
                @csrf
                @unless ($new) @method('PUT') @endunless
                <div class="space-y-5">
                <x-product-field name="name" label="Name" :value="$supplier->name" required maxlength="100" autocomplete="off" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-product-field name="contact_name" label="Contact person (optional)" :value="$supplier->contact_name" maxlength="100" autocomplete="off" />
                    <x-product-field name="phone" label="Phone (optional)" type="tel" :value="$supplier->phone" maxlength="30" hint="Like +60 12-345 6789." autocomplete="off" />
                </div>
                <x-product-field name="email" label="Email (optional)" type="email" :value="$supplier->email" maxlength="255" autocomplete="off" />
                <x-product-field name="notes" label="Notes (optional)" type="textarea" :value="$supplier->notes" maxlength="1000" hint="Payment terms, delivery days, account number." />
                <div class="flex items-center gap-5 pt-1">
                    <x-shop-button>{{ $new ? 'Add supplier' : 'Save changes' }}</x-shop-button>
                    <a href="{{ route('suppliers.index') }}" class="text-sm font-medium underline-offset-4 hover:underline">Cancel</a>
                </div>
                </div>
            </form>
        </x-panel>

        @unless ($new)
            <div class="space-y-3">
                @php($score = $supplier->performance())
                <x-panel aria-labelledby="score-heading">
                    <h2 id="score-heading" class="font-semibold">How they deliver</h2>
                    @if ($score['orders'] === 0)
                        <p class="mt-2 text-steel">Shown once an order from them is finished.</p>
                    @else
                        <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                            <div><dt class="text-steel">On time</dt><dd class="mt-0.5 text-xl font-semibold {{ $score['on_time'] !== null && $score['on_time'] < 80 ? 'text-reorder' : '' }}">{{ $score['on_time'] === null ? '—' : $score['on_time'].'%' }}</dd></div>
                            <div><dt class="text-steel">Days to arrive</dt><dd class="mt-0.5 text-xl font-semibold">{{ $score['days'] ?? '—' }}</dd></div>
                            <div><dt class="text-steel">Closed short</dt><dd class="mt-0.5 text-xl font-semibold">{{ $score['short'] }}%</dd></div>
                        </dl>
                        <p class="mt-2 text-sm text-steel">From {{ $score['orders'] }} finished {{ Str::plural('order', $score['orders']) }}. On time counts orders with an expected date.</p>
                    @endif
                </x-panel>

                <x-panel aria-labelledby="orders-heading">
                    <h2 id="orders-heading" class="font-semibold">Latest orders</h2>
                    @if ($orders->isEmpty())
                        <p class="mt-2 text-steel">No orders yet.</p>
                    @else
                        <ul class="mt-2">
                            @foreach ($orders as $order)
                                <li class="flex items-center justify-between gap-3 border-b border-rule py-2 last:border-b-0">
                                    <a href="{{ route('purchase-orders.show', $order) }}" class="font-medium text-board underline-offset-4 hover:underline">{{ $order->number() }}</a>
                                    <span class="text-sm text-steel">{{ $order->branch->name }}, {{ App\Support\Settings::money($order->total()) }}</span>
                                    <x-po-status :order="$order" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-panel>

                <x-panel aria-labelledby="remove-heading">
                    <h2 id="remove-heading" class="font-semibold text-reorder">Remove this supplier</h2>
                    <p class="mt-1 text-sm text-steel">Its past orders are kept. Its products stay, with no supplier set.</p>
                    <form action="{{ route('suppliers.destroy', $supplier) }}" method="POST" class="mt-3" data-confirm="Remove {{ $supplier->name }}?" data-confirm-detail="Its past orders are kept. Its products stay, without a supplier." data-confirm-button="Remove supplier">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg border border-reorder px-4 py-2 text-sm font-semibold text-reorder hover:bg-reorder hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-reorder">Remove {{ $supplier->name }}</button>
                    </form>
                </x-panel>
            </div>
        @endunless
    </div>
</x-shop-layout>
