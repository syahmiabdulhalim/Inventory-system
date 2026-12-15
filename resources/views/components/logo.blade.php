@props(['animate' => false])
{{-- SmartBox mark: a scanned box with a tick. Also saved as public/favicon.svg; change both together. --}}
{{-- animate: the box builds, gets scanned and ticked once (sign-in page); see .logo-animate in app.css. --}}
<svg {{ $attributes->merge(['class' => 'h-9 w-9 shrink-0'.($animate ? ' logo-animate overflow-visible' : '')]) }} viewBox="0 0 64 64" fill="none" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
    <path class="logo-right" d="M32 31 56 19v28L32 59z" fill="#12946A" stroke="#111827" stroke-width="3.5"/>
    <path class="logo-left" d="M8 19 32 31v28L8 47z" fill="#fff" stroke="#12946A" stroke-width="3.5"/>
    <path class="logo-top" d="M8 19 32 7l24 12-24 12z" fill="#fff" stroke="#12946A" stroke-width="3.5"/>
    <path class="logo-bars" d="M13 26v13M16.5 27.8v12M19.5 29.3v11M23 31v12M26.5 32.8v11" stroke="#111827" stroke-width="2"/>
    <path class="logo-scan" d="M2 40 62 26" stroke="#12946A" stroke-width="2"/>
    <path class="logo-tick" d="m24 17 6 6 15-15" stroke="#12946A" stroke-width="4.5" pathLength="1"/>
</svg>
