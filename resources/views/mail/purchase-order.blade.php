<x-mail::message>
# Purchase order {{ $order->number() }}

Hello {{ $order->supplier->contact_name ?: $order->supplier->name }},

@if ($late)
This order was due at **{{ $order->branch->name }}** on {{ $order->expected_on->format('j F Y') }}, and these items have not arrived yet. When can you deliver them? The order is attached again as a PDF.
@else
Please supply the items below{{ $order->expected_on ? ' by '.$order->expected_on->format('j F Y') : '' }}, delivered to **{{ $order->branch->name }}**. The order is attached as a PDF.
@endif

<x-mail::table>
| Item | {{ $late ? 'Still to come' : 'Quantity' }} |
|:-----|---------:|
@foreach ($order->lines->filter(fn ($line) => ! $late || $line->remaining() > 0) as $line)
| {{ str_replace("|", "\\|", $line->product->name) }} ({{ $line->product->sku }}) | {{ number_format($late ? $line->remaining() : $line->quantity) }} |
@endforeach
</x-mail::table>

@if ($order->note && ! $late)
{{ $order->note }}
@endif

{{ $late ? 'Please reply with the new delivery date.' : 'Reply to this email if anything is out of stock or the price has changed.' }}

{{ $sender->name }}<br>
{{ config('app.name') }}
</x-mail::message>
