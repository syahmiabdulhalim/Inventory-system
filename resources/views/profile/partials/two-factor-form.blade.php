@php
    $user = auth()->user();
    $pending = $user->two_factor_secret && ! $user->hasTwoFactor();
    $quiet = 'rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
@endphp

<x-panel aria-labelledby="two-factor-heading" id="two-factor">
    <h2 id="two-factor-heading" class="font-semibold">Two-step sign-in</h2>
    <p class="mt-1 text-sm text-steel">After your password, you also type a code from an app on your phone (Google Authenticator, Microsoft Authenticator or similar). A stolen password alone is then not enough.</p>

    @if ($user->hasTwoFactor())
        <p class="mt-4 inline-flex items-center gap-2 rounded-lg bg-board/10 px-3 py-1.5 text-sm font-medium text-board"><x-icon name="check" class="!h-4 !w-4" />On since {{ $user->two_factor_confirmed_at->tz(config('app.shop_timezone'))->format('j M Y') }}</p>

        @if (session('recovery_codes'))
            <div class="mt-4 rounded-lg border border-warn bg-white p-4" role="alert">
                <p class="text-sm font-semibold">Save these recovery codes now. They are shown only once.</p>
                <p class="mt-1 text-sm text-steel">If you lose your phone, each code lets you sign in one time. Keep them somewhere safe, away from this computer.</p>
                <ul class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-sm">
                    @foreach (session('recovery_codes') as $code)
                        <li>{{ $code }}</li>
                    @endforeach
                </ul>
            </div>
        @else
            <p class="mt-3 text-sm">{{ count($user->two_factor_recovery_codes ?? []) }} recovery {{ Str::plural('code', count($user->two_factor_recovery_codes ?? [])) }} left.</p>
        @endif

        <form method="POST" action="{{ route('two-factor.recovery-codes') }}" class="mt-4 grid gap-4">
            @csrf
            <x-product-field name="current_password" id="two_factor_password" label="Password" type="password" bag="twoFactor" hint="Needed to make new recovery codes or turn this off." required autocomplete="current-password" />
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="{{ $quiet }}">New recovery codes</button>
                <button type="submit" formaction="{{ route('two-factor.disable') }}" name="_method" value="DELETE" class="rounded-lg px-2 py-2.5 text-sm font-semibold text-reorder underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-reorder">Turn off</button>
            </div>
        </form>
    @elseif ($pending)
        <ol class="mt-4 grid gap-4 text-sm">
            <li>
                <p class="font-medium">1. Scan this with the app.</p>
                <div class="mt-2 inline-block rounded-lg border border-rule bg-white p-2" aria-hidden="true">{!! app(App\Support\TwoFactor::class)->qrSvg($user) !!}</div>
                <p class="mt-2 text-steel">Can't scan? Type this key in the app instead:</p>
                <p class="mt-1 break-all font-mono text-ink">{{ trim(chunk_split($user->two_factor_secret, 4, ' ')) }}</p>
            </li>
            <li>
                <p class="font-medium">2. Type the 6-digit code the app shows.</p>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-2 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="w-40">
                        <x-product-field name="code" id="two_factor_code" label="Code" bag="twoFactor" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" autofocus />
                    </div>
                    <x-shop-button>Turn on</x-shop-button>
                </form>
            </li>
        </ol>
        <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-4">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm font-medium text-steel underline-offset-4 hover:text-ink hover:underline">Cancel</button>
        </form>
    @else
        <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-4 grid gap-4">
            @csrf
            <x-product-field name="current_password" id="two_factor_password" label="Password" type="password" bag="twoFactor" required autocomplete="current-password" />
            <div><x-shop-button>Set up</x-shop-button></div>
        </form>
    @endif
</x-panel>
