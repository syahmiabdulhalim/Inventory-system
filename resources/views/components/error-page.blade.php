{{--
    Error pages. Plain styles in the page, no built CSS, database or sign-in check:
    they must still show when the thing that broke is one of those.
    $icon: one of the drawings below. $message: only a message the app wrote itself (abort('...')), never a system error.
--}}
@props(['code', 'title', 'text', 'icon' => 'box', 'message' => null, 'actions' => ['back', 'home']])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#117A3B">
    <title>{{ $title }} | SmartBox</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #F4F5F4; color: #1A1D1B; font: 16px/1.5 Geist, system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { width: 100%; max-width: 28rem; margin: 1.5rem; padding: 2rem 1.5rem; background: #fff; border: 1px solid #E5E7EB; border-radius: 1rem; box-shadow: 0 1px 3px rgb(0 0 0 / .06); text-align: center; }
        .brand { display: inline-flex; align-items: center; gap: .5rem; color: inherit; font-weight: 600; text-decoration: none; }
        .art { display: block; width: 7rem; height: 7rem; margin: 1.5rem auto .5rem; }
        .code { margin: 0; color: #117A3B; font-size: .8rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
        h1 { margin: .25rem 0 .5rem; font-size: 1.4rem; line-height: 1.25; }
        p { margin: .5rem 0; color: #4B5563; }
        .message { margin-top: 1rem; padding: .6rem .8rem; border-radius: .5rem; background: #F4F5F4; color: #1A1D1B; font-weight: 500; }
        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .5rem; margin-top: 1.5rem; }
        .actions a, .actions button { padding: .6rem 1rem; border-radius: .5rem; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .go { border: 1px solid #117A3B; background: #117A3B; color: #fff; }
        .plain { border: 1px solid #9CA3AF; background: #fff; color: #1A1D1B; }
        a:focus-visible, button:focus-visible { outline: 2px solid #117A3B; outline-offset: 2px; }
        @media (prefers-reduced-motion: no-preference) {
            .art { animation: rise .5s cubic-bezier(.2, .8, .2, 1.2) both; }
            .spin { transform-origin: 50% 50%; animation: turn 6s linear infinite; }
            .blink { animation: blink 1.4s ease-in-out infinite; }
        }
        @keyframes rise { from { opacity: 0; transform: translateY(12px) scale(.95); } to { opacity: 1; transform: none; } }
        @keyframes turn { to { transform: rotate(360deg); } }
        @keyframes blink { 50% { opacity: .2; } }
    </style>
</head>
<body>
    <main>
        <a href="/" class="brand"><x-logo class="h-9 w-9" style="width:2.25rem;height:2.25rem" />SmartBox</a>

        <svg class="art" viewBox="0 0 120 120" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            @switch($icon)
                @case('search')
                    {{-- An open, empty box and a magnifier: nothing here. --}}
                    <path d="M20 52 52 68v34L20 86z" fill="#fff" stroke="#12946A" stroke-width="4"/>
                    <path d="M52 68 84 52v34l-32 16z" fill="#12946A" stroke="#111827" stroke-width="4"/>
                    <path d="M20 52 8 38l32-16 12 14M84 52l12-14-32-16-12 14" stroke="#12946A" stroke-width="4"/>
                    <circle cx="86" cy="30" r="14" fill="#fff" stroke="#111827" stroke-width="5"/>
                    <path d="m96 40 12 12" stroke="#111827" stroke-width="6"/>
                    <path d="M86 24v7M86 37v.5" stroke="#12946A" stroke-width="4" class="blink"/>
                    @break
                @case('lock')
                    {{-- A padlock: not for you. --}}
                    <rect x="28" y="52" width="64" height="52" rx="8" fill="#12946A" stroke="#111827" stroke-width="4"/>
                    <path d="M42 52V38a18 18 0 0 1 36 0v14" stroke="#111827" stroke-width="6"/>
                    <circle cx="60" cy="74" r="6" fill="#fff"/>
                    <path d="M60 80v10" stroke="#fff" stroke-width="5"/>
                    @break
                @case('clock')
                    {{-- A clock: the page waited too long. --}}
                    <circle cx="60" cy="62" r="40" fill="#fff" stroke="#12946A" stroke-width="5"/>
                    <path d="M60 36v26l16 10" stroke="#111827" stroke-width="5"/>
                    <path d="M44 14h32M60 14v8" stroke="#111827" stroke-width="5"/>
                    <circle cx="60" cy="62" r="40" stroke="#111827" stroke-width="5" stroke-dasharray="6 14" class="spin" opacity=".25"/>
                    @break
                @case('wait')
                    {{-- An hourglass: too many tries, slow down. --}}
                    <path d="M34 14h52M34 106h52" stroke="#111827" stroke-width="6"/>
                    <path d="M40 14c0 26 40 26 40 46S40 80 40 106h40c0-26-40-26-40-46s40-20 40-46z" fill="#fff" stroke="#12946A" stroke-width="5"/>
                    <path d="M48 98c4-8 20-8 24 0z" fill="#12946A"/>
                    <path d="M60 64v24" stroke="#12946A" stroke-width="3" stroke-dasharray="3 5" class="blink"/>
                    @break
                @case('tools')
                    {{-- A spanner and a gear: being worked on. --}}
                    <g class="spin"><circle cx="60" cy="60" r="22" fill="#fff" stroke="#12946A" stroke-width="5"/>
                    <path d="M60 22v12M60 86v12M22 60h12M86 60h12M33 33l8 8M79 79l8 8M33 87l8-8M79 41l8-8" stroke="#12946A" stroke-width="7"/></g>
                    <circle cx="60" cy="60" r="8" fill="#111827"/>
                    @break
                @case('broken')
                    {{-- A box split open with a spark: our side broke. --}}
                    <path d="M20 40 52 56v44L20 84z" fill="#fff" stroke="#12946A" stroke-width="4"/>
                    <path d="M62 52 94 36v44l-32 16z" fill="#12946A" stroke="#111827" stroke-width="4" transform="rotate(8 78 66)"/>
                    <path d="M20 40 52 24l18 9" stroke="#12946A" stroke-width="4"/>
                    <path d="m58 14-6 14h10l-8 16" stroke="#111827" stroke-width="4" class="blink"/>
                    @break
                @default
                    {{-- The SmartBox box with a question mark. --}}
                    <path d="M60 58 96 40v42l-36 18z" fill="#12946A" stroke="#111827" stroke-width="4"/>
                    <path d="M24 40 60 58v42L24 82z" fill="#fff" stroke="#12946A" stroke-width="4"/>
                    <path d="M24 40 60 22l36 18-36 18z" fill="#fff" stroke="#12946A" stroke-width="4"/>
                    <path d="M36 64a6 6 0 1 1 8 6v4M44 82v.5" stroke="#111827" stroke-width="4"/>
            @endswitch
        </svg>

        <p class="code">Error {{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $text }}</p>
        @if (filled($message))
            <p class="message">{{ $message }}</p>
        @endif

        <div class="actions">
            @foreach ($actions as $action)
                @switch($action)
                    @case('reload')<button type="button" class="go" onclick="location.reload()">Try again</button>@break
                    @case('back')<button type="button" class="plain" onclick="history.length > 1 ? history.back() : location.assign('/')">Go back</button>@break
                    @case('home')<a href="/" class="{{ in_array('reload', $actions) ? 'plain' : 'go' }}">Go to the dashboard</a>@break
                    @case('login')<a href="/login" class="go">Sign in again</a>@break
                @endswitch
            @endforeach
        </div>
    </main>
</body>
</html>
