<?php

use App\Http\Controllers\Branches\BranchController;
use App\Http\Controllers\Channels\ChannelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\StockReasonController;
use App\Http\Controllers\Shopify\ShopifyWebhookController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Http\Controllers\Stock\StockTakeController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\Walmart\WalmartController;
use App\Models\Channels\ChannelConnection;
use App\Support\Settings;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread', [NotificationController::class, 'unread'])->name('notifications.unread');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->whereUuid('id')->name('notifications.open');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('products', ProductController::class)
        ->middlewareFor(['create', 'store', 'edit', 'update'], RoleMiddleware::using('admin|manager'))
        ->middlewareFor('destroy', RoleMiddleware::using('admin'));
    Route::get('/products/{product}/labels', [ProductController::class, 'labels'])->name('products.labels');
    Route::post('/products/{product}/movements', [StockMovementController::class, 'store'])
        ->middleware(RoleMiddleware::using('admin|manager|staff'))
        ->name('products.movements.store');
    Route::post('/products/{product}/transfers', [StockMovementController::class, 'transfer'])
        ->middleware(RoleMiddleware::using('admin|manager|staff'))
        ->name('products.transfers.store');

    // Buying: staff see and receive their branch's orders; admins and managers make them.
    Route::resource('purchase-orders', PurchaseOrderController::class)->except('destroy')
        ->middlewareFor(['index', 'show'], RoleMiddleware::using('admin|manager|staff'))
        ->middlewareFor(['create', 'store', 'edit', 'update'], RoleMiddleware::using('admin|manager'));
    Route::middleware(RoleMiddleware::using('admin|manager|staff'))->group(function () {
        Route::post('/purchase-orders/{purchase_order}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
        Route::get('/purchase-orders/{purchase_order}/pdf', [PurchaseOrderController::class, 'pdf'])->name('purchase-orders.pdf');
    });
    Route::middleware(RoleMiddleware::using('admin|manager'))->group(function () {
        Route::post('/purchase-orders/drafts', [PurchaseOrderController::class, 'drafts'])->name('purchase-orders.drafts');
        Route::post('/purchase-orders/{purchase_order}/status', [PurchaseOrderController::class, 'status'])->name('purchase-orders.status');
        Route::resource('suppliers', SupplierController::class)->except('show');
    });

    // Stock take: everyone counts their branch; admins and managers start, apply or cancel.
    Route::middleware(RoleMiddleware::using('admin|manager|staff'))->group(function () {
        Route::get('/stock-takes', [StockTakeController::class, 'index'])->name('stock-takes.index');
        Route::get('/stock-takes/{stock_take}', [StockTakeController::class, 'show'])->name('stock-takes.show');
        Route::post('/stock-takes/{stock_take}/counts', [StockTakeController::class, 'count'])->name('stock-takes.count');
    });
    Route::middleware(RoleMiddleware::using('admin|manager'))->group(function () {
        Route::post('/stock-takes', [StockTakeController::class, 'store'])->name('stock-takes.store');
        Route::post('/stock-takes/{stock_take}/apply', [StockTakeController::class, 'apply'])->name('stock-takes.apply');
        Route::post('/stock-takes/{stock_take}/cancel', [StockTakeController::class, 'cancel'])->name('stock-takes.cancel');
    });

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');

    Route::post('/branch', [BranchController::class, 'switch'])
        ->middleware(RoleMiddleware::using('admin|manager'))
        ->name('branch.switch');
    Route::middleware(RoleMiddleware::using('admin|manager'))->group(function () {
        Route::get('/walmart', [WalmartController::class, 'index'])->name('walmart.index');
        Route::get('/channels', [ChannelController::class, 'index'])->name('channels.index');
        Route::post('/walmart/stocks/{stock}', [WalmartController::class, 'push'])->name('walmart.push');
    });
    Route::middleware(RoleMiddleware::using('admin'))->group(function () {
        Route::put('/walmart', [WalmartController::class, 'link'])->name('walmart.link');
        Route::whereIn('channel', array_keys(ChannelConnection::CHANNELS))->group(function () {
            Route::post('/channels/{channel}/connect', [ChannelController::class, 'connect'])->name('channels.connect');
            Route::get('/channels/{channel}/callback', [ChannelController::class, 'callback'])->name('channels.callback');
        });
        Route::put('/channels/{connection}', [ChannelController::class, 'update'])->name('channels.update');
        Route::delete('/channels/{connection}', [ChannelController::class, 'destroy'])->name('channels.destroy');
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::whereIn('module', array_keys(Settings::MODULES))->group(function () {
            Route::get('/settings/{module?}', [SettingsController::class, 'show'])->name('settings.show');
            Route::put('/settings/{module}', [SettingsController::class, 'update'])->name('settings.update');
        });
        Route::post('/settings/stock/reasons', [StockReasonController::class, 'store'])->name('stock-reasons.store');
        Route::put('/settings/stock/reasons/{stockReason}', [StockReasonController::class, 'update'])->name('stock-reasons.update');
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::put('/branches/{branch}/shopify', [BranchController::class, 'linkShopify'])->name('branches.shopify.update');
    });
});

// Signed by Shopify, so no login. See ShopifyClient::verifyWebhook.
Route::post('/shopify/webhooks', ShopifyWebhookController::class)->middleware('throttle:120,1')->name('shopify.webhook');

require __DIR__.'/auth.php';
