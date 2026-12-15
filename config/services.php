<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Two-way stock sync. Off until all three of store, client_id and client_secret are set.
    'shopify' => [
        'store' => env('SHOPIFY_STORE'), // e.g. my-shop.myshopify.com
        'client_id' => env('SHOPIFY_CLIENT_ID'),
        'client_secret' => env('SHOPIFY_CLIENT_SECRET'),
        'api_version' => env('SHOPIFY_API_VERSION', '2026-10'),
    ],

    // One seller's own Walmart Marketplace keys (Seller Center > Settings > API Key Management).
    'walmart' => [
        'client_id' => env('WALMART_CLIENT_ID'),
        'client_secret' => env('WALMART_CLIENT_SECRET'),
        'base_url' => env('WALMART_BASE_URL', 'https://marketplace.walmartapis.com'),
    ],

    // Shopee Open Platform app (open.shopee.com). Sandbox host: https://partner.test-stable.shopeemobile.com
    'shopee' => [
        'partner_id' => env('SHOPEE_PARTNER_ID'),
        'partner_key' => env('SHOPEE_PARTNER_KEY'),
        'host' => env('SHOPEE_HOST', 'https://partner.shopeemobile.com'),
    ],

    // Lazada Open Platform app (open.lazada.com). Host is per country; Malaysia by default.
    'lazada' => [
        'app_key' => env('LAZADA_APP_KEY'),
        'app_secret' => env('LAZADA_APP_SECRET'),
        'host' => env('LAZADA_HOST', 'https://api.lazada.com.my/rest'),
    ],

    // TikTok Shop Partner Center app. service_id is the app's Service ID; the authorize page differs for US shops.
    'tiktok_shop' => [
        'app_key' => env('TIKTOK_SHOP_APP_KEY'),
        'app_secret' => env('TIKTOK_SHOP_APP_SECRET'),
        'service_id' => env('TIKTOK_SHOP_SERVICE_ID'),
        'auth_url' => env('TIKTOK_SHOP_AUTH_URL', 'https://services.tiktokshop.com/open/authorize'),
        'host' => env('TIKTOK_SHOP_HOST', 'https://open-api.tiktokglobalshop.com'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
