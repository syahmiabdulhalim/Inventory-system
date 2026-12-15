@props(['id', 'title'])

{{-- The top of every list, as on Products: "12 products" on the left; search and filters on the right.
     $after goes straight after the title, like the "Order these" button. --}}
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3']) }}>
    <h2 id="{{ $id }}" class="flex flex-wrap items-center gap-3 font-semibold">{{ $title }}{{ $after ?? '' }}</h2>
    @if ($slot->isNotEmpty())
        <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">{{ $slot }}</div>
    @endif
</div>
