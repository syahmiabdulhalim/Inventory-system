<x-mail::message>
# Hello {{ $user->name }}

@if ($again)
{{ $sender->name }} has made you a new temporary password for {{ config('app.name') }}.
@else
{{ $sender->name }} has added you to {{ config('app.name') }}@if ($user->branch) at **{{ $user->branch->name }}**@endif.
@endif

<x-mail::panel>
Email: {{ $user->email }}<br>
Temporary password: **{{ $password }}**
</x-mail::panel>

It works until {{ $user->password_expires_at->tz(config('app.shop_timezone'))->format('j F Y, g:i a') }}. After you sign in, you choose your own password.

<x-mail::button :url="route('login')">
Sign in
</x-mail::button>

If you did not expect this email, ignore it and tell {{ $sender->name }}.

{{ config('app.name') }}
</x-mail::message>
