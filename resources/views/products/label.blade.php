<div class="label">
    <div class="top">
        <div class="name">{{ $product->name }}</div>
        <div class="price">RM{{ number_format($product->price, 2) }}</div>
    </div>
    <x-barcode :code="$code" />
    <div class="code">{{ $code }}</div>
</div>
