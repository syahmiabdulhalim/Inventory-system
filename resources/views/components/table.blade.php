@props(['columns', 'caption' => null, 'stack' => false])

{{-- $columns: ['Product', 'Stock' => 'right', 'Note' => 'left wide', ...].
     A plain string is left-aligned; "right" is a number column; an explicit "left" gets room from the column before it;
     "wide" hides the column on phones (hide its cells with max-sm:hidden too).
     $stack: on phones, no header and each row is a card (style the cells with max-sm: classes). --}}
{{-- relative: keeps screen-reader-only labels inside the scroll box, or they widen the page on phones. --}}
<div class="relative overflow-x-auto">
    <table {{ $attributes->merge(['class' => 'w-full text-sm tabular-nums'.($stack ? ' max-sm:block' : '')]) }}>
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif
        <thead @class(['max-sm:sr-only' => $stack])>
            <tr class="text-left text-steel">
                @foreach ($columns as $key => $value)
                    @php([$label, $spec] = is_int($key) ? [$value, ''] : [$key, $value])
                    <th scope="col" @class([
                        'whitespace-nowrap py-2 font-medium',
                        'pl-4 text-right' => str_contains($spec, 'right'),
                        'pl-6 pr-4' => str_contains($spec, 'left'),
                        'pr-4' => $spec === '',
                        'max-sm:hidden' => str_contains($spec, 'wide'),
                    ])>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody @class(['max-sm:block' => $stack])>
            {{ $slot }}
        </tbody>
    </table>
</div>
