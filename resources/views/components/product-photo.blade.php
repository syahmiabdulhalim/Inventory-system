@props(['product'])

@if ($product->photo)
    <img src="{{ asset('storage/'.$product->photo) }}" alt="" loading="lazy" {{ $attributes->merge(['class' => 'shrink-0 rounded-lg bg-white object-cover']) }}>
@else
    <div {{ $attributes->merge(['class' => 'flex shrink-0 items-center justify-center rounded-lg bg-white text-steel']) }}>
        <x-icon name="box" class="!h-10 !w-10 opacity-40" />
    </div>
@endif
