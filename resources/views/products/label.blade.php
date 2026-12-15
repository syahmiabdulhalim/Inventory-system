<div class="label">
    <div class="top">
        <div class="name">{{ $product->name }}</div>
        <div class="price">{{ App\Support\Settings::money($product->price) }}</div>
    </div>
    <x-barcode :code="$code" />
    <div class="code">{{ $code }}</div>
</div>
