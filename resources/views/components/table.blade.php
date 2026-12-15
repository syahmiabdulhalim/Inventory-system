@props(['columns', 'caption' => null])

{{-- $columns: ['Product', 'Stock' => 'right', ...]. A plain string is left-aligned; a key => 'right' is a number column. --}}
<div class="overflow-x-auto">
    <table {{ $attributes->merge(['class' => 'w-full text-sm tabular-nums']) }}>
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif
        <thead>
            <tr class="text-left text-steel">
                @foreach ($columns as $key => $value)
                    @php([$label, $align] = is_int($key) ? [$value, 'left'] : [$key, $value])
                    <th scope="col" class="whitespace-nowrap py-2 font-medium {{ $align === 'right' ? 'pl-4 text-right' : 'pr-4' }}">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            {{ $slot }}
        </tbody>
    </table>
</div>
