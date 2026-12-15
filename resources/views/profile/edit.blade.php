<x-shop-layout title="Profile">
    <div class="grid items-start gap-3 xl:grid-cols-2">
        @include('profile.partials.update-profile-information-form')
        @include('profile.partials.update-password-form')
        @include('profile.partials.two-factor-form')
        @include('profile.partials.delete-user-form')
    </div>
</x-shop-layout>
