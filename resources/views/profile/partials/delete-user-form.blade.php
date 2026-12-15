<x-panel aria-labelledby="delete-heading">
    <h2 id="delete-heading" class="font-semibold">Delete account</h2>
    <p class="mt-1 text-sm text-steel">You will be signed out and can't sign in again. Stock changes you made stay in the history, shown as "Deleted user".</p>

    <form method="post" action="{{ route('profile.destroy') }}" class="mt-4 space-y-5" onsubmit="return confirm('Delete your account? This cannot be undone.')">
        @csrf
        @method('delete')

        <x-product-field name="password" id="delete_password" label="Password" type="password" bag="userDeletion" hint="Enter your password to confirm." required autocomplete="current-password" />

        <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-reorder px-4 py-2.5 text-sm font-semibold text-white hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-reorder">Delete account</button>
    </form>
</x-panel>
