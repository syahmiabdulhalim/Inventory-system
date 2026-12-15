<?php

use App\Http\Controllers\Auth\FirstPasswordController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Branches\BranchController;
use App\Http\Controllers\Channels\ChannelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\Products\ProductImportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\SettingsController;
use App\Http\Controllers\Settings\StockReasonController;
use App\Http\Controllers\Shopify\ShopifyWebhookController;
use App\Http\Controllers\Stock\OfflineStockController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Http\Controllers\Stock\StockTakeController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\Walmart\WalmartController;
use App\Models\Channels\ChannelConnection;
use App\Support\Settings;
use Illuminate\Support\Facades\Route;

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
    Route::get('/welcome/password', [FirstPasswordController::class, 'edit'])->name('password.first');
    Route::post('/welcome/password', [FirstPasswordController::class, 'update'])->name('password.first.update');
    Route::post('/two-factor', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
    Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
    Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

    // Each route needs a permission from the person's user type: see Settings, User types (App\Support\Access).
    // Before the resource, so "import" is not taken for a product id.
    Route::middleware('can:products.manage')->group(function () {
        Route::get('/products/import', [ProductImportController::class, 'create'])->name('products.import');
        Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::post('/products/import/check', [ProductImportController::class, 'check'])->name('products.import.check');
        Route::post('/products/import', [ProductImportController::class, 'store'])->name('products.import.store');
    });
    Route::resource('products', ProductController::class)
        ->middlewareFor(['index', 'show'], 'can:products.view')
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:products.manage');
    Route::get('/products/{product}/labels', [ProductController::class, 'labels'])->middleware('can:products.view')->name('products.labels');
    Route::middleware('can:products.manage')->group(function () {
        Route::post('/products/{product}/photos/{photo}/main', [ProductController::class, 'mainPhoto'])->scopeBindings()->name('products.photos.main');
        Route::delete('/products/{product}/photos/{photo}', [ProductController::class, 'destroyPhoto'])->scopeBindings()->name('products.photos.destroy');
    });
    Route::get('/movements/{movement}/photo', [StockMovementController::class, 'photo'])->middleware('can:products.view')->name('movements.photo');
    // Invoices and delivery orders: buyers and the people who receive can add them.
    Route::middleware('can:purchase_orders.view')->group(function () {
        Route::post('/purchase-orders/{purchase_order}/files', [PurchaseOrderController::class, 'attach'])->name('purchase-orders.files.store');
        Route::get('/purchase-orders/{purchase_order}/files/{file}', [PurchaseOrderController::class, 'file'])->scopeBindings()->name('purchase-orders.files.show');
        Route::delete('/purchase-orders/{purchase_order}/files/{file}', [PurchaseOrderController::class, 'detach'])->scopeBindings()->middleware('can:purchase_orders.manage')->name('purchase-orders.files.destroy');
    });
    Route::middleware('can:stock.manage')->group(function () {
        Route::post('/products/{product}/movements', [StockMovementController::class, 'store'])->name('products.movements.store');
        Route::post('/products/{product}/transfers', [StockMovementController::class, 'transfer'])->name('products.transfers.store');
        Route::post('/stock/moves', [StockMovementController::class, 'move'])->name('stock.moves.store');
        Route::get('/stock/offline', [OfflineStockController::class, 'show'])->name('stock.offline');
        Route::get('/stock/offline/catalog', [OfflineStockController::class, 'catalog'])->name('stock.offline.catalog');
        Route::post('/stock/offline/sync', [OfflineStockController::class, 'sync'])->middleware('throttle:240,1')->name('stock.offline.sync');
        // Receiving changes stock, so it needs stock changes as well as seeing the order.
        Route::post('/purchase-orders/{purchase_order}/receive', [PurchaseOrderController::class, 'receive'])->middleware('can:purchase_orders.view')->name('purchase-orders.receive');
    });

    Route::resource('purchase-orders', PurchaseOrderController::class)->except('destroy')
        ->middlewareFor(['index', 'show'], 'can:purchase_orders.view')
        ->middlewareFor(['create', 'store', 'edit', 'update'], 'can:purchase_orders.manage');
    Route::get('/purchase-orders/{purchase_order}/pdf', [PurchaseOrderController::class, 'pdf'])->middleware('can:purchase_orders.view')->name('purchase-orders.pdf');
    Route::middleware('can:purchase_orders.manage')->group(function () {
        Route::post('/purchase-orders/drafts', [PurchaseOrderController::class, 'drafts'])->name('purchase-orders.drafts');
        Route::post('/purchase-orders/{purchase_order}/status', [PurchaseOrderController::class, 'status'])->name('purchase-orders.status');
        Route::post('/purchase-orders/{purchase_order}/email', [PurchaseOrderController::class, 'email'])->name('purchase-orders.email');
        Route::post('/purchase-orders/{purchase_order}/chase', [PurchaseOrderController::class, 'chase'])->name('purchase-orders.chase');
    });
    Route::get('/suppliers', [SupplierController::class, 'index'])->middleware('can:suppliers.view')->name('suppliers.index');
    Route::resource('suppliers', SupplierController::class)->except('index', 'show')->middleware('can:suppliers.manage');

    Route::middleware('can:stock_takes.view')->group(function () {
        Route::get('/stock-takes', [StockTakeController::class, 'index'])->name('stock-takes.index');
        Route::get('/stock-takes/{stock_take}', [StockTakeController::class, 'show'])->name('stock-takes.show');
        Route::post('/stock-takes/{stock_take}/counts', [StockTakeController::class, 'count'])->name('stock-takes.count');
    });
    Route::middleware('can:stock_takes.manage')->group(function () {
        Route::post('/stock-takes', [StockTakeController::class, 'store'])->name('stock-takes.store');
        Route::post('/stock-takes/cycle', [StockTakeController::class, 'cycle'])->name('stock-takes.cycle');
        Route::post('/stock-takes/{stock_take}/apply', [StockTakeController::class, 'apply'])->name('stock-takes.apply');
        Route::post('/stock-takes/{stock_take}/cancel', [StockTakeController::class, 'cancel'])->name('stock-takes.cancel');
    });

    Route::middleware('can:reports.view')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
        Route::get('/reports/not-selling', [ReportController::class, 'deadStock'])->name('reports.dead-stock');
    });

    // Only for people who see all branches; checked in the controller.
    Route::post('/branch', [BranchController::class, 'switch'])->name('branch.switch');

    Route::middleware('can:channels.view')->group(function () {
        Route::get('/walmart', [WalmartController::class, 'index'])->name('walmart.index');
        Route::get('/channels', [ChannelController::class, 'index'])->name('channels.index');
        Route::post('/walmart/stocks/{stock}', [WalmartController::class, 'push'])->name('walmart.push');
    });
    Route::middleware('can:channels.manage')->group(function () {
        Route::put('/walmart', [WalmartController::class, 'link'])->name('walmart.link');
        Route::whereIn('channel', array_keys(ChannelConnection::CHANNELS))->group(function () {
            Route::post('/channels/{channel}/connect', [ChannelController::class, 'connect'])->name('channels.connect');
            Route::get('/channels/{channel}/callback', [ChannelController::class, 'callback'])->name('channels.callback');
        });
        Route::put('/channels/{connection}', [ChannelController::class, 'update'])->name('channels.update');
        Route::delete('/channels/{connection}', [ChannelController::class, 'destroy'])->name('channels.destroy');
        Route::put('/branches/{branch}/shopify', [BranchController::class, 'linkShopify'])->name('branches.shopify.update');
    });

    Route::get('/branches', [BranchController::class, 'index'])->middleware('can:branches.view')->name('branches.index');
    Route::middleware('can:branches.manage')->group(function () {
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/temporary-password', [UserController::class, 'temporaryPassword'])->name('users.temporary-password');
        Route::post('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
    });

    Route::middleware('can:settings.manage')->group(function () {
        Route::whereIn('module', array_keys(Settings::MODULES))->group(function () {
            Route::get('/settings/{module?}', [SettingsController::class, 'show'])->name('settings.show');
            Route::put('/settings/{module}', [SettingsController::class, 'update'])->name('settings.update');
        });
        Route::post('/settings/stock/reasons', [StockReasonController::class, 'store'])->name('stock-reasons.store');
        Route::put('/settings/stock/reasons/{stockReason}', [StockReasonController::class, 'update'])->name('stock-reasons.update');
        Route::post('/settings/user-types', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/settings/user-types/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/settings/user-types/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });
});

// Signed by Shopify, so no login. See ShopifyClient::verifyWebhook.
Route::post('/shopify/webhooks', ShopifyWebhookController::class)->middleware('throttle:120,1')->name('shopify.webhook');

require __DIR__.'/auth.php';
