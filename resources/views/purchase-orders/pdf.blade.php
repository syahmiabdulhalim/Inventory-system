@php($money = fn ($n) => App\Support\Settings::money($n))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="keywords" content="SmartBox SBX-F961A11C1626">
    <title>{{ $order->number() }}</title>
    {{-- dompdf reads CSS 2.1 only: tables and widths, no flex or grid. --}}
    <style>
        @page { margin: 36px 40px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1A1D1B; }
        h1 { font-size: 20px; margin: 0; }
        .muted { color: #5D6560; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: normal; color: #5D6560; padding: 5px 6px 5px 0; border-bottom: 1px solid #1A1D1B; }
        td { padding: 5px 6px 5px 0; border-bottom: 1px solid #E3E6E4; vertical-align: top; }
        .num { text-align: right; }
        .head td { border: 0; padding: 0; vertical-align: top; width: 50%; }
        .total td { border: 0; font-weight: bold; font-size: 12px; padding-top: 8px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <h1>Purchase order</h1>
                <p style="font-size: 14px; margin: 4px 0 0;">{{ $order->number() }}</p>
                <p class="muted">{{ $order->ordered_at?->tz(config('app.shop_timezone'))->format('j F Y') ?? 'Draft, not sent yet' }}</p>
            </td>
            <td style="text-align: right;">
                <strong>{{ config('app.name') }}</strong><br>
                Deliver to: {{ $order->branch->name }}<br>
                @if ($order->expected_on)Needed by: {{ $order->expected_on->format('j F Y') }}<br>@endif
                Contact: {{ $order->user->name ?? '' }}
            </td>
        </tr>
    </table>

    <p style="margin-top: 18px;"><span class="muted">To</span><br>
        <strong>{{ $order->supplier->name }}</strong><br>
        @foreach ([$order->supplier->contact_name, $order->supplier->phone, $order->supplier->email] as $detail)
            @if ($detail){{ $detail }}<br>@endif
        @endforeach
    </p>

    <table style="margin-top: 14px;">
        <tr><th style="width: 4%;">#</th><th>Item</th><th style="width: 16%;">SKU</th><th class="num" style="width: 10%;">Amount</th><th class="num" style="width: 15%;">Cost each</th><th class="num" style="width: 16%;">Total</th></tr>
        @foreach ($order->lines as $i => $line)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $line->product->name }}</td>
                <td>{{ $line->product->sku }}</td>
                <td class="num">{{ number_format($line->quantity) }}</td>
                <td class="num">{{ $money($line->unit_cost) }}</td>
                <td class="num">{{ $money($line->quantity * $line->unit_cost) }}</td>
            </tr>
        @endforeach
        <tr class="total"><td colspan="5" class="num">Total</td><td class="num">{{ $money($order->total()) }}</td></tr>
    </table>

    @if ($order->note)
        <p style="margin-top: 18px;"><span class="muted">Note</span><br>{!! nl2br(e($order->note)) !!}</p>
    @endif
    <p class="muted" style="margin-top: 24px;">Please quote {{ $order->number() }} on your delivery order and invoice.</p>
</body>
</html>
