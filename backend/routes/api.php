<?php

use App\Http\Controllers\Mobile\AttendanceController;
use App\Http\Controllers\Mobile\CatalogController;
use App\Http\Controllers\Mobile\CustomerController;
use App\Http\Controllers\Mobile\DiscountController;
use App\Http\Controllers\Mobile\OrderController;
use App\Http\Controllers\Mobile\SessionController;
use App\Http\Controllers\Mobile\ShiftController;
use App\Http\Controllers\QrisWebhookController;
use App\Http\Middleware\EnsureMobileCatalogAccess;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/qris/{provider}', [QrisWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('webhooks.qris');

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
            Route::post('orders/{order}/qris', [OrderController::class, 'generateQris'])
                ->whereNumber('order')->middleware('throttle:60,1')->name('orders.qris.generate');
            Route::get('orders/{order}/qris/status', [OrderController::class, 'qrisStatus'])
                ->whereNumber('order')->name('orders.qris.status');
            Route::post('orders/{order}/refund', [OrderController::class, 'refund'])
                ->whereNumber('order')->middleware('throttle:60,1')->name('orders.refund');
            Route::get('shift/current', [ShiftController::class, 'current'])->name('shift.current');
            Route::post('shift/open', [ShiftController::class, 'open'])->name('shift.open');
            Route::post('shift/close', [ShiftController::class, 'close'])->name('shift.close');
            Route::post('shift/cash-log', [ShiftController::class, 'addCashLog'])->name('shift.cash-log');
            Route::get('shift/summary', [ShiftController::class, 'summary'])->name('shift.summary');
            Route::get('discounts', [DiscountController::class, 'index'])->name('discounts.index');
            Route::post('discounts/validate', [DiscountController::class, 'validateVoucher'])->name('discounts.validate');
            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('employees', [AttendanceController::class, 'employees'])->name('employees.index');
            Route::post('attendance/pin', [AttendanceController::class, 'pin'])->name('attendance.pin');
            Route::post('attendance/enroll-face', [AttendanceController::class, 'enrollFace'])->name('attendance.enroll-face');
            Route::post('attendance/face', [AttendanceController::class, 'face'])->name('attendance.face');
        });
    });
});
