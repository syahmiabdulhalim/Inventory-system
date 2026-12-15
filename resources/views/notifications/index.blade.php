<x-shop-layout title="Alerts">
    @if (auth()->user()->unreadNotifications()->exists())
        <x-slot:actions>
            <form action="{{ route('notifications.read') }}" method="POST">
                @csrf
                <x-shop-button>Mark all as read</x-shop-button>
            </form>
        </x-slot:actions>
    @endif
    <x-panel aria-label="Alerts">
        @if ($notifications->isEmpty())
            <p class="text-steel">No alerts yet. Low stock, out of stock and marketplace problems show up here.</p>
        @else
            <ul class="space-y-1">
                @foreach ($notifications as $notification)
                    <x-notification-item :notification="$notification" />
                @endforeach
            </ul>
            {{ $notifications->links() }}
        @endif
    </x-panel>
</x-shop-layout>
