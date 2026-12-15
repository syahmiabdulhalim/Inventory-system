@php
    // dompdf reads CSS 2.1 only: tables and widths here, no flex or grid.
    $range = match ($period) {
        'day' => $start->format('l, j M Y'),
        'week' => $start->format('j M').' to '.$end->format('j M Y'),
        'month' => $start->format('F Y'),
        'year' => $start->format('Y'),
    };
    $peak = max(1, $trend->max('sold'));
    $num = fn ($n) => number_format($n);
    $signed = fn ($n) => ($n > 0 ? '+' : '').number_format($n);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="keywords" content="SmartBox SBX-F961A11C1626">
    <title>Stock report, {{ $branchLabel }}, {{ $range }}</title>
    <style>
        @page { margin: 32px 36px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1A1D1B; }
        h1 { font-size: 18px; margin: 0; }
        h2 { font-size: 12px; margin: 22px 0 6px; }
        .muted { color: #5D6560; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: normal; color: #5D6560; padding: 4px 6px 4px 0; }
        td { padding: 4px 6px 4px 0; border-top: 1px solid #E3E6E4; }
        .num { text-align: right; }
        .tiles td { border: 0; border-left: 2px solid #E3E6E4; padding: 2px 10px; width: 25%; }
        .tiles .value { font-size: 16px; font-weight: bold; }
        .bar { height: 8px; background: #16A34A; }
        .footer { position: fixed; bottom: -16px; left: 0; right: 0; font-size: 8px; color: #5D6560; }
    </style>
</head>
<body>
    <div class="footer">SmartBox Inventory System. Made {{ now(config('app.shop_timezone'))->format('j M Y, g:i a') }}. Sales value uses the price when sold.</div>

    <h1>Stock report</h1>
    <p class="muted">{{ $branchLabel }}, {{ $range }}</p>

    <table class="tiles">
        @foreach (collect([['Units sold', $num($totals['sold'])], ['Sales value', App\Support\Settings::money($totals['sales'])], ['Received', $num($totals['received'])], ['Damaged or lost', $num($totals['damaged'])], ...($showCost ? [['Profit', App\Support\Settings::money($totals['profit'])], ['Stock value now', App\Support\Settings::money($stockValue)]] : [])])->chunk(4) as $row)
            <tr>
                @foreach ($row as [$label, $value])
                    <td><div class="muted">{{ $label }}</div><div class="value">{{ $value }}</div></td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <h2>Units sold by {{ ['day' => 'hour', 'week' => 'day', 'month' => 'day', 'year' => 'month'][$period] }}</h2>
    @if ($totals['sold'] === 0)
        <p class="muted">Nothing was recorded as sold in this period.</p>
    @else
        <table>
            @foreach ($trend as $bucket)
                <tr>
                    <td style="width: 26%">{{ $bucket['long'] }}</td>
                    <td class="num" style="width: 8%">{{ $num($bucket['sold']) }}</td>
                    <td>@if ($bucket['sold'] > 0)<div class="bar" style="width: {{ round($bucket['sold'] / $peak * 100, 1) }}%"></div>@endif</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($byBranch)
        <h2>By branch</h2>
        <table>
            <tr><th>Branch</th><th class="num">Sold</th><th class="num">Sales value</th><th class="num">Received</th><th class="num">Damaged or lost</th><th class="num">Net change</th></tr>
            @foreach ($byBranch as $row)
                <tr>
                    <td>{{ $row['branch']->name }}</td>
                    <td class="num">{{ $num($row['sold']) }}</td>
                    <td class="num">{{ App\Support\Settings::money($row['sales']) }}</td>
                    <td class="num">{{ $num($row['received']) }}</td>
                    <td class="num">{{ $num($row['damaged']) }}</td>
                    <td class="num">{{ $signed($row['net']) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>By product</h2>
    @if ($products->isEmpty())
        <p class="muted">No stock changes in this period.</p>
    @else
        <table>
            <tr>
                <th>Product</th><th>SKU</th><th class="num">Sold</th><th class="num">Sales value</th><th class="num">Received</th><th class="num">Damaged</th>
                <th class="num">Transfers</th><th class="num">Counts</th><th class="num">Shopify</th><th class="num">Own reasons</th><th class="num">Net</th><th class="num">Stock now</th>
            </tr>
            @foreach ($products as $row)
                <tr>
                    <td>{{ $row['product']->name }}{{ $row['product']->trashed() ? ' (deleted)' : '' }}</td>
                    <td>{{ $row['product']->sku }}</td>
                    <td class="num">{{ $num($row['sold']) }}</td>
                    <td class="num">{{ App\Support\Settings::money($row['sales']) }}</td>
                    <td class="num">{{ $num($row['received']) }}</td>
                    <td class="num">{{ $num($row['damaged']) }}</td>
                    <td class="num">{{ $signed($row['transferred_in'] - $row['sent']) }}</td>
                    <td class="num">{{ $signed($row['counts']) }}</td>
                    <td class="num">{{ $signed($row['shopify']) }}</td>
                    <td class="num">{{ $signed($row['custom']) }}</td>
                    <td class="num">{{ $signed($row['net']) }}</td>
                    <td class="num">{{ $num($row['stock_now']) }}</td>
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
