@props(['name'])

@php
    $paths = [
        'home' => '<path d="m4 10.5 8-6.5 8 6.5V19a1 1 0 0 1-1 1h-4.5v-5.5h-5V20H5a1 1 0 0 1-1-1z"/>',
        'camera' => '<path d="M4 8h3l1.500-2h7L17 8h3v11H4zM12 16.500a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/>',
        'box' => '<path d="m12 3 8 4.2v9.6L12 21l-8-4.2V7.2zM4.3 7.3 12 11.4l7.7-4.1M12 11.4V21M8 5.2l7.9 4.2"/>',
        'user' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20c.6-3.7 3.4-5.5 7-5.5s6.400 1.800 7 5.500"/>',
        'logout' => '<path d="M14 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 8l-4 4 4 4M6 12h9"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.700-4.700"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'cart' => '<path d="M3.500 4.500h2.300l2.200 10.500h9.500l2-7.500H6.500"/><circle cx="9" cy="19" r="1.300"/><circle cx="16.500" cy="19" r="1.300"/>',
        'empty' => '<circle cx="12" cy="12" r="8"/><path d="m6.500 6.500 11 11"/>',
        'store' => '<path d="M4 9.500 5.500 4h13L20 9.500M4 9.500h16M4 9.500a2.700 2.700 0 0 0 5.300 0 2.700 2.700 0 0 0 5.400 0 2.700 2.700 0 0 0 5.300 0M5.500 12v8h13v-8M10 20v-4.500h4V20"/>',
        'chart' => '<path d="M4 20h16M7 16v-5M12 16V6M17 16v-8"/>',
        'download' => '<path d="M12 4v11m-4.500-4.500L12 15l4.500-4.500M5 19h14"/>',
        'check' => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
        'alert' => '<path d="M12 8v5M12 16.500v.500M10.300 4.300 2.900 17.500A2 2 0 0 0 4.600 20.500h14.800a2 2 0 0 0 1.700-3L13.700 4.300a2 2 0 0 0-3.400 0"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 7.500V12l3 2"/>',
    ];
@endphp

<svg {{ $attributes->merge(['class' => 'h-5 w-5 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $paths[$name] !!}</svg>
