@props(['name', 'label', 'value' => null, 'type' => 'text', 'hint' => null, 'bag' => 'default', 'id' => null, 'liveLabel' => null])

@php
    // $bag: forms that keep their errors apart, like the password form. $id: when two forms on a page share a field name.
    // $liveLabel: an Alpine expression that replaces the label text as the form changes; $label stays for no-JS.
    $id ??= $name;
    $error = $errors->getBag($bag)->first($name);
    $describedBy = trim(($hint ? "$id-hint " : '').($error ? "$id-error" : ''));
    $control = $attributes->merge([
        'id' => $id,
        'name' => $name,
        'class' => ($type === 'file' ? 'border p-2 ' : '').'mt-1 block w-full rounded-lg bg-white text-sm text-ink focus:border-board focus:ring-board '.($error ? 'border-reorder' : 'border-steel'),
        'aria-describedby' => $describedBy ?: null,
        'aria-invalid' => $error ? 'true' : null,
    ]);
@endphp

<div>
    <label for="{{ $id }}" class="text-sm font-medium" @if ($liveLabel) x-text="{{ $liveLabel }}" @endif>{{ $label }}</label>
    @if ($type === 'textarea')
        <textarea rows="3" {{ $control }}>{{ old($name, $value) }}</textarea>
    @else
        <input type="{{ $type }}" @if ($type !== 'file') value="{{ old($name, $value) }}" @endif {{ $control }}>
    @endif
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-sm text-steel">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm font-medium text-reorder">{{ $error }}</p>
    @endif
</div>
