<x-product-field name="name" label="Name" :value="$product->name ?? null" required maxlength="255" />
<x-product-field name="description" label="Description (optional)" type="textarea" :value="$product->description ?? null" maxlength="2000" />
<x-product-field name="sku" label="SKU" :value="$product->sku ?? null" hint="Each product needs its own code. Letters, numbers, dots, dashes or underscores, no spaces." required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*" />
<div class="grid gap-5 sm:grid-cols-2">
    @empty($product)
        <x-product-field name="quantity" label="Opening stock" type="number" :hint="'How many '.$branch->name.' has now.'" required min="0" max="1000000" />
    @endempty
    <x-product-field name="low_stock_threshold" label="Reorder point" type="number" :value="$product->low_stock_threshold ?? null" :hint="isset($product) ? 'For '.$branch->name.' only. Stock at or below this number is marked for reorder.' : 'Starts the same at every branch. Change it for one branch by editing the product there.'" required min="0" max="1000000" />
</div>
<x-product-field name="price" label="Price (RM)" type="number" :value="$product->price ?? null" required min="0" max="999999.99" step="0.01" />
<div class="flex items-start gap-4">
    @isset($product->photo)
        <x-product-photo :product="$product" class="h-20 w-20" />
    @endisset
    <div class="min-w-0 flex-1">
        <x-product-field name="photo" label="Photo (optional)" type="file" :hint="isset($product->photo) ? 'Choose a file to replace this photo. JPG, PNG or WebP, up to 2 MB.' : 'JPG, PNG or WebP, up to 2 MB.'" accept="image/jpeg,image/png,image/webp" />
    </div>
</div>
