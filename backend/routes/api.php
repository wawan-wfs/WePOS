<?php

use App\Http\Controllers\Mobile\CatalogController;
use App\Http\Controllers\Mobile\CheckoutController;
use App\Http\Controllers\Mobile\SessionController;
use App\Http\Middleware\EnsureMobileCatalogAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('mobile.')->group(function () {
    Route::post('auth/login', [SessionController::class, 'store'])
        ->middleware('throttle:mobile-login')->name('login');

    Route::middleware('auth:mobile')->group(function () {
        Route::get('auth/user', [SessionController::class, 'show'])->name('user');
        Route::post('auth/logout', [SessionController::class, 'destroy'])->name('logout');

        Route::middleware(EnsureMobileCatalogAccess::class)->group(function () {
            Route::get('checkout/capabilities', [CheckoutController::class, 'capabilities'])->name('checkout.capabilities');
            Route::get('shift/current', [CheckoutController::class, 'currentShift'])->name('shift.current');
            Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:60,1')->name('checkout.quote');
            Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:30,1')->name('checkout.store');
            Route::post('checkout/{key}/abandon', [CheckoutController::class, 'abandon'])->whereUuid('key')->middleware('throttle:20,1')->name('checkout.abandon');
            Route::get('checkout/{key}', [CheckoutController::class, 'show'])->whereUuid('key')->name('checkout.show');
            Route::get('products', [CatalogController::class, 'products'])->name('products');
            Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
            Route::get('store/settings', [CatalogController::class, 'settings'])->name('settings');
        });
    });
});
