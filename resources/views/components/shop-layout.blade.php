@props(['title'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | Inventory System</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=archivo:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-mist font-shop text-ink antialiased">
    <header class="bg-board text-white">
        @php($focus = 'underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white')
        <nav aria-label="Main" class="mx-auto flex max-w-5xl flex-wrap items-baseline gap-x-6 gap-y-2 px-4 py-4 sm:px-6">
            <a href="{{ route('dashboard') }}" class="w-full text-lg font-bold sm:w-auto {{ $focus }}">Inventory System</a>
            @foreach (['dashboard' => 'Dashboard', 'products.index' => 'Products', 'profile.edit' => 'Profile'] as $route => $label)
                @php($current = request()->routeIs(Str::before($route, '.').'*'))
                <a href="{{ route($route) }}" @if ($current) aria-current="page" @endif class="{{ $current ? 'underline decoration-2' : '' }} {{ $focus }}">{{ $label }}</a>
            @endforeach
            <form action="{{ route('logout') }}" method="POST" class="ml-auto">
                @csrf
                <button type="submit" class="{{ $focus }}">Log out</button>
            </form>
        </nav>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
        {{ $slot }}
    </main>
</body>
</html>
