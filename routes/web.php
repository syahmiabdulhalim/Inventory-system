<?php

use App\Http\Controllers\Branches\BranchController;
use App\Http\Controllers\Channels\ChannelController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Shopify\ShopifyWebhookController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\Walmart\WalmartController;
use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::get('/dashboard', function () {
    $branch = Branch::currentOrFail();

    return view('dashboard', [
        'branch' => $branch,
        'productCount' => Product::count(),
        'toReorder' => Product::atBranch($branch)->with('latestMovement.user', 'latestMovement.transferBranch')
            ->whereColumn('stocks.quantity', '<=', 'stocks.low_stock_threshold')->orderBy('name')->get(),
        'movements' => StockMovement::where('branch_id', $branch->id)->with('product', 'user', 'transferBranch')->latest('id')->limit(10)->get(),
        'changesToday' => StockMovement::where('branch_id', $branch->id)->where('reason', '!=', 'existing')
            ->where('created_at', '>=', now(config('app.shop_timezone'))->startOfDay()->utc())->count(),
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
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
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::put('/branches/{branch}/shopify', [BranchController::class, 'linkShopify'])->name('branches.shopify.update');
    });
});

// Signed by Shopify, so no login. See ShopifyClient::verifyWebhook.
Route::post('/shopify/webhooks', ShopifyWebhookController::class)->middleware('throttle:120,1')->name('shopify.webhook');

require __DIR__.'/auth.php';
