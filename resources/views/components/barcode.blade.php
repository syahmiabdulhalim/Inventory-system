@props(['code'])

@php
    // Retail codes print in their own format so any shop scanner reads them; anything else is Code 128.
    $type = match (true) {
        (bool) preg_match('/^\d{13}$/', $code) => new Picqer\Barcode\Types\TypeEan13,
        (bool) preg_match('/^\d{12}$/', $code) => new Picqer\Barcode\Types\TypeUpcA,
        (bool) preg_match('/^\d{8}$/', $code) => new Picqer\Barcode\Types\TypeEan8,
        default => new Picqer\Barcode\Types\TypeCode128,
    };
    $bars = $type->getBarcode($code);
    $renderer = (new Picqer\Barcode\Renderers\SvgRenderer)->setSvgType(Picqer\Barcode\Renderers\SvgRenderer::TYPE_SVG_INLINE);
@endphp

<div {{ $attributes->merge(['class' => 'barcode']) }} role="img" aria-label="Barcode {{ $code }}">
    {{-- Width in bar units; CSS scales it to the label. --}}
    {!! str_replace('<svg ', '<svg preserveAspectRatio="none" aria-hidden="true" ', $renderer->render($bars, $bars->getWidth(), 40)) !!}
</div>
