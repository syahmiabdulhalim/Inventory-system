@props(['bars', 'name', 'every' => 1, 'unit' => 'sold'])

@php
    // $bars: [['label' => short axis text, 'long' => full name, 'value' => number], ...] in time order.
    $bars = collect($bars)->values();
    $num = fn ($n) => number_format($n);
    // A clean top for the y-axis: 1, 2 or 5 times a power of ten.
    $peak = max(1, $bars->max('value'));
    $step = 10 ** floor(log10($peak));
    $top = collect([1, 2, 5, 10])->map(fn ($m) => $m * $step)->first(fn ($v) => $v >= $peak);
    $peakIndex = $bars->search(fn ($b) => $b['value'] === $bars->max('value'));
@endphp

<figure {{ $attributes }}>
    <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-2">
        <div class="flex h-48 flex-col justify-between text-right text-xs tabular-nums text-steel" aria-hidden="true">
            <span class="-mt-2">{{ $num($top) }}</span><span>{{ $num($top / 2) }}</span><span class="-mb-2">0</span>
        </div>
        <div class="relative h-48">
            @foreach ([0, 50, 100] as $line)
                <div class="absolute inset-x-0 h-px bg-rule" style="top: {{ $line }}%"></div>
            @endforeach
            <ol class="relative flex h-full items-end gap-[2px]" aria-label="{{ $name }}">
                @foreach ($bars as $i => $bar)
                    <li tabindex="0" aria-label="{{ $bar['long'] }}: {{ $num($bar['value']) }} {{ $unit }}"
                        class="group relative flex h-full min-w-0 flex-1 items-end justify-center outline-none hover:bg-mist focus-visible:bg-mist">
                        @if ($bar['value'] > 0)
                            <div class="w-full max-w-[24px] rounded-t bg-bar" style="height: {{ round($bar['value'] / $top * 100, 2) }}%"></div>
                        @endif
                        @if ($i === $peakIndex && $bar['value'] > 0)
                            <span class="pointer-events-none absolute text-xs font-semibold tabular-nums group-hover:hidden group-focus-visible:hidden" style="bottom: calc({{ round($bar['value'] / $top * 100, 2) }}% + 4px)" aria-hidden="true">{{ $num($bar['value']) }}</span>
                        @endif
                        <span class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg bg-ink px-2 py-1 text-xs text-white group-hover:block group-focus-visible:block" aria-hidden="true"><strong>{{ $num($bar['value']) }} {{ $unit }}</strong> {{ $bar['long'] }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
        <div></div>
        <div class="mt-1 flex gap-[2px] text-xs text-steel" aria-hidden="true">
            @foreach ($bars as $i => $bar)
                <span class="min-w-0 flex-1 overflow-visible whitespace-nowrap text-center">{{ $i % $every === 0 ? $bar['label'] : '' }}</span>
            @endforeach
        </div>
    </div>
    <details class="mt-4 text-sm">
        <summary class="cursor-pointer font-medium text-board">Show as a table</summary>
        <table class="mt-2 w-full max-w-sm tabular-nums">
            <thead><tr class="text-left text-steel"><th class="py-1 font-medium">When</th><th class="py-1 text-right font-medium">{{ ucfirst($unit) }}</th></tr></thead>
            <tbody>
                @foreach ($bars as $bar)
                    <tr class="border-t border-rule"><td class="py-1">{{ $bar['long'] }}</td><td class="py-1 text-right">{{ $num($bar['value']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </details>
</figure>
