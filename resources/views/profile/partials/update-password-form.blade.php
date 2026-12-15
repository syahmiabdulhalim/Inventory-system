<x-panel aria-labelledby="password-heading">
    <h2 id="password-heading" class="font-semibold">Password</h2>
    <p class="mt-1 text-sm text-steel">Use a long password you don't use anywhere else.</p>

    <form method="post" action="{{ route('password.update') }}" class="mt-4 space-y-5">
        @csrf
        @method('put')

        <x-product-field name="current_password" id="update_password_current_password" label="Current password" type="password" bag="updatePassword" required autocomplete="current-password" />
        <x-product-field name="password" id="update_password_password" label="New password" type="password" bag="updatePassword" required autocomplete="new-password" />
        <x-product-field name="password_confirmation" id="update_password_password_confirmation" label="Confirm new password" type="password" bag="updatePassword" required autocomplete="new-password" />

        <x-shop-button>Save password</x-shop-button>
    </form>
</x-panel>
