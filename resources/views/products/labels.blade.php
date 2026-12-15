<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Labels for {{ $product->name }} | SmartBox</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
        .label { display: flex; flex-direction: column; justify-content: center; overflow: hidden; padding: 1.5mm 3mm; break-inside: avoid; }
        .name { font-size: 8pt; font-weight: bold; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
        .price { font-size: 9pt; font-weight: bold; }
        .top { display: flex; justify-content: space-between; gap: 2mm; }
        /* Scanners need clear space each side of the bars. */
        .barcode { margin: 1mm 2mm 0; }
        .barcode svg { display: block; width: 100%; height: {{ $size === 'roll' ? '11mm' : '13mm' }}; }
        .code { font-size: 7pt; text-align: center; letter-spacing: 0.05em; }
        @if ($size === 'roll')
            @page { size: 50mm 30mm; margin: 0; }
            .label { width: 50mm; height: 30mm; break-after: page; }
        @else
            /* A4 sheet of 24 labels, 3 across and 8 down, 63.5 × 33.9 mm (like Avery L7159). */
            @page { size: A4; margin: 0; }
            .sheet { display: grid; grid-template-columns: repeat(3, 63.5mm); grid-auto-rows: 33.9mm; column-gap: 2.5mm; padding: 13.1mm 7.25mm 0; width: 210mm; }
            .sheet:not(:last-child) { break-after: page; }
        @endif
        .screen { padding: 16px; font-size: 14px; background: #F4F5F4; border-bottom: 1px solid #E3E6E4; }
        .screen button { font: inherit; font-weight: bold; padding: 8px 16px; border: 0; border-radius: 8px; background: #117A3B; color: #fff; cursor: pointer; }
        @media screen { .label { outline: 1px dashed #ccc; } }
        @media print { .screen { display: none; } }
    </style>
</head>
<body>
    <div class="screen">
        <button type="button" onclick="window.print()">Print {{ $copies }} {{ Str::plural('label', $copies) }}</button>
        <p>In the print window, set margins to None and scale to 100%, and turn off headers and footers.</p>
    </div>

    @php($label = function () use ($product, $code) { return view('products.label', compact('product', 'code')); })
    @if ($size === 'roll')
        @for ($i = 0; $i < $copies; $i++){!! $label() !!}@endfor
    @else
        @foreach (array_chunk(range(1, $copies), 24) as $page)
            <div class="sheet">@foreach ($page as $i){!! $label() !!}@endforeach</div>
        @endforeach
    @endif
</body>
</html>
