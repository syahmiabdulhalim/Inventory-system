@props(['title', 'actions' => null])

@php
    $user = auth()->user();
    $links = ['dashboard' => ['Dashboard', 'home'], 'products.index' => ['Products', 'box'], 'reports.index' => ['Reports', 'chart']]
        + ($user->hasRole('admin') ? ['branches.index' => ['Branches', 'store']] : [])
        + ($user->hasAnyRole(['admin', 'manager']) ? ['channels.index' => ['Shopee & Lazada', 'cart'], 'walmart.index' => ['Walmart', 'cart']] : [])
        + ['profile.edit' => ['Profile', 'user']];
    $branch = App\Models\Branches\Branch::current();
    $canSwitch = $user->hasAnyRole(['admin', 'manager']);
    // Breeze's profile pages flash codes, not sentences.
    $status = [
        'profile-updated' => 'Profile saved.',
        'password-updated' => 'Password saved.',
        'verification-link-sent' => 'A new verification link has been sent to your email address.',
    ][session('status')] ?? session('status');
    $item = 'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | SmartBox</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=geist:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-mist font-shop text-ink antialiased lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:z-10 focus:rounded-lg focus:bg-white focus:p-3">Skip to content</a>
    <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3 border-b border-rule px-4 py-3 lg:sticky lg:top-0 lg:h-screen lg:flex-col lg:flex-nowrap lg:items-stretch lg:justify-start lg:border-b-0 lg:p-4">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3 rounded-lg font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-board lg:mb-4 lg:px-1">
            <x-logo />
            <span class="leading-tight">SmartBox<span class="block text-xs font-medium uppercase tracking-wider text-steel">Inventory System</span></span>
        </a>
        <nav aria-label="Main" class="order-last flex w-full gap-1 lg:order-none lg:flex-col">
            @foreach ($links as $route => [$label, $icon])
                @php($current = request()->routeIs(Str::before($route, '.').'*'))
                <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif class="{{ $item }} {{ $current ? 'bg-white text-board shadow-sm ring-1 ring-rule' : 'text-steel hover:text-ink' }}">
                    <x-icon :name="$icon" class="hidden sm:block" />{{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="lg:mt-auto lg:border-t lg:border-rule lg:pt-3">
            @if ($canSwitch)
                <form action="{{ route('branch.switch') }}" method="POST" class="flex items-end gap-2 px-1 pb-3 lg:px-3">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="branch-switch" class="text-sm text-steel">Branch</label>
                        <select id="branch-switch" name="branch_id" class="mt-1 block w-full rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                            @foreach (App\Models\Branches\Branch::orderBy('name')->get() as $option)
                                <option value="{{ $option->id }}" @selected($option->is($branch))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Switch</button>
                </form>
            @else
                <p class="px-3 pb-2 text-sm"><span class="text-steel">Branch:</span> {{ $branch->name ?? 'None yet' }}</p>
            @endif
            <div class="hidden px-3 pb-2 lg:block">
                <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                <p class="text-sm text-steel">{{ ucfirst($user->getRoleNames()->first() ?? 'View only') }}</p>
            </div>
            <form action="{{ route('logout') }}" method="POST">
                @csrf
                <button type="submit" class="{{ $item }} w-full text-steel hover:text-ink"><x-icon name="logout" />Log out</button>
            </form>
        </div>
    </header>
    <main id="content" class="space-y-3 p-3 lg:pl-0">
        <div class="flex min-h-11 flex-wrap items-center justify-between gap-3 px-1 py-1">
            <h1 class="min-w-0 break-words text-xl font-semibold">{{ $title }}</h1>
            @if ($actions)
                <div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
            @endif
        </div>
        @if ($status)
            <p role="status" class="rounded-2xl border border-board bg-white px-5 py-3 font-medium text-board">{{ $status }}</p>
        @endif
        {{ $slot }}
    </main>
</body>
</html>
