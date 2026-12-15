<x-guest-layout>
    <h1 class="mb-2 text-xl font-semibold">Choose your password</h1>
    <p class="mb-4 text-sm text-steel">Welcome, {{ auth()->user()->name }}. The temporary password worked once; now pick your own. Use a long one you don't use anywhere else.</p>

    <form method="POST" action="{{ route('password.first.update') }}">
        @csrf
        <div>
            <x-input-label for="password" value="New password" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autofocus autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Type it again" />
            <x-text-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
        </div>
        <div class="mt-4 flex items-center justify-between gap-3">
            <button type="submit" form="first-logout" class="text-sm font-medium text-steel underline underline-offset-4 hover:text-ink">Sign out</button>
            <x-primary-button>Save password</x-primary-button>
        </div>
    </form>
    <form id="first-logout" method="POST" action="{{ route('logout') }}">@csrf</form>
</x-guest-layout>
