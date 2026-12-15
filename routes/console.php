<?php

use App\Models\Branches\Branch;
use App\Services\Shopify\ShopifyClient;
use App\Services\Walmart\WalmartClient;
use App\Services\Walmart\WalmartSync;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shopify:webhooks', function (ShopifyClient $shopify) {
    if (! $shopify::enabled()) {
        return $this->error('Set SHOPIFY_STORE, SHOPIFY_CLIENT_ID and SHOPIFY_CLIENT_SECRET in .env first.');
    }
    $shopify->subscribeToInventoryUpdates(route('shopify.webhook'));
    $this->info('Shopify will now send stock changes to '.route('shopify.webhook'));
})->purpose('Ask Shopify to send stock changes to this app');

Artisan::command('walmart:sync', function (WalmartSync $sync) {
    $branch = Branch::where('walmart_linked', true)->first();
    if (! WalmartClient::enabled() || ! $branch) {
        return $this->warn('Walmart is not set up: add WALMART_CLIENT_ID and WALMART_CLIENT_SECRET, then link a branch.');
    }
    [$recorded, $problems] = $sync->importOrders($branch);
    $different = $sync->checkQuantities($branch);
    $this->info("Recorded {$recorded} Walmart sales. {$problems} order lines need a look. {$different} products differ from Walmart.");
})->purpose('Bring in Walmart orders and compare stock with Walmart');

Schedule::command('walmart:sync')->everyFifteenMinutes()->withoutOverlapping();
