@props(['reorderCount' => 0])

@php
    $user = auth()->user();
    // [route, query, icon, label, what it is for, shown to]. Each person only sees what their user type can open.
    $shortcuts = collect([
        ['products.index', [], 'camera', 'Find or scan', 'Open a product to record stock', $user->can('products.view')],
        ['products.create', [], 'plus', 'Add product', 'New item with its SKU and price', $user->can('products.manage')],
        ['products.index', ['reorder' => 1], 'alert', 'To reorder', $reorderCount ? number_format($reorderCount).' at or below reorder point' : 'Nothing to reorder', $user->can('products.view')],
        ['reports.index', [], 'chart', 'Reports', 'Sales, profit and stock moves', $user->can('reports.view')],
        ['stock-takes.index', [], 'clipboard', 'Stock take', 'Count the shelves, fix the differences', $user->can('stock_takes.view')],
        ['purchase-orders.index', [], 'truck', 'Purchase orders', 'Order from suppliers and receive deliveries', $user->can('purchase_orders.view')],
        ['suppliers.index', [], 'user', 'Suppliers', 'Who you buy from', $user->can('suppliers.view')],
        ['channels.index', [], 'cart', 'Marketplaces', 'Shopee, Lazada and TikTok Shop', $user->can('channels.view')],
        ['walmart.index', [], 'globe', 'Walmart', 'Walmart stock and orders', $user->can('channels.view')],
        ['branches.index', [], 'store', 'Branches and people', 'Branches, user types and new people', $user->can('branches.view')],
        ['settings.show', [], 'gear', 'Settings', 'Currency, stock rules, user types and keys', $user->can('settings.manage')],
    ])->filter(fn ($s) => $s[5]);
@endphp

<nav aria-labelledby="shortcuts-heading">
    <h2 id="shortcuts-heading" class="sr-only">Shortcuts</h2>
    <ul class="grid grid-cols-2 gap-2 text-sm sm:gap-3 sm:text-base lg:grid-cols-4 2xl:grid-cols-5">
        @foreach ($shortcuts as [$route, $query, $icon, $label, $hint])
            @php($warn = $icon === 'alert' && $reorderCount > 0)
            <li>
                <a href="{{ route($route, $query) }}"
                    class="group flex h-full items-center gap-3 rounded-2xl border bg-white p-2.5 sm:items-start hover:border-board shadow-card transition motion-safe:hover:-translate-y-0.5 hover:shadow-lift focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-board sm:p-4 {{ $warn ? 'border-warn/50' : 'border-rule' }}">
                    <span class="inline-flex h-8 w-8 shrink-0 sm:h-9 sm:w-9 items-center justify-center rounded-xl {{ $warn ? 'bg-warn/10 text-warn' : 'bg-mist text-board' }} group-hover:bg-board group-hover:text-white" aria-hidden="true">
                        <x-icon :name="$icon" />
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold leading-tight">{{ $label }}@if ($warn)<span class="ml-1.5 rounded-full bg-warn px-1.5 text-xs text-white tabular-nums sm:hidden">{{ number_format($reorderCount) }}</span>@endif</span>
                        {{-- Phones: names only, so the stock numbers stay on the first screen. --}}
                        <span class="mt-0.5 hidden text-sm leading-snug text-steel sm:block">{{ $hint }}</span>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
