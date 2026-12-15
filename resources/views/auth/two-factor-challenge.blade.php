<x-guest-layout>
    <h1 class="mb-2 text-xl font-semibold">Two-step sign-in</h1>

    <form method="POST" action="{{ route('two-factor.verify') }}" x-data="{ recovery: @js($errors->has('recovery_code')) }">
        @csrf
        <div x-show="! recovery">
            <p class="mb-4 text-sm text-steel">Open your authenticator app and type the 6-digit code for {{ config('app.name') }}.</p>
            <x-input-label for="code" value="Code" />
            <x-text-input id="code" class="mt-1 block w-full tracking-widest" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" autofocus x-bind:disabled="recovery" />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>
        <div x-show="recovery" x-cloak>
            <p class="mb-4 text-sm text-steel">Lost your phone? Type one of the recovery codes you saved. Each works once.</p>
            <x-input-label for="recovery_code" value="Recovery code" />
            <x-text-input id="recovery_code" class="mt-1 block w-full font-mono" type="text" name="recovery_code" autocomplete="off" maxlength="30" x-bind:disabled="! recovery" />
            <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
        </div>

        <div class="mt-4 flex items-center justify-between gap-3">
            <button type="button" class="text-sm font-medium text-board underline underline-offset-4 hover:text-ink"
                @click="recovery = ! recovery; $nextTick(() => document.getElementById(recovery ? 'recovery_code' : 'code').focus())"
                x-text="recovery ? 'Use the app code' : 'Use a recovery code'">Use a recovery code</button>
            <x-primary-button>Sign in</x-primary-button>
        </div>
    </form>
</x-guest-layout>
