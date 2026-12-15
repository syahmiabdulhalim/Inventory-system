@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-lg border-steel bg-white text-sm text-ink focus:border-board focus:ring-board']) }}>
