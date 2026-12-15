@php
    $user = auth()->user();
    $unread = $user->unreadNotifications()->count();
    $recent = $user->notifications()->limit(8)->get();
@endphp

<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false"
    data-bell data-unread-url="{{ route('notifications.unread') }}" data-open-url="{{ url('/notifications') }}" data-count="{{ $unread }}">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="bell-panel"
        class="relative rounded-lg p-2 text-steel hover:bg-white hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
        <x-icon name="bell" />
        <span class="sr-only" data-bell-label>Alerts, {{ $unread }} unread</span>
        <span data-bell-badge @class(['absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-reorder px-1 text-center text-xs font-semibold leading-5 text-white tabular-nums', 'hidden' => $unread === 0]) aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
    </button>
    <div id="bell-panel" x-show="open" x-cloak x-transition.opacity
        class="absolute right-0 z-30 mt-2 w-[min(22rem,calc(100vw-1.5rem))] rounded-2xl border border-rule bg-white p-2 shadow-lift">
        <div class="flex items-center justify-between gap-3 px-2 py-1">
            <h2 class="font-semibold">Alerts</h2>
            @if ($unread)
                <form action="{{ route('notifications.read') }}" method="POST">
                    @csrf
                    <button type="submit" class="text-sm font-medium text-board underline-offset-4 hover:underline">Mark all as read</button>
                </form>
            @endif
        </div>
        <ul class="max-h-96 overflow-y-auto">
            @forelse ($recent as $notification)
                <x-notification-item :notification="$notification" />
            @empty
                <li class="px-2 py-3 text-sm text-steel">No alerts yet. Low stock and sync problems show up here.</li>
            @endforelse
        </ul>
        <a href="{{ route('notifications.index') }}" class="mt-1 block rounded-lg px-2 py-2 text-center text-sm font-medium text-board hover:bg-mist">See all alerts</a>
    </div>
</div>
