@props(['title', 'actions' => null, 'crumbs' => []])

@php
    $user = auth()->user();
    // The nav bar, in groups: [route => [label, icon, permission]]. Each person only sees what their user type can open.
    $sections = collect([
        'Inventory' => ['dashboard' => ['Dashboard', 'home', null], 'products.index' => ['Products', 'box', 'products.view'], 'stock-takes.index' => ['Stock take', 'clipboard', 'stock_takes.view'], 'stock.offline' => ['Offline changes', 'download', 'stock.manage'], 'reports.index' => ['Reports', 'chart', 'reports.view']],
        'Purchasing' => ['purchase-orders.index' => ['Purchase orders', 'truck', 'purchase_orders.view'], 'suppliers.index' => ['Suppliers', 'user', 'suppliers.view']],
        'Sales channels' => ['channels.index' => ['Marketplaces', 'cart', 'channels.view'], 'walmart.index' => ['Walmart', 'globe', 'channels.view']],
        'Admin' => ['branches.index' => ['Branches', 'store', 'branches.view'], 'settings.show' => ['Settings', 'gear', 'settings.manage']],
    ])->map(fn ($links) => array_filter($links, fn ($link) => $link[2] === null || $user->can($link[2])))->filter()->all();
    // Breadcrumb on every page: home (the dashboard), the nav page this one sits under, any levels between
    // ($crumbs: [url => label]), then this page.
    $onHome = request()->routeIs('dashboard');
    $navPage = collect($sections)->collapse()->keys()->first(fn ($route) => $route !== 'dashboard' && request()->routeIs(Str::before($route, '.').'*'));
    $trail = $onHome ? [] : [route('dashboard') => 'Dashboard']
        + ($navPage && ! request()->routeIs($navPage) ? [route($navPage) => collect($sections)->collapse()[$navPage][0]] : []) + $crumbs;
    $branch = App\Models\Branches\Branch::current();
    $canSwitch = $user->seesAllBranches();
    // Breeze's profile pages flash codes, not sentences.
    $status = [
        'profile-updated' => 'Profile saved.',
        'password-updated' => 'Password saved.',
        'verification-link-sent' => 'A new verification link has been sent to your email address.',
    ][session('status')] ?? session('status');
    // Short laptop screens: tighter rows so the whole menu fits without scrolling.
    $item = 'flex items-center gap-3 rounded-lg px-3 py-2 lg:[@media(max-height:760px)]:py-1.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
    // A collapsed nav bar shows icons only; the browser remembers the choice in a cookie.
    $mini = request()->cookie('nav_mini') === '1';
    // Text that hides when collapsed but stays for screen readers.
    $miniText = 'lg:group-data-[mini=true]/nav:sr-only';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="author" content="syahmiAbdulHalim">
    <meta name="generator" content="SmartBox SBX-F961A11C1626">
    <title>{{ $title }} | SmartBox</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#117A3B">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=geist:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-mist font-shop text-ink antialiased" @keydown.escape.window="menu = false"
    x-data="{ menu: false, mini: @js($mini), toggleMini() { this.mini = ! this.mini; document.cookie = 'nav_mini=' + (this.mini ? 1 : 0) + '; path=/; max-age=31536000; samesite=lax'; } }">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:rounded-lg focus:bg-white focus:p-3">Skip to content</a>

    {{-- Header: brand, search, branch, alerts and account, on every page. --}}
    <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-rule bg-white px-3 sm:px-4">
        <button type="button" @click="menu = true" :aria-expanded="menu.toString()" aria-controls="main-nav"
            class="rounded-lg p-2 text-steel hover:bg-mist hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board lg:hidden">
            <x-icon name="menu" /><span class="sr-only">Open menu</span>
        </button>
        <a href="{{ route('dashboard') }}" class="flex shrink-0 items-center gap-2.5 rounded-lg font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-board lg:w-[13.5rem]">
            <x-logo />
            <span class="hidden leading-tight sm:block">SmartBox<span class="block text-xs font-medium uppercase tracking-wider text-steel">Inventory System</span></span>
        </a>
        {{-- Phones hide the branch switch in the menu, so say where you are. --}}
        <p class="min-w-0 truncate text-sm font-medium sm:hidden"><span class="sr-only">Branch: </span>{{ $branch->name ?? 'No branch yet' }}</p>
        {{-- Search or scan from anywhere: an exact SKU or barcode opens the product. --}}
        @php($pageHasSearch = request()->routeIs('products.index'))
        @can('products.view')
        <form action="{{ route('products.index') }}" method="GET" role="search" @class(['relative hidden max-w-md flex-1', 'md:block' => ! $pageHasSearch])>
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 !h-4 !w-4 -translate-y-1/2 text-steel" />
            <input type="search" name="search" maxlength="255" autocomplete="off" aria-label="Search products or scan a barcode" placeholder="Search products or scan a barcode"
                class="w-full rounded-lg border-rule bg-mist py-2 pl-9 text-sm placeholder:text-steel focus:border-board focus:bg-white focus:ring-board">
        </form>
        @endcan
        <div class="ml-auto flex items-center gap-1 sm:gap-2">
            @if ($canSwitch)
                <form action="{{ route('branch.switch') }}" method="POST" class="hidden items-center gap-1 sm:flex" x-data>
                    @csrf
                    <label for="branch-switch" class="sr-only">Branch</label>
                    <x-icon name="store" class="!h-4 !w-4 text-steel" />
                    <select id="branch-switch" name="branch_id" @change="$el.form.requestSubmit()" class="max-w-[11rem] rounded-lg border-0 bg-transparent py-1.5 pl-1 text-sm font-medium focus:ring-board">
                        @foreach (App\Models\Branches\Branch::orderBy('name')->get() as $option)
                            <option value="{{ $option->id }}" @selected($option->is($branch))>{{ $option->name }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="text-sm font-medium text-board">Switch</button></noscript>
                </form>
            @else
                <p class="hidden items-center gap-1.5 text-sm sm:flex"><x-icon name="store" class="!h-4 !w-4 text-steel" /><span class="sr-only">Branch:</span> {{ $branch->name ?? 'No branch yet' }}</p>
            @endif
            <span class="hidden h-6 w-px bg-rule sm:block" aria-hidden="true"></span>
            @unless ($pageHasSearch || ! $user->can('products.view'))
                <a href="{{ route('products.index') }}" class="rounded-lg p-2 text-steel hover:bg-mist hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board md:hidden">
                    <x-icon name="search" /><span class="sr-only">Search products or scan a barcode</span>
                </a>
            @endunless
            <x-bell />
            <x-profile-menu />
        </div>
    </header>

    <div class="lg:grid lg:transition-[grid-template-columns] {{ $mini ? 'lg:grid-cols-[5.25rem_minmax(0,1fr)]' : 'lg:grid-cols-[15.75rem_minmax(0,1fr)]' }}"
        :class="mini ? 'lg:grid-cols-[5.25rem_minmax(0,1fr)]' : 'lg:grid-cols-[15.75rem_minmax(0,1fr)]'">
        {{-- Nav bar: a column on wide screens, a slide-in panel on phones. --}}
        <div x-show="menu" x-cloak x-transition.opacity @click="menu = false" class="fixed inset-0 z-40 bg-ink/40 lg:hidden" aria-hidden="true"></div>
        <nav id="main-nav" aria-label="Main" :class="menu ? 'translate-x-0' : '-translate-x-full'" data-mini="{{ $mini ? 'true' : 'false' }}" :data-mini="mini.toString()"
            class="group/nav fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col overflow-y-auto overflow-x-hidden bg-white p-3 shadow-xl transition-transform lg:sticky lg:top-[4.75rem] lg:z-auto lg:m-3 lg:h-[calc(100vh-5.5rem)] lg:w-auto lg:translate-x-0 lg:rounded-2xl lg:border lg:border-rule lg:shadow-card">
            <div class="mb-2 flex items-center justify-between lg:hidden">
                <span class="px-3 font-semibold">Menu</span>
                <button type="button" @click="menu = false" class="rounded-lg p-2 text-steel hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                    <x-icon name="close" /><span class="sr-only">Close menu</span>
                </button>
            </div>
            @if ($canSwitch)
                <form action="{{ route('branch.switch') }}" method="POST" class="mb-3 px-3 sm:hidden">
                    @csrf
                    <label for="branch-switch-menu" class="text-sm text-steel">Branch</label>
                    <div class="mt-1 flex gap-2">
                        <select id="branch-switch-menu" name="branch_id" class="block w-full rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                            @foreach (App\Models\Branches\Branch::orderBy('name')->get() as $option)
                                <option value="{{ $option->id }}" @selected($option->is($branch))>{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="text-sm font-medium text-board">Switch</button>
                    </div>
                </form>
            @endif
            @foreach ($sections as $heading => $links)
                <p class="mb-1 mt-4 lg:[@media(max-height:760px)]:mt-2.5 px-3 text-xs font-semibold uppercase tracking-wider text-steel first-of-type:mt-1 {{ $miniText }}">{{ $heading }}</p>
                {{-- Collapsed, a thin line stands in for the group name; none above the first group. --}}
                @unless ($loop->first)
                    <div class="mx-3 my-3 lg:[@media(max-height:760px)]:my-2 hidden h-px bg-rule lg:group-data-[mini=true]/nav:block" aria-hidden="true"></div>
                @endunless
                <ul class="space-y-0.5">
                    @foreach ($links as $route => [$label, $icon])
                        @php($current = request()->routeIs(Str::before($route, '.').'*'))
                        <li>
                            <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif title="{{ $label }}"
                                class="{{ $item }} lg:group-data-[mini=true]/nav:justify-center lg:group-data-[mini=true]/nav:px-0 {{ $current ? 'bg-board/10 text-board' : 'text-steel hover:bg-mist hover:text-ink' }}">
                                <x-icon :name="$icon" /><span class="{{ $miniText }}">{{ $label }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach

            {{-- Wide screens only: shrink the nav bar to icons, or open it again. --}}
            <button type="button" @click="toggleMini()" :aria-expanded="(! mini).toString()" aria-controls="main-nav"
                class="{{ $item }} sticky bottom-0 mt-auto hidden w-full bg-white text-steel hover:bg-mist hover:text-ink lg:flex lg:group-data-[mini=true]/nav:justify-center lg:group-data-[mini=true]/nav:px-0">
                <x-icon name="collapse" class="transition-transform lg:group-data-[mini=true]/nav:rotate-180" />
                <span class="{{ $miniText }}" x-text="mini ? 'Expand menu' : 'Collapse menu'">{{ $mini ? 'Expand menu' : 'Collapse menu' }}</span>
            </button>
        </nav>

    <main id="content" class="min-w-0 space-y-3 p-3 lg:pl-0">
        <nav aria-label="Breadcrumb" class="px-1 text-sm">
            <ol class="flex min-w-0 items-center gap-1.5 text-steel">
                @foreach ($trail as $url => $label)
                    {{-- Phones keep home and the nav page; the levels between hide. --}}
                    <li class="flex min-w-0 shrink-0 items-center gap-1.5 {{ $loop->index >= 2 ? 'max-sm:hidden' : '' }}">
                        <a href="{{ $url }}" class="flex max-w-[14rem] items-center truncate rounded underline-offset-4 hover:text-ink hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                            @if ($loop->first)<x-icon name="home" class="!h-4 !w-4" /><span class="sr-only">{{ $label }}</span>@else{{ $label }}@endif
                        </a>
                        <span aria-hidden="true">/</span>
                    </li>
                @endforeach
                <li aria-current="page" class="flex min-w-0 items-center gap-1.5 font-medium text-ink">
                    @if ($onHome)<x-icon name="home" class="!h-4 !w-4 shrink-0" />@endif<span class="truncate">{{ $title }}</span>
                </li>
            </ol>
        </nav>
        <div class="-mt-2 flex min-h-11 flex-wrap items-center justify-between gap-3 px-1 py-1">
            <h1 data-page-title class="min-w-0 break-words text-xl font-semibold">{{ $title }}</h1>
            @if ($actions)
                <div data-page-actions class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
            @endif
        </div>
        @if ($status)
            <p role="status" class="rounded-2xl border border-board bg-white px-5 py-3 font-medium text-board shadow-card">{{ $status }}</p>
        @endif
        {{-- data-page-body: what a pop-out shows when another page opens this one over itself (app.js). --}}
        <div data-page-body class="space-y-3">{{ $slot }}</div>
        <footer class="pt-3 text-center text-xs text-steel">© {{ now()->year }} syahmiAbdulHalim. All rights reserved.</footer>
    </main>
    </div>

    {{-- Asks before anything that can't be undone; forms opt in with data-confirm (see app.js). Go back has the focus, so Enter is safe. --}}
    <dialog id="confirm-dialog" aria-labelledby="confirm-title" aria-describedby="confirm-detail"
        class="w-[min(28rem,calc(100vw-2rem))] rounded-2xl bg-white p-0 text-ink shadow-lift backdrop:bg-ink/50">
        <div class="flex gap-4 p-5">
            <span class="h-fit rounded-full bg-reorder/10 p-2 text-reorder" data-confirm-icon><x-icon name="alert" /></span>
            <div class="min-w-0">
                <h2 id="confirm-title" data-confirm-title class="break-words font-semibold"></h2>
                <p id="confirm-detail" data-confirm-detail class="mt-1 text-sm text-steel"></p>
            </div>
        </div>
        <div class="flex flex-wrap justify-end gap-3 border-t border-rule px-5 py-3">
            <button type="button" data-dialog-close autofocus class="rounded-lg border border-steel bg-white px-4 py-2 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Go back</button>
            <button type="button" data-confirm-ok class="rounded-lg bg-reorder px-4 py-2 text-sm font-semibold text-white hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-board data-[tone=go]:bg-board data-[tone=go]:hover:bg-ink"></button>
        </div>
    </dialog>

    {{-- Add, view and edit pages open in here over the list; see data-popout-page in app.js. --}}
    <dialog id="page-popout" aria-labelledby="page-popout-title"
        class="max-h-[calc(100dvh-2rem)] w-[min(64rem,calc(100vw-2rem))] rounded-2xl bg-mist data-[size=form]:w-[min(44.5rem,calc(100vw-2rem))] p-0 text-ink shadow-lift backdrop:bg-ink/50">
        <div class="sticky top-0 z-20 flex flex-wrap items-center justify-between gap-3 border-b border-rule bg-white px-5 py-3">
            <h2 id="page-popout-title" data-popout-title tabindex="-1" class="outline-none min-w-0 break-words text-lg font-semibold"></h2>
            <div class="flex items-center gap-3">
                <div data-popout-actions class="flex flex-wrap items-center gap-3"></div>
                <button type="button" data-dialog-close class="-mr-2 rounded-lg p-2 text-steel hover:bg-mist hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                    <x-icon name="close" /><span class="sr-only">Close</span>
                </button>
            </div>
        </div>
        <div data-popout-body class="space-y-3 p-3"></div>
    </dialog>
    {{-- New alerts pop up here; screen readers hear them too. --}}
    <div data-toast role="status" aria-live="polite" class="pointer-events-none fixed bottom-4 right-4 z-40 w-[min(22rem,calc(100vw-2rem))]"></div>
</body>
</html>
