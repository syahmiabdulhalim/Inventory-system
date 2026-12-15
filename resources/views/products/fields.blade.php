<x-product-field name="name" label="Name" :value="$product->name ?? null" required maxlength="255" />
<x-product-field name="description" label="Description (optional)" type="textarea" :value="$product->description ?? null" maxlength="2000" />
<x-product-field name="sku" label="SKU" :value="$product->sku ?? null" hint="Each product needs its own code. Letters, numbers, dots, dashes or underscores, no spaces." required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*" />
<div class="grid gap-5 sm:grid-cols-2">
    @empty($product)
        <x-product-field name="quantity" label="Opening stock" type="number" :hint="'How many '.$branch->name.' has now.'" required min="0" max="1000000" />
    @endempty
    <x-product-field name="low_stock_threshold" label="Reorder point" type="number" :value="$product->low_stock_threshold ?? App\Support\Settings::get('products.default_reorder_point')" :hint="isset($product) ? 'For '.$branch->name.' only. Stock at or below this number is marked for reorder.' : 'Starts the same at every branch. Change it for one branch by editing the product there.'" required min="0" max="1000000" />
</div>
@php($suppliers = App\Models\Purchasing\Supplier::orderBy('name')->get(['id', 'name']))
@if ($suppliers->isNotEmpty())
    <div>
        <label for="supplier_id" class="text-sm font-medium">Supplier (optional)</label>
        <select id="supplier_id" name="supplier_id" aria-describedby="supplier_id-hint" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
            <option value="">None</option>
            @foreach ($suppliers as $supplier)
                <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $product->supplier_id ?? '') === (string) $supplier->id)>{{ $supplier->name }}</option>
            @endforeach
        </select>
        <p id="supplier_id-hint" class="mt-1 text-sm text-steel">Who you usually buy it from. Reorders to them start with it.</p>
        @error('supplier_id')<p class="mt-1 text-sm font-medium text-reorder">{{ $message }}</p>@enderror
    </div>
@endif
@if (isset($product) && App\Support\Settings::get('reorder.auto_points'))
    <label class="flex items-start gap-3 text-sm">
        <input type="hidden" name="reorder_auto" value="0">
        <input type="checkbox" name="reorder_auto" value="1" @checked(old('reorder_auto', $product->reorder_auto)) class="mt-0.5 rounded border-steel text-board focus:ring-board">
        <span><span class="font-medium">Work out the reorder point from sales</span><span class="block text-steel">Every morning, for {{ $branch->name }}. Untick to keep the number above, like for a seasonal item.</span></span>
    </label>
@endif
<x-product-field name="barcode" label="Barcode (optional)" :value="$product->barcode ?? request('barcode')" hint="The number under the bars. Leave empty if you scan the SKU instead." maxlength="64" pattern="[A-Za-z0-9\-]+" inputmode="numeric" autocomplete="off" />
<div class="grid gap-5 sm:grid-cols-2">
    <x-product-field name="price" :label="'Price ('.App\Support\Settings::currencySymbol().')'" type="number" :value="$product->price ?? null" hint="What customers pay." required min="0" :max="App\Support\Settings::maxPrice()" :step="App\Support\Settings::maxPrice() > 1000000 ? 1 : 0.01" />
    <x-product-field name="cost_price" :label="'Cost ('.App\Support\Settings::currencySymbol().', optional)'" type="number" :value="$product->cost_price ?? null" hint="What you pay for one. Used for profit; staff don't see it." min="0" :max="App\Support\Settings::maxPrice()" :step="App\Support\Settings::maxPrice() > 1000000 ? 1 : 0.01" />
</div>
<div class="flex items-start gap-4">
    @isset($product->photo)
        <x-product-photo :product="$product" class="h-20 w-20" />
    @endisset
    <div class="min-w-0 flex-1">
        <x-product-field name="photo" label="Main photo (optional)" type="file" :hint="isset($product->photo) ? 'Choose a photo to replace this one, or take one with the camera.' : 'Choose a photo or take one with the camera.'" accept="image/jpeg,image/png,image/webp" data-photos />
    </div>
</div>
{{-- More photos: a gallery on the product page. The buttons join forms outside this one (edit page), as forms can't nest. --}}
@php($photoError = $errors->first('photos') ?: $errors->first('photos.*'))
<div>
    <label for="photos" class="text-sm font-medium">More photos (optional)</label>
    @if (isset($product) && $product->exists && $product->photos->isNotEmpty())
        <ul class="mt-2 flex flex-wrap gap-3">
            @foreach ($product->photos as $photo)
                <li class="w-24">
                    <img src="{{ asset('storage/'.$photo->path) }}" alt="" class="h-24 w-24 rounded-lg bg-mist object-cover">
                    <div class="mt-1 flex flex-col items-start">
                        <button type="submit" form="photo-main-{{ $photo->id }}" class="rounded-lg px-2 py-1 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board -ml-2 text-board">Make main<span class="sr-only"> photo</span></button>
                        <button type="submit" form="photo-remove-{{ $photo->id }}" class="rounded-lg px-2 py-1 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board -ml-2 text-reorder">Remove<span class="sr-only"> this photo</span></button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
    <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" data-photos
        class="mt-1 block w-full rounded-lg border bg-white p-2 text-sm text-ink focus:border-board focus:ring-board {{ $photoError ? 'border-reorder' : 'border-steel' }}" aria-describedby="photos-hint{{ $photoError ? ' photos-error' : '' }}" @if ($photoError) aria-invalid="true" @endif>
    <p id="photos-hint" class="mt-1 text-sm text-steel">Up to {{ App\Models\Products\ProductPhoto::MAX }}. Big camera photos are made smaller before they are sent.</p>
    @if ($photoError)<p id="photos-error" class="mt-1 text-sm font-medium text-reorder">{{ $photoError }}</p>@endif
</div>
