<?php

use App\Http\Controllers\Mobile\CatalogController;
use App\Http\Controllers\Mobile\OrderController;
use App\Http\Controllers\Mobile\SessionController;
use App\Http\Controllers\Mobile\ShiftController;
use App\Http\Middleware\EnsureMobileCatalogAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('mobile.')->group(function () {
    Route::post('auth/login', [SessionController::class, 'store'])
        ->middleware('throttle:mobile-login')->name('login');

    Route::middleware('auth:mobile')->group(function () {
        Route::get('auth/user', [SessionController::class, 'show'])->name('user');
        Route::post('auth/logout', [SessionController::class, 'destroy'])->name('logout');

        Route::middleware(EnsureMobileCatalogAccess::class)->group(function () {
            Route::get('products', [CatalogController::class, 'products'])->name('products');
            Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
            Route::get('store/settings', [CatalogController::class, 'settings'])->name('settings');
            Route::post('orders/checkout', [OrderController::class, 'checkout'])
                ->middleware('throttle:120,1')->name('orders.checkout');
            Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [OrderController::class, 'show'])
                ->whereNumber('order')->name('orders.show');
            Route::post('orders/{order}/refund', [OrderController::class, 'refund'])
                ->whereNumber('order')->middleware('throttle:60,1')->name('orders.refund');
            Route::get('shift/current', [ShiftController::class, 'current'])->name('shift.current');
        });
    });
});
