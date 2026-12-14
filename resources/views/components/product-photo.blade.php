@props(['product'])

<div {{ $attributes->merge(['class' => 'flex shrink-0 items-center justify-center rounded-lg bg-white text-steel']) }}>
    <x-icon name="box" class="!h-10 !w-10 opacity-40" />
</div>
