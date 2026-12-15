@props(['notification'])

@php
    $data = $notification->data;
    $level = $data['level'] ?? 'warning';
    $tone = ['critical' => 'bg-reorder', 'warning' => 'bg-warn', 'info' => 'bg-board'][$level] ?? 'bg-warn';
    $icon = ['critical' => 'alert', 'warning' => 'alert', 'info' => 'check'][$level] ?? 'alert';
@endphp

<li>
    <a href="{{ route('notifications.open', $notification->id) }}"
        class="flex gap-3 rounded-lg p-2 hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $notification->read_at ? '' : 'bg-board/5' }}">
        <span class="{{ $tone }} mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-white"><x-icon :name="$icon" class="!h-3.5 !w-3.5" /></span>
        <span class="min-w-0 text-sm">
            <span class="block font-medium {{ $notification->read_at ? 'text-steel' : 'text-ink' }}">
                {{ $data['title'] }}@unless ($notification->read_at)<span class="sr-only"> (unread)</span>@endunless
            </span>
            <span class="block text-steel">{{ $data['body'] }}</span>
            <span class="block text-xs text-steel">{{ $notification->created_at->diffForHumans() }}</span>
        </span>
    </a>
</li>
