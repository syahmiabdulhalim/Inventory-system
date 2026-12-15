@props(['action', 'value' => '', 'placeholder' => 'Search', 'name' => 'search', 'keep' => [], 'maxlength' => 100, 'autofocus' => false])

{{-- The list search box. $keep: query values to carry over, like the current tab. The slot sits inside, on the right (a camera button). --}}
<form action="{{ $action }}" method="GET" role="search" {{ $attributes->merge(['class' => 'relative w-full sm:w-72']) }}>
    @foreach (array_filter($keep, fn ($v) => $v !== null && $v !== '') as $key => $kept)
        <input type="hidden" name="{{ $key }}" value="{{ $kept }}">
    @endforeach
    <button type="submit" aria-label="{{ $placeholder }}" class="absolute inset-y-0 left-0 px-3 text-steel hover:text-ink"><x-icon name="search" class="!h-4 !w-4" /></button>
    <input type="search" name="{{ $name }}" value="{{ $value }}" maxlength="{{ $maxlength }}" autocomplete="off" aria-label="{{ $placeholder }}" placeholder="{{ $placeholder }}" @if ($autofocus) autofocus @endif
        @class(['w-full rounded-lg border-steel py-2 pl-9 text-sm placeholder:text-steel focus:border-board focus:ring-board', 'pr-11' => $slot->isNotEmpty()])>
    {{ $slot }}
</form>
