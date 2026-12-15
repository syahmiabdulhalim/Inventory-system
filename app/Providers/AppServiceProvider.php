<?php

namespace App\Providers;

use App\Support\Settings;
use Illuminate\Pagination\Paginator;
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
        // Marketplace keys saved on the Settings page win over .env.
        Settings::applyToConfig();
    }
}
