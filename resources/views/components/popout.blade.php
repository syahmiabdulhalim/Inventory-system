@props(['id', 'title', 'open' => false])

{{-- A form that pops out over the page. A button with data-dialog="{id}" opens it (see app.js).
     Native <dialog>: Esc closes it, focus stays inside and the page behind can't be clicked.
     $open shows it again when its form came back with an error. Give the first field autofocus, or the close button gets the focus. --}}
<dialog id="{{ $id }}" data-popout @if ($open) data-open @endif aria-labelledby="{{ $id }}-title"
    {{ $attributes->merge(['class' => 'max-h-[calc(100dvh-2rem)] w-[min(34rem,calc(100vw-2rem))] rounded-2xl bg-white p-0 text-ink shadow-lift backdrop:bg-ink/50']) }}>
    <div class="flex items-center justify-between gap-3 border-b border-rule px-5 py-3">
        <h2 id="{{ $id }}-title" class="font-semibold">{{ $title }}</h2>
        <button type="button" data-dialog-close class="-mr-2 rounded-lg p-2 text-steel hover:bg-mist hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
            <x-icon name="close" /><span class="sr-only">Close</span>
        </button>
    </div>
    <div class="px-5 py-4">{{ $slot }}</div>
</dialog>
