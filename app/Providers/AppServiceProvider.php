<?php

namespace App\Providers;

use App\Support\Settings;
use Illuminate\Pagination\Paginator;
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
    }
}
