<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="author" content="syahmiAbdulHalim">
        <meta name="generator" content="SmartBox SBX-F961A11C1626">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>SmartBox</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#117A3B">
        <link rel="apple-touch-icon" href="/icons/icon-192.png">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=geist:400,500,600,700&display=swap" rel="stylesheet">

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-mist font-shop text-ink antialiased">
        <main class="flex min-h-screen flex-col items-center px-4 pt-10 sm:justify-center sm:pt-0">
            <a href="/" class="flex items-center gap-3 rounded-lg font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                <x-logo class="h-11 w-11" animate />
                <span class="text-lg leading-tight">SmartBox<span class="block text-xs font-medium uppercase tracking-wider text-steel">Inventory System</span></span>
            </a>

            <div class="mt-6 w-full rounded-2xl border border-rule bg-white p-5 shadow-card sm:max-w-md sm:p-6">
                {{ $slot }}
            </div>
            <footer class="mt-6 pb-6 text-xs text-steel">© {{ now()->year }} syahmiAbdulHalim. All rights reserved.</footer>
        </main>
    </body>
</html>
