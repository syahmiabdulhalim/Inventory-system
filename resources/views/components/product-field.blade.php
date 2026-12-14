@props(['name', 'label', 'value' => null, 'type' => 'text', 'hint' => null])

@php
    $describedBy = trim(($hint ? "$name-hint " : '').($errors->has($name) ? "$name-error" : ''));
    $control = $attributes->merge([
        'id' => $name,
        'name' => $name,
        'class' => ($type === 'file' ? 'border p-2 ' : '').'mt-1 block w-full rounded-lg bg-white text-sm text-ink focus:border-board focus:ring-board '.($errors->has($name) ? 'border-reorder' : 'border-steel'),
        'aria-describedby' => $describedBy ?: null,
        'aria-invalid' => $errors->has($name) ? 'true' : null,
    ]);
@endphp

<div>
    <label for="{{ $name }}" class="text-sm font-medium">{{ $label }}</label>
    @if ($type === 'textarea')
        <textarea rows="3" {{ $control }}>{{ old($name, $value) }}</textarea>
    @else
        <input type="{{ $type }}" @if ($type !== 'file') value="{{ old($name, $value) }}" @endif {{ $control }}>
    @endif
    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-1 text-sm text-steel">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm font-medium text-reorder">{{ $message }}</p>
    @enderror
</div>
