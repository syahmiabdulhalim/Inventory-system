@props(['href' => null])

@php
    $attributes = $attributes->merge(['class' => 'inline-flex items-center gap-2 rounded-lg bg-board px-4 py-2.5 text-sm font-semibold text-white shadow-card hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-board']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes }}>{{ $slot }}</a>
@else
    <button {{ $attributes->merge(['type' => 'submit']) }}>{{ $slot }}</button>
@endif
