<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Support\Settings;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every list pages with the shop-themed links.
        Paginator::defaultView('vendor.pagination.shop');
        // The admin type can always do everything, whatever its ticks say, so the shop can't be locked out.
        Gate::before(fn ($user) => $user->hasRole('admin') ? true : null);
        // Marketplace keys saved on the Settings page win over .env.
        Settings::applyToConfig();

        // Sign-in trouble for the activity log (OWASP: logging and monitoring). Passwords are never logged.
        Event::listen(Failed::class, fn (Failed $event) => AuditLog::record('login.failed', (string) ($event->credentials['email'] ?? ''), [], $event->user, $event->user));
        Event::listen(Lockout::class, fn (Lockout $event) => AuditLog::record('login.locked', (string) $event->request->input('email')));
        Event::listen(PasswordReset::class, fn (PasswordReset $event) => AuditLog::record('password.reset', $event->user->email, [], $event->user, $event->user));
    }
}
