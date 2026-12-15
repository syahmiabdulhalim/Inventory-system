{{-- In the pop-out (X-Popout) the product is only looked at: no stock forms, and a link to the full page to change stock. --}}
@php
    $popout = request()->hasHeader('X-Popout');
@endphp
<x-shop-layout :title="$product->name">
    <x-slot:actions>
        @if ($popout)
            @can('stock.manage')
                <a href="{{ route('products.show', $product) }}" class="rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Change stock</a>
            @endcan
        @endif
        @can('products.manage')
            <x-shop-button :href="route('products.edit', $product)" data-popout-page="form">Edit product</x-shop-button>
        @endcan
    </x-slot:actions>

    <x-panel aria-label="Stock">
        <div class="flex flex-col gap-5 sm:flex-row">
            <div class="shrink-0 sm:w-44">
                @if ($product->photo)
                    <a href="{{ asset('storage/'.$product->photo) }}" target="_blank" rel="noopener"><x-product-photo :product="$product" class="h-44 w-full !bg-mist" /><span class="sr-only">Open the photo</span></a>
                @else
                    <x-product-photo :product="$product" class="h-44 w-full !bg-mist max-sm:!hidden" />
                @endif
                @if ($product->photos->isNotEmpty())
                    <ul class="mt-2 grid grid-cols-4 gap-1.5" aria-label="More photos">
                        @foreach ($product->photos as $photo)
                            <li><a href="{{ asset('storage/'.$photo->path) }}" target="_blank" rel="noopener" class="block focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                                <img src="{{ asset('storage/'.$photo->path) }}" alt="Photo {{ $loop->iteration + 1 }} of {{ $product->name }}" loading="lazy" class="aspect-square w-full rounded-md bg-mist object-cover"></a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div class="flex min-w-0 flex-1 flex-col items-start">
                <x-stock-status :product="$product" />
                <p class="mt-3 break-words text-steel">SKU {{ $product->sku }}{{ $product->barcode ? ', barcode '.$product->barcode : '' }}, {{ App\Support\Settings::money($product->price) }}@if ($product->cost_price !== null && auth()->user()->can('costs.view')), cost {{ App\Support\Settings::money($product->cost_price) }}@endif</p>
                @if ($product->description)
                    <p class="mt-1 max-w-prose break-words">{{ $product->description }}</p>
                @endif
                <div class="mt-auto w-full pt-5">
                    <div class="flex items-baseline justify-between gap-4 tabular-nums">
                        <p class="text-3xl font-semibold {{ $product->isLowStock() ? 'text-reorder' : '' }}">{{ number_format($product->quantity) }} <span class="text-base font-normal text-ink">in stock at {{ $branch->name }}</span></p>
                        <p class="text-right text-sm text-steel">Reorder at {{ number_format($product->low_stock_threshold) }}
                            @if ($basis)
                                <span class="block">{{ $basis['daily'] > 0 ? 'From sales: '.rtrim(rtrim(number_format($basis['daily'], 1), '0'), '.').' a day, '.rtrim(rtrim(number_format($basis['lead'], 1), '0'), '.').' days to arrive' : 'Set from sales once it sells' }}</span>
                            @endif
                            @if ($onOrder)<span class="block font-medium text-ink">{{ number_format($onOrder) }} on order</span>@endif
                        </p>
                    </div>
                    <x-stock-bar :product="$product" class="mb-1 mt-3" />
                </div>
            </div>
        </div>
    </x-panel>

    <div @class(['grid items-start gap-3', 'md:grid-cols-2' => ! $popout])>
        @if (! $popout && auth()->user()->can('stock.manage'))
            {{-- On phones the panels join the page grid so History can come before label printing. --}}
            <div class="max-md:contents md:space-y-3">
                <x-panel aria-labelledby="record-heading">
                    <h2 id="record-heading" class="font-semibold">Record a stock change</h2>
                    @php
                        // value => [label, what it does]: + adds, - takes away, = sets the number.
                        $reasons = collect(['received' => '+', 'sold' => '-', 'damaged' => '-', 'count' => '='])
                            ->map(fn ($effect, $value) => [App\Models\Stock\StockMovement::REASONS[$value], $effect])
                            ->merge(App\Models\Stock\StockReason::where('active', true)->orderBy('name')->get()
                                ->mapWithKeys(fn ($r) => ['custom:'.$r->id => [$r->name, $r->direction === 'in' ? '+' : '-']]));
                        $sign = ['+' => '+', '-' => '−', '=' => '='];
                    @endphp
                    <form action="{{ route('products.movements.store', $product) }}" method="POST" enctype="multipart/form-data" class="mt-4 space-y-5"
                        x-data="{ reason: @js(old('reason', '')), amount: @js((string) old('amount', '')), now: {{ $product->quantity }}, effects: @js($reasons->map(fn ($r) => $r[1])) }">
                        @csrf
                        <fieldset @error('reason') aria-describedby="reason-error" @enderror>
                            <legend class="text-sm font-medium">Reason</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                @foreach ($reasons as $value => [$label, $effect])
                                    <label class="flex items-center gap-2 rounded-lg border border-rule px-3 py-2.5 text-sm has-[:checked]:border-board has-[:checked]:bg-mist">
                                        <input type="radio" name="reason" value="{{ $value }}" required x-model="reason" @checked(old('reason') === $value) class="border-steel text-board focus:ring-board">
                                        <span class="min-w-0 flex-1">{{ $label }}</span>
                                        <span class="font-semibold tabular-nums text-steel" aria-hidden="true">{{ $sign[$effect] }}</span>
                                        <span class="sr-only">({{ ['+' => 'adds stock', '-' => 'takes stock away', '=' => 'sets the number'][$effect] }})</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('reason')
                                <p id="reason-error" class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>
                            @enderror
                        </fieldset>
                        {{-- The label says what the number means for the chosen reason; the line under it shows the result before saving. --}}
                        <x-product-field name="amount" label="Amount" type="number" required min="0" max="1000000" :autofocus="(bool) session('scanned')"
                            x-model="amount" live-label="({ received: 'How many came in', sold: 'How many sold', damaged: 'How many damaged or lost', count: 'Number on the shelf now' })[reason] ?? (effects[reason] === '+' ? 'How many to add' : effects[reason] === '-' ? 'How many to take away' : 'Amount')" />
                        <p class="-mt-3 text-sm font-medium tabular-nums" aria-live="polite" x-cloak x-show="reason && amount !== ''"
                            x-data="{ get after() { const n = parseInt(amount, 10) || 0; const e = effects[reason]; return e === '=' ? n : e === '+' ? now + n : now - n; } }"
                            :class="after < 0 ? 'text-reorder' : 'text-ink'"
                            x-text="after < 0 ? 'Only ' + now + ' in stock. Check the amount, or record a stock count first.' : 'Stock goes from ' + now + ' to ' + after + '.'"></p>
                        <x-product-field name="note" label="Note" hint="Needed for damaged or lost, when a count changes the number, and for some of your own reasons." maxlength="255" />
                        {{-- Proof for stock that goes out other than a sale; capture opens the phone camera. --}}
                        <div x-show="effects[reason] === '-' && reason !== 'sold'" x-cloak>
                            <x-product-field name="photo" :label="App\Support\Settings::get('stock.photo_for_damaged') ? 'Photo of the damage' : 'Photo (optional)'" type="file"
                                hint="Take one with the phone camera. Only people who see this branch can open it." accept="image/jpeg,image/png,image/webp" capture="environment" data-photos />
                        </div>
                        <x-shop-button>Record change</x-shop-button>
                    </form>
                </x-panel>

                @if ($otherBranches->isNotEmpty())
                    <x-panel aria-labelledby="transfer-heading">
                        <h2 id="transfer-heading" class="font-semibold">Send to another branch</h2>
                        <form action="{{ route('products.transfers.store', $product) }}" method="POST" class="mt-4 space-y-5">
                            @csrf
                            <div>
                                <label for="to_branch_id" class="text-sm font-medium">To</label>
                                <select id="to_branch_id" name="to_branch_id" required @error('to_branch_id') aria-invalid="true" aria-describedby="to_branch_id-error" @enderror
                                    class="mt-1 block w-full rounded-lg bg-white text-sm focus:border-board focus:ring-board {{ $errors->has('to_branch_id') ? 'border-reorder' : 'border-steel' }}">
                                    @foreach ($otherBranches as $other)
                                        <option value="{{ $other->id }}" @selected((int) old('to_branch_id') === $other->id)>{{ $other->name }}</option>
                                    @endforeach
                                </select>
                                @error('to_branch_id')
                                    <p id="to_branch_id-error" class="mt-1 text-sm font-medium text-reorder">{{ $message }}</p>
                                @enderror
                            </div>
                            <x-product-field name="transfer_amount" label="Amount" type="number" :hint="'Taken from '.$branch->name.' and added there.'" required min="1" max="1000000" />
                            <x-product-field name="transfer_note" label="Note (optional)" maxlength="255" />
                            <x-shop-button>Send stock</x-shop-button>
                        </form>
                    </x-panel>
                @endif

                <x-panel aria-labelledby="labels-heading" class="max-md:order-last">
                    <h2 id="labels-heading" class="font-semibold">Print barcode labels</h2>
                    <form action="{{ route('products.labels', $product) }}" method="GET" target="_blank" class="mt-3 space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-product-field name="copies" id="label_copies" label="How many" type="number" :value="1" required min="1" max="500" />
                            <div>
                                <label for="label_size" class="text-sm font-medium">Label size</label>
                                <select id="label_size" name="size" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
                                    @php($labelSize = App\Support\Settings::get('products.label_size'))
                                    <option value="sheet" @selected($labelSize === 'sheet')>A4 sheet, 24 labels (63.5 × 33.9 mm)</option>
                                    <option value="roll" @selected($labelSize === 'roll')>Label printer roll (50 × 30 mm)</option>
                                </select>
                            </div>
                        </div>
                        <p class="text-sm text-steel">Prints {{ $product->barcode ? 'the barcode '.$product->barcode : 'the SKU '.$product->sku.' as a barcode' }}, the name and the price. Opens in a new tab.</p>
                        <x-shop-button>Open labels</x-shop-button>
                    </form>
                </x-panel>
            </div>
        @endif

        <x-panel aria-labelledby="history-heading">
            <h2 id="history-heading" class="font-semibold">History</h2>
            <ul class="mt-1">
                @forelse ($movements as $movement)
                    <x-stock-movement :movement="$movement" />
                @empty
                    <li class="py-3 text-steel">No stock changes yet.</li>
                @endforelse
            </ul>
            {{ $movements->links() }}
        </x-panel>
    </div>
</x-shop-layout>
