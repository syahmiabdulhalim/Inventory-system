@props(['parts'])

@php
    // $parts: [['label', 'value', 'color' => tailwind bg class, 'icon'], ...] in a fixed order.
    // Colour is never alone: every part has an icon, a label and a count in the legend.
    $parts = collect($parts)->filter(fn ($p) => $p['value'] > 0)->values();
    $total = max(1, $parts->sum('value'));
@endphp

<figure {{ $attributes }}>
    <div class="flex h-4 gap-[2px] overflow-hidden rounded" role="img"
        aria-label="{{ $parts->map(fn ($p) => $p['label'].' '.$p['value'])->implode(', ') }}">
        @foreach ($parts as $part)
            <span class="{{ $part['color'] }} h-full" style="width: {{ round($part['value'] / $total * 100, 2) }}%" title="{{ $part['label'] }}: {{ number_format($part['value']) }}"></span>
        @endforeach
    </div>
    <ul class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm">
        @foreach ($parts as $part)
            <li class="flex items-center gap-2">
                <span class="{{ $part['color'] }} inline-flex h-5 w-5 items-center justify-center rounded text-white"><x-icon :name="$part['icon']" class="!h-3 !w-3" /></span>
                {{ $part['label'] }} <strong class="tabular-nums">{{ number_format($part['value']) }}</strong>
                <span class="text-steel tabular-nums">{{ round($part['value'] / $total * 100) }}%</span>
            </li>
        @endforeach
    </ul>
</figure>
