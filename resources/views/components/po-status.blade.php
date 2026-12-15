@props(['order'])

{{-- Colour plus words, never colour alone. --}}
@php
    $style = match (true) {
        $order->isLate() => 'bg-reorder/10 text-reorder',
        $order->status === 'draft' => 'bg-mist text-steel',
        $order->isOpen() => 'bg-warn/10 text-warn',
        $order->status === 'received' => 'bg-board/10 text-board',
        default => 'bg-mist text-steel',
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium $style"]) }}>{{ $order->statusLabel() }}{{ $order->isLate() ? ', late' : '' }}</span>
