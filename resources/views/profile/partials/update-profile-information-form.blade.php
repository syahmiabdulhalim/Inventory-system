<x-panel aria-labelledby="profile-heading">
    <h2 id="profile-heading" class="font-semibold">Your details</h2>
    <p class="mt-1 text-sm text-steel">Your name shows in the stock history next to every change you make.</p>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-4 space-y-5">
        @csrf
        @method('patch')

        <x-product-field name="name" label="Name" :value="$user->name" required maxlength="255" autocomplete="name" />
        <x-product-field name="email" label="Email" type="email" :value="$user->email" required maxlength="255" autocomplete="username" />

        @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
            <p class="text-sm">
                Your email address is not verified.
                <button form="send-verification" class="font-medium text-board underline underline-offset-4 hover:text-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Send the verification email again</button>
            </p>
        @endif

        <x-shop-button>Save details</x-shop-button>
    </form>
</x-panel>
