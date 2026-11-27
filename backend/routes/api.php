<?php

use App\Http\Controllers\Mobile\CatalogController;
use App\Http\Controllers\Mobile\CatalogAdminController;
use App\Http\Controllers\Mobile\MasterDataController;
use App\Http\Controllers\Mobile\CheckoutSelectionController;
use App\Http\Controllers\Mobile\CheckoutController;
use App\Http\Controllers\Mobile\SessionController;
use App\Http\Controllers\Mobile\InsightsController;
use App\Http\Controllers\Mobile\WorkspaceController;
use App\Http\Controllers\Mobile\OperationsWriteController;
use App\Http\Controllers\Mobile\OperationSelectionController;
use App\Http\Middleware\EnsureMobileCatalogAccess;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('mobile.')->group(function () {
    Route::post('auth/login', [SessionController::class, 'store'])
        ->middleware('throttle:mobile-login')->name('login');

    Route::middleware('auth:mobile')->group(function () {
        Route::get('insights/credit-aging',[\App\Http\Controllers\GeneralLedgerController::class,'creditAging'])->middleware('throttle:6,1');
        Route::get('warehouse-reconciliation/{id}',[\App\Http\Controllers\WarehouseReconciliationController::class,'report'])->whereNumber('id')->middleware('throttle:10,1');
        Route::post('journal/reconcile-archive',[\App\Http\Controllers\Mobile\JournalRecoveryController::class,'reconcileArchive'])->middleware('throttle:10,1');
        Route::post('journal/reconcile',[\App\Http\Controllers\Mobile\JournalRecoveryController::class,'reconcile'])->middleware('throttle:10,1');
        Route::get('auth/user', [SessionController::class, 'show'])->name('user');
        Route::post('auth/logout', [SessionController::class, 'destroy'])->name('logout');

        Route::get('insights/dashboard', [InsightsController::class, 'dashboard'])->middleware('throttle:60,1')->name('insights.dashboard');
        Route::get('insights/reconciliation',[InsightsController::class,'reconciliation'])->middleware('throttle:30,1')->name('insights.reconciliation');
        Route::get('insights/inventory', [InsightsController::class, 'inventory'])->middleware('throttle:60,1')->name('insights.inventory');

        Route::prefix('operations')->middleware('throttle:20,1')->group(function () {
            Route::get('capabilities',[OperationsWriteController::class,'capabilities']);
            Route::get('selection/{kind}',[OperationSelectionController::class,'index']);
            Route::post('stock/variant/{id}/activate',[OperationsWriteController::class,'activateVariantStock'])->whereNumber('id');
            Route::get('stock/variant/{id}/opening',[OperationsWriteController::class,'previewVariantOpening'])->whereNumber('id');
            Route::post('stock/variant/{id}/opening',[OperationsWriteController::class,'migrateVariantStock'])->whereNumber('id');
            Route::post('stock/variant/count',[OperationsWriteController::class,'countVariantStock']);
            Route::get('receipts/{key}',[OperationsWriteController::class,'lookup'])->whereUuid('key');
            Route::post('receipts/{key}/abandon',[OperationsWriteController::class,'abandon'])->whereUuid('key');
            Route::post('shift/open',[OperationsWriteController::class,'openShift']);
            Route::post('shift/close',[OperationsWriteController::class,'closeShift']);
            Route::post('orders/{id}/cash-refund',[OperationsWriteController::class,'refundCash'])->whereNumber('id');
            Route::post('stock/count',[OperationsWriteController::class,'countStock']);
            Route::post('purchases',[OperationsWriteController::class,'createPurchase']);
            Route::get('warehouse/{id}/plan',[OperationsWriteController::class,'warehousePlan'])->whereNumber('id');
            Route::get('warehouse/{id}/opening',[OperationsWriteController::class,'warehouseOpeningPreview'])->whereNumber('id');
            Route::post('warehouse/{id}/opening',[OperationsWriteController::class,'warehouseOpening'])->whereNumber('id');
            Route::post('warehouse/{id}/activate',[OperationsWriteController::class,'warehouseActivate'])->whereNumber('id');
            Route::post('warehouse/{id}/transfer',[OperationsWriteController::class,'warehouseTransfer'])->whereNumber('id');
            Route::get('purchases/{id}/partial-receive',[OperationsWriteController::class,'previewPartialReceipt'])->whereNumber('id');
            Route::post('purchases/{id}/partial-receive',[OperationsWriteController::class,'partialReceipt'])->whereNumber('id');
            Route::get('supplier-returns',[OperationsWriteController::class,'supplierReturnIndex']);
            Route::get('supplier-returns/{id}',[OperationsWriteController::class,'supplierReturnDetail'])->whereNumber('id');
            Route::post('supplier-returns/{id}/decision',[OperationsWriteController::class,'supplierReturnDecision'])->whereNumber('id');
            Route::get('supplier-returns/receipt/{id}',[OperationsWriteController::class,'supplierReturnPreview'])->whereNumber('id');
            Route::post('supplier-returns/receipt/{id}',[OperationsWriteController::class,'supplierReturnDraft'])->whereNumber('id');
            Route::post('supplier-returns/{id}/approve',[OperationsWriteController::class,'supplierReturnApprove'])->whereNumber('id');
            Route::post('purchases/{id}/receive',[OperationsWriteController::class,'receivePurchase'])->whereNumber('id');
        });

        Route::prefix('master-data')->middleware('throttle:60,1')->group(function () {
            Route::get('modules',[MasterDataController::class,'modules']);
            Route::get('products/{id}/attachments',[MasterDataController::class,'attachments'])->whereNumber('id');
            Route::put('products/{id}/attachments',[MasterDataController::class,'attach'])->whereNumber('id');
            Route::get('{kind}',[MasterDataController::class,'index']);
            Route::post('{kind}',[MasterDataController::class,'save']);
            Route::put('{kind}/{id}',[MasterDataController::class,'save'])->whereNumber('id');
            Route::post('{kind}/{id}/state',[MasterDataController::class,'state'])->whereNumber('id');
        });
        Route::prefix('catalog-admin')->middleware('throttle:30,1')->group(function () {
            Route::get('products',[CatalogAdminController::class,'index']);
            Route::post('products',[CatalogAdminController::class,'create']);
            Route::put('products/{id}',[CatalogAdminController::class,'update'])->whereNumber('id');
            Route::post('products/{id}/activate',[CatalogAdminController::class,'activate'])->whereNumber('id');
            Route::post('products/{id}/archive',[CatalogAdminController::class,'archive'])->whereNumber('id');
        });
        Route::get('checkout-selection/{kind}',[CheckoutSelectionController::class,'index'])->middleware('throttle:60,1');

        Route::prefix('warehouse-registry')->middleware('throttle:30,1')->group(function(){
            Route::get('/',[\App\Http\Controllers\WarehouseRegistryController::class,'index']);
            Route::post('/',[\App\Http\Controllers\WarehouseRegistryController::class,'store']);
            Route::put('{id}',[\App\Http\Controllers\WarehouseRegistryController::class,'update'])->whereNumber('id');
            Route::post('{id}/state',[\App\Http\Controllers\WarehouseRegistryController::class,'state'])->whereNumber('id');
        });
        Route::get('warehouse-control', [\App\Http\Controllers\WarehouseControlController::class,'modules'])->middleware('throttle:60,1');
        Route::get('warehouse-control/{kind}', [\App\Http\Controllers\WarehouseControlController::class,'listing'])->middleware('throttle:60,1');
        Route::get('workspace', [WorkspaceController::class, 'modules'])->name('workspace.modules');
        Route::get('workspace/orders/{id}/receipt',[WorkspaceController::class,'receipt'])->whereNumber('id')->middleware('throttle:30,1');
        Route::get('workspace/orders/{id}', [WorkspaceController::class, 'order'])->whereNumber('id')->middleware('throttle:60,1')->name('workspace.order');
        Route::get('workspace/{module}', [WorkspaceController::class, 'listing'])->middleware('throttle:60,1')->name('workspace.list');
        Route::middleware(EnsureMobileCatalogAccess::class)->group(function () {
            Route::post('workspace/quote', [WorkspaceController::class, 'quote'])->middleware('throttle:30,1')->name('workspace.quote');
            Route::get('checkout/capabilities', [CheckoutController::class, 'capabilities'])->name('checkout.capabilities');
            Route::get('shift/current', [CheckoutController::class, 'currentShift'])->name('shift.current');
            Route::post('checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:60,1')->name('checkout.quote');
            Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:30,1')->name('checkout.store');
            Route::post('checkout/{key}/abandon', [CheckoutController::class, 'abandon'])->whereUuid('key')->middleware('throttle:20,1')->name('checkout.abandon');
            Route::get('checkout/{key}', [CheckoutController::class, 'show'])->whereUuid('key')->name('checkout.show');
            Route::get('products', [CatalogController::class, 'products'])->name('products');
            Route::get('products/{id}', [CatalogController::class, 'detail'])->whereNumber('id')->name('products.detail');
            Route::get('vouchers', [CatalogController::class, 'vouchers'])->name('vouchers');
            Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
            Route::get('store/settings', [CatalogController::class, 'settings'])->name('settings');
        });
    });
});
