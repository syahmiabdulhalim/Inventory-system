@php
    $new = ! $order->exists;
    $symbol = App\Support\Settings::currencySymbol();
    $decimals = App\Support\Settings::decimals();
    // Line errors by key, like "lines.0.quantity", for the rows Alpine draws.
    $lineErrors = collect($errors->getMessages())->filter(fn ($m, $key) => str_starts_with($key, 'lines'))->map(fn ($m) => $m[0]);
    $select = 'mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board';
@endphp
<x-shop-layout :title="$new ? 'New purchase order' : 'Edit '.$order->number()" :crumbs="$new ? [] : [route('purchase-orders.show', $order) => $order->number()]">
    <form action="{{ $new ? route('purchase-orders.store') : route('purchase-orders.update', $order) }}" method="POST" class="space-y-3"
        x-data="{
            lines: {{ Js::from($lines->map(fn ($l) => ['product_id' => (string) ($l['product_id'] ?? ''), 'quantity' => (string) ($l['quantity'] ?? ''), 'unit_cost' => (string) ($l['unit_cost'] ?? '')])) }},
            costs: {{ Js::from($products->mapWithKeys(fn ($p) => [$p->id => $p->cost_price])) }},
            errors: {{ Js::from($lineErrors) }},
            add() { this.lines.push({ product_id: '', quantity: '', unit_cost: '' }); this.$nextTick(() => this.$el.querySelector('[data-line]:last-of-type select')?.focus()); },
            picked(line) { if (line.unit_cost === '' && this.costs[line.product_id] != null) line.unit_cost = String(this.costs[line.product_id]); },
            total() { return this.lines.reduce((sum, l) => sum + (parseFloat(l.quantity) || 0) * (parseFloat(l.unit_cost) || 0), 0); },
            money(n) { return '{{ $symbol }}' + n.toLocaleString('en', { minimumFractionDigits: {{ $decimals }}, maximumFractionDigits: {{ $decimals }} }); },
        }" x-init="if (! lines.length) add()">
        @csrf
        @unless ($new) @method('PUT') @endunless

        <x-panel>
            @if ($suppliers->isEmpty())
                <p class="text-sm font-medium text-reorder">Add a supplier first. <a href="{{ route('suppliers.create') }}" class="text-board underline underline-offset-4">Add supplier</a></p>
            @endif
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (['supplier_id' => ['Supplier', $suppliers, 'Choose a supplier'], 'branch_id' => ['Deliver to', $branches, null]] as $field => [$label, $options, $placeholder])
                    @php($error = $errors->first($field))
                    <div>
                        <label for="{{ $field }}" class="text-sm font-medium">{{ $label }}</label>
                        <select id="{{ $field }}" name="{{ $field }}" required class="{{ $select }} {{ $error ? '!border-reorder' : '' }}" @if ($error) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif>
                            @if ($placeholder)<option value="">{{ $placeholder }}</option>@endif
                            @foreach ($options as $option)
                                <option value="{{ $option->id }}" @selected((string) old($field, $order->$field) === (string) $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        @if ($error)<p id="{{ $field }}-error" class="mt-1 text-sm font-medium text-reorder">{{ $error }}</p>@endif
                    </div>
                @endforeach
                <x-product-field name="expected_on" label="Expected (optional)" type="date" :value="$order->expected_on?->format('Y-m-d')" :min="$new ? today()->format('Y-m-d') : null" />
            </div>
            <div class="mt-5">
                <x-product-field name="note" label="Note for the supplier (optional)" type="textarea" :value="$order->note" maxlength="1000" hint="Printed on the order, like delivery instructions." />
            </div>
        </x-panel>

        <x-panel aria-labelledby="items-heading">
            <div class="flex items-center justify-between gap-3">
                <h2 id="items-heading" class="font-semibold">Items</h2>
                <p class="text-sm">Total <strong class="tabular-nums" x-text="money(total())"></strong></p>
            </div>
            @if ($errors->has('lines'))<p class="mt-2 text-sm font-medium text-reorder">{{ $errors->first('lines') }}</p>@endif

            <div class="mt-3 space-y-3">
                <template x-for="(line, i) in lines" :key="i">
                    <div data-line class="grid gap-3 rounded-xl border border-rule p-3 sm:grid-cols-[minmax(0,1fr)_7rem_9rem_auto] sm:items-start">
                        <div>
                            <label :for="'line-product-' + i" class="text-sm font-medium">Product</label>
                            <select :id="'line-product-' + i" :name="'lines[' + i + '][product_id]'" x-model="line.product_id" @change="picked(line)" required class="{{ $select }}"
                                :class="errors['lines.' + i + '.product_id'] && '!border-reorder'">
                                <option value="">Choose a product</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sku }})</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-sm font-medium text-reorder" x-show="errors['lines.' + i + '.product_id']" x-text="errors['lines.' + i + '.product_id']"></p>
                        </div>
                        <div>
                            <label :for="'line-qty-' + i" class="text-sm font-medium">Amount</label>
                            <input type="number" :id="'line-qty-' + i" :name="'lines[' + i + '][quantity]'" x-model="line.quantity" required min="1" max="1000000" class="{{ $select }}"
                                :class="errors['lines.' + i + '.quantity'] && '!border-reorder'">
                            <p class="mt-1 text-sm font-medium text-reorder" x-show="errors['lines.' + i + '.quantity']" x-text="errors['lines.' + i + '.quantity']"></p>
                        </div>
                        <div>
                            <label :for="'line-cost-' + i" class="text-sm font-medium">Cost each ({{ $symbol }})</label>
                            <input type="number" :id="'line-cost-' + i" :name="'lines[' + i + '][unit_cost]'" x-model="line.unit_cost" required min="0" max="{{ App\Support\Settings::maxPrice() }}" step="{{ $decimals ? '0.01' : '1' }}" class="{{ $select }}"
                                :class="errors['lines.' + i + '.unit_cost'] && '!border-reorder'">
                            <p class="mt-1 text-sm font-medium text-reorder" x-show="errors['lines.' + i + '.unit_cost']" x-text="errors['lines.' + i + '.unit_cost']"></p>
                        </div>
                        <div class="flex items-center justify-between gap-3 sm:block sm:pt-7 sm:text-right">
                            <span class="text-sm tabular-nums text-steel" x-text="money((parseFloat(line.quantity) || 0) * (parseFloat(line.unit_cost) || 0))"></span>
                            <button type="button" @click="lines.splice(i, 1); errors = {}" x-show="lines.length > 1" class="text-sm font-medium text-reorder underline-offset-4 hover:underline sm:block sm:ml-auto">Remove<span class="sr-only"> line <span x-text="i + 1"></span></span></button>
                        </div>
                    </div>
                </template>
            </div>
            <button type="button" @click="add()" class="mt-3 inline-flex items-center gap-2 rounded-lg border border-steel bg-white px-3 py-2 text-sm font-medium hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board"><x-icon name="plus" class="!h-4 !w-4" />Add item</button>
        </x-panel>

        <div class="flex flex-wrap items-center gap-3">
            @if ($new)
                <label class="flex w-full items-center gap-2 text-sm"><input type="checkbox" name="email" value="1" @checked(old('email', true)) class="h-4 w-4 rounded border-steel text-board focus:ring-board">With "mark as ordered", email the PDF to the supplier (if they have an email)</label>
                <x-shop-button name="action" value="order">Save and mark as ordered</x-shop-button>
                <button type="submit" name="action" value="draft" class="rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Save as draft</button>
            @else
                <x-shop-button>Save changes</x-shop-button>
            @endif
            <a href="{{ $new ? route('purchase-orders.index') : route('purchase-orders.show', $order) }}" class="text-sm font-medium underline-offset-4 hover:underline">Cancel</a>
        </div>
    </form>
</x-shop-layout>
