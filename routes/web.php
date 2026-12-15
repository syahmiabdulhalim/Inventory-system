<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Products\ProductController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::get('/dashboard', function () {
    return view('dashboard', [
        'productCount' => Product::count(),
        'toReorder' => Product::with('latestMovement.user')->whereColumn('quantity', '<=', 'low_stock_threshold')->orderBy('name')->get(),
        'movements' => StockMovement::with('product', 'user')->latest('id')->limit(10)->get(),
        'changesToday' => StockMovement::where('reason', '!=', 'existing')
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
    Route::post('/products/{product}/movements', [StockMovementController::class, 'store'])
        ->middleware(RoleMiddleware::using('admin|manager|staff'))
        ->name('products.movements.store');
});

require __DIR__.'/auth.php';