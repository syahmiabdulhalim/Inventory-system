@props(['rows', 'name', 'unit' => 'sold'])

@php
    // $rows: [['label' => name, 'value' => number], ...], largest first. One hue: the bars show size, not identity.
    $rows = collect($rows)->values();
    $max = max(1, $rows->max('value'));
    $total = max(1, $rows->sum('value'));
@endphp

<figure {{ $attributes }}>
    <ol class="space-y-2" aria-label="{{ $name }}">
        @foreach ($rows as $row)
            @php($share = round($row['value'] / $total * 100))
            <li tabindex="0" aria-label="{{ $row['label'] }}: {{ number_format($row['value']) }} {{ $unit }}, {{ $share }}%"
                class="group relative grid grid-cols-[minmax(0,9rem)_minmax(0,1fr)_auto] items-center gap-3 rounded text-sm outline-none hover:bg-mist focus-visible:bg-mist">
                <span class="truncate" title="{{ $row['label'] }}">{{ $row['label'] }}</span>
                <span class="h-3" aria-hidden="true">
                    <span class="block h-full rounded-r bg-bar" style="width: {{ max(1, round($row['value'] / $max * 100, 2)) }}%"></span>
                </span>
                <span class="tabular-nums font-medium" aria-hidden="true">{{ number_format($row['value']) }}</span>
                <span class="pointer-events-none absolute bottom-full right-0 z-10 mb-1 hidden whitespace-nowrap rounded-lg bg-ink px-2 py-1 text-xs text-white group-hover:block group-focus-visible:block" aria-hidden="true">
                    <strong>{{ number_format($row['value']) }} {{ $unit }}</strong> {{ $share }}% of the total
                </span>
            </li>
        @endforeach
    </ol>
</figure>
