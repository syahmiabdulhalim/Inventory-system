@props(['icon', 'label', 'href' => null, 'action' => null, 'method' => 'POST', 'confirm' => null, 'confirmDetail' => null, 'confirmButton' => null, 'danger' => false])

{{-- One icon button in a table's Actions column: a link (href) or a one-button form (action, method, and confirm for the confirm dialog).
     The label is its tooltip and what a screen reader says, so make it name the row: "Edit Bricks". --}}
@php
    $class = 'inline-flex rounded-lg p-2 text-steel hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-board '.($danger ? 'hover:text-reorder' : 'hover:text-ink');
@endphp
@if ($href)
    <a href="{{ $href }}" title="{{ $label }}" aria-label="{{ $label }}" {{ $attributes->merge(['class' => $class]) }}><x-icon :name="$icon" class="!h-4 !w-4" /></a>
@else
    <form action="{{ $action }}" method="POST" {{ $attributes->merge(['class' => 'inline-flex']) }} @if ($confirm) data-confirm="{{ $confirm }}" data-confirm-detail="{{ $confirmDetail }}" data-confirm-button="{{ $confirmButton ?? 'Delete' }}" @endif>
        @csrf
        @unless ($method === 'POST') @method($method) @endunless
        <button type="submit" title="{{ $label }}" aria-label="{{ $label }}" class="{{ $class }}"><x-icon :name="$icon" class="!h-4 !w-4" /></button>
    </form>
@endif
