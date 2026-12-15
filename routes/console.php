<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('shopify:webhooks', function (App\Services\Shopify\ShopifyClient $shopify) {
    if (! $shopify::enabled()) {
        return $this->error('Set SHOPIFY_STORE, SHOPIFY_CLIENT_ID and SHOPIFY_CLIENT_SECRET in .env first.');
    }
    $shopify->subscribeToInventoryUpdates(route('shopify.webhook'));
    $this->info('Shopify will now send stock changes to '.route('shopify.webhook'));
})->purpose('Ask Shopify to send stock changes to this app');
