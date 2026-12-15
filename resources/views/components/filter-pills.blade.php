@props(['options', 'label' => 'Show'])

{{-- One choice of a few, as on Products (All / To reorder). $options: [url => [label, is current]]. --}}
<nav aria-label="{{ $label }}" {{ $attributes->merge(['class' => 'flex max-w-full overflow-x-auto rounded-lg bg-mist p-1 text-sm font-medium']) }}>
    @foreach ($options as $url => [$text, $current])
        <a href="{{ $url }}" @if ($current) aria-current="true" @endif
            class="whitespace-nowrap rounded-md px-3 py-1.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $current ? 'bg-white shadow-sm ring-1 ring-rule' : 'text-steel hover:text-ink' }}">{{ $text }}</a>
    @endforeach
</nav>
