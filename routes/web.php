<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StockMovementController;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\RoleMiddleware;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::get('/dashboard', function () {
    return view('dashboard');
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