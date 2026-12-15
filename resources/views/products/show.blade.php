<x-shop-layout :title="$product->name">
    <x-slot:actions>
        @role('admin')
            <form action="{{ route('products.destroy', $product) }}" method="POST" onsubmit="return confirm('Delete this product?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg px-3 py-2.5 text-sm font-medium text-reorder underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-reorder">Delete</button>
            </form>
        @endrole
        @hasanyrole('admin|manager')
            <x-shop-button :href="route('products.edit', $product)">Edit product</x-shop-button>
        @endhasanyrole
    </x-slot:actions>

    <x-panel aria-label="Stock">
        <div class="flex flex-col gap-5 sm:flex-row">
            <x-product-photo :product="$product" class="h-44 w-full !bg-mist sm:w-44 {{ $product->photo ? '' : '!hidden sm:!flex' }}" />
            <div class="flex min-w-0 flex-1 flex-col items-start">
                <x-stock-status :product="$product" />
                <p class="mt-3 break-words text-steel">SKU {{ $product->sku }}{{ $product->barcode ? ', barcode '.$product->barcode : '' }}, RM{{ number_format($product->price, 2) }}@if ($product->cost_price !== null && auth()->user()->hasAnyRole(['admin', 'manager'])), cost RM{{ number_format($product->cost_price, 2) }}@endif</p>
                @if ($product->description)
                    <p class="mt-1 max-w-prose break-words">{{ $product->description }}</p>
                @endif
                <div class="mt-auto w-full pt-5">
                    <div class="flex items-baseline justify-between gap-4 tabular-nums">
                        <p class="text-3xl font-semibold {{ $product->isLowStock() ? 'text-reorder' : '' }}">{{ number_format($product->quantity) }} <span class="text-base font-normal text-ink">in stock at {{ $branch->name }}</span></p>
                        <p class="text-sm text-steel">Reorder at {{ number_format($product->low_stock_threshold) }}</p>
                    </div>
                    <x-stock-bar :product="$product" class="mb-1 mt-3" />
                </div>
            </div>
        </div>
    </x-panel>

    <div class="grid items-start gap-3 md:grid-cols-2">
        @hasanyrole('admin|manager|staff')
            <div class="space-y-3">
                <x-panel aria-labelledby="record-heading">
                    <h2 id="record-heading" class="font-semibold">Record a stock change</h2>
                    <form action="{{ route('products.movements.store', $product) }}" method="POST" class="mt-4 space-y-5">
                        @csrf
                        <fieldset @error('reason') aria-describedby="reason-error" @enderror>
                            <legend class="text-sm font-medium">Reason</legend>
                            <div class="mt-2 grid grid-cols-2 gap-2">
                                @foreach (App\Models\Stock\StockMovement::REASONS as $value => $label)
                                    <label class="flex items-center gap-2 rounded-lg border border-rule px-3 py-2.5 text-sm has-[:checked]:border-board has-[:checked]:bg-mist">
                                        <input type="radio" name="reason" value="{{ $value }}" required @checked(old('reason') === $value) class="border-steel text-board focus:ring-board">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            @error('reason')
                                <p id="reason-error" class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>
                            @enderror
                        </fieldset>
                        <x-product-field name="amount" label="Amount" type="number" hint="For a stock count, enter the number on the shelf." required min="0" max="1000000" :autofocus="(bool) session('scanned')" />
                        <x-product-field name="note" label="Note" hint="Needed for damaged or lost, and when a count changes the number." maxlength="255" />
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

                <x-panel aria-labelledby="labels-heading">
                    <h2 id="labels-heading" class="font-semibold">Print barcode labels</h2>
                    <form action="{{ route('products.labels', $product) }}" method="GET" target="_blank" class="mt-3 space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-product-field name="copies" id="label_copies" label="How many" type="number" :value="1" required min="1" max="500" />
                            <div>
                                <label for="label_size" class="text-sm font-medium">Label size</label>
                                <select id="label_size" name="size" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
                                    <option value="sheet">A4 sheet, 24 labels (63.5 × 33.9 mm)</option>
                                    <option value="roll">Label printer roll (50 × 30 mm)</option>
                                </select>
                            </div>
                        </div>
                        <p class="text-sm text-steel">Prints {{ $product->barcode ? 'the barcode '.$product->barcode : 'the SKU '.$product->sku.' as a barcode' }}, the name and the price. Opens in a new tab.</p>
                        <x-shop-button>Open labels</x-shop-button>
                    </form>
                </x-panel>
            </div>
        @endhasanyrole

        <x-panel aria-labelledby="history-heading">
            <h2 id="history-heading" class="font-semibold">History</h2>
            <ul class="mt-1">
                @forelse ($movements as $movement)
                    <x-stock-movement :movement="$movement" />
                @empty
                    <li class="py-3 text-steel">No stock changes yet.</li>
                @endforelse
            </ul>
            @if ($movements->hasPages())
                <nav aria-label="History pages" class="mt-4 flex gap-6 text-sm font-medium text-board">
                    @if ($movements->previousPageUrl())<a href="{{ $movements->previousPageUrl() }}" class="underline underline-offset-4 hover:text-ink">Newer</a>@endif
                    @if ($movements->nextPageUrl())<a href="{{ $movements->nextPageUrl() }}" class="underline underline-offset-4 hover:text-ink">Older</a>@endif
                </nav>
            @endif
        </x-panel>
    </div>
</x-shop-layout>
