<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold">Log in</h1>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-steel text-board focus:ring-board" name="remember">
                <span class="ms-2 text-sm">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex items-center justify-end mt-4">
            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-board underline underline-offset-4 hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif

            <x-primary-button class="ms-3">
                {{ __('Log in') }}
            </x-primary-button>
        </div>
    </form>

    <p class="mt-5 border-t border-rule pt-4 text-sm text-steel">Need an account? Ask your admin to add you.</p>

    {{-- Seeded accounts (DatabaseSeeder, DemoSeeder) share the factory password; never show them outside local. --}}
    @env('local')
        <div class="mt-4 border-t border-rule pt-4" x-data>
            <p class="text-sm font-semibold">Demo accounts</p>
            <p class="text-xs text-steel">Tap one to fill in the form.</p>
            <div class="mt-2 grid gap-2">
                @foreach (['test@example.com' => 'Admin', 'aina@example.com' => 'Manager', 'farid@example.com' => 'Staff', 'mei@example.com' => 'Staff'] as $demoEmail => $demoRole)
                    <button type="button"
                            class="flex justify-between rounded border border-rule px-3 py-2 text-left text-sm hover:border-board focus-visible:outline focus-visible:outline-2 focus-visible:outline-board"
                            @click="document.getElementById('email').value = '{{ $demoEmail }}'; document.getElementById('password').value = 'password'; document.getElementById('password').focus()">
                        <span>{{ $demoEmail }}</span>
                        <span class="text-steel">{{ $demoRole }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    @endenv
</x-guest-layout>
