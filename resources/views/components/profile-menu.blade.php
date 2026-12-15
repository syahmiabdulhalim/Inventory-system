@php
    $user = auth()->user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $item = 'flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
@endphp

<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="profile-panel"
        class="flex items-center gap-2 rounded-full p-0.5 pr-2 hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
        <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-board text-xs font-semibold text-white" aria-hidden="true">{{ $initials ?: '?' }}</span>
        <span class="hidden max-w-[10rem] truncate text-sm font-medium sm:block">{{ $user->name }}</span>
        <span class="sr-only">Account menu for {{ $user->name }}</span>
    </button>
    <div id="profile-panel" x-show="open" x-cloak x-transition.opacity
        class="absolute right-0 z-30 mt-2 w-64 rounded-2xl border border-rule bg-white p-2 shadow-lift">
        <div class="border-b border-rule px-3 pb-2 pt-1">
            <p class="truncate font-medium">{{ $user->name }}</p>
            <p class="truncate text-sm text-steel">{{ $user->email }}</p>
            <p class="text-sm text-steel">{{ ucfirst($user->getRoleNames()->first() ?? 'View only') }}</p>
        </div>
        <ul class="mt-1">
            <li><a href="{{ route('profile.edit') }}" class="{{ $item }}"><x-icon name="user" class="!h-4 !w-4" />Profile</a></li>
            <li><a href="{{ route('notifications.index') }}" class="{{ $item }}"><x-icon name="bell" class="!h-4 !w-4" />Alerts</a></li>
            @if ($user->can('settings.manage'))
                <li><a href="{{ route('settings.show') }}" class="{{ $item }}"><x-icon name="gear" class="!h-4 !w-4" />Settings</a></li>
            @endif
            <li class="mt-1 border-t border-rule pt-1">
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="{{ $item }} text-reorder"><x-icon name="logout" class="!h-4 !w-4" />Log out</button>
                </form>
            </li>
        </ul>
    </div>
</div>
