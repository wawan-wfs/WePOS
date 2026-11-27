<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\ModifierController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OperationsWorkspaceController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TableController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Landing page for guests, redirect to dashboard for authenticated users
Route::get('/', function () {
    if (auth()->check()) {
        return redirect('/dashboard');
    }
    return \Inertia\Inertia::render('Welcome');
});

// Guest routes (registration disabled)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
    // Registration disabled - managed internally
    // Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    // Route::post('/register', [RegisteredUserController::class, 'store']);
});

// Authenticated routes
Route::middleware('auth')->group(function () {
    // Logout
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/logout', [AuthenticatedSessionController::class, 'destroy']);

    // Dashboard - accessible by all authenticated users
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/operations', [OperationsWorkspaceController::class, 'index'])->name('operations.index');
    Route::get('/operations/reconciliation',[ReconciliationController::class,'index'])->middleware('permission:view_reports')->name('operations.reconciliation');
    Route::get('/operations/finance-evidence',[\App\Http\Controllers\FinanceEvidenceController::class,'index'])->middleware('throttle:60,1')->name('operations.finance-evidence');
    Route::post('/operations/finance-evidence',[\App\Http\Controllers\FinanceEvidenceController::class,'draft'])->middleware('throttle:20,1');
    Route::post('/operations/finance-evidence/{id}/decision',[\App\Http\Controllers\FinanceEvidenceController::class,'decide'])->whereNumber('id')->middleware('throttle:20,1');
    Route::put('/products/{id}/variants/{variant}/modifier-policy',[\App\Http\Controllers\VariantModifierController::class,'update'])->whereNumber('id')->whereNumber('variant')->middleware('throttle:20,1');
    Route::post('/operations/finance-evidence/{id}/credit',[\App\Http\Controllers\FinanceEvidenceController::class,'credit'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/products/{id}/actual-cost-preview',[\App\Http\Controllers\ActualCostController::class,'preview'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/operations/finance-evidence/receipt/{id}',[\App\Http\Controllers\FinanceEvidenceController::class,'receipt'])->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/operations/finance-evidence/{id}/payment-reversal',[\App\Http\Controllers\FinanceEvidenceController::class,'reversePayment'])->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/operations/finance-evidence/{id}/collection-reversal',[\App\Http\Controllers\FinanceEvidenceController::class,'reverseCollection'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/operations/general-ledger',[\App\Http\Controllers\GeneralLedgerController::class,'index'])->name('operations.general-ledger');
    Route::get('/operations/general-ledger/aging',[\App\Http\Controllers\GeneralLedgerController::class,'aging'])->middleware('throttle:6,1');
    Route::get('/warehouse-reconciliation/{id}',[\App\Http\Controllers\WarehouseReconciliationController::class,'report'])->whereNumber('id')->middleware('throttle:10,1');
    Route::post('/operations/finance-evidence/warehouse-history-preview/{id}',[\App\Http\Controllers\FinanceEvidenceController::class,'warehouseHistoryPreview'])->whereNumber('id')->middleware('throttle:6,1');
    Route::get('/operations/general-ledger/historical-preview/{id}',[\App\Http\Controllers\GeneralLedgerController::class,'historicalPreview'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/operations/general-ledger/credit-preview/{id}',[\App\Http\Controllers\GeneralLedgerController::class,'creditPreview'])->whereNumber('id')->middleware('throttle:10,1');
    Route::get('/operations/general-ledger/credit-aging',[\App\Http\Controllers\GeneralLedgerController::class,'creditAging'])->middleware('throttle:6,1');
    Route::post('/operations/general-ledger/provider-status',[\App\Http\Controllers\GeneralLedgerController::class,'providerStatus'])->middleware('throttle:5,1');
    Route::get('/operations/general-ledger/report',[\App\Http\Controllers\GeneralLedgerController::class,'report'])->middleware('throttle:6,1');
    Route::get('/operations/export', [OperationsWorkspaceController::class, 'export'])->middleware('throttle:20,1')->name('operations.export');

    // Notifications - accessible by all
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::delete('/notifications/read', [NotificationController::class, 'clearRead'])->name('notifications.clear-read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    // ===================
    // POS - Kasir Access
    // ===================
    Route::middleware('permission:access_pos')->group(function () {
        Route::prefix('pos')->name('pos.')->group(function () {
            Route::get('/', [POSController::class, 'index'])->name('index');
            Route::post('/orders', [POSController::class, 'createOrder'])->name('orders.store');
            Route::get('/orders/{order}', [POSController::class, 'getOrder'])->name('orders.show');
            Route::post('/orders/{order}/pay', [POSController::class, 'processPayment'])->name('orders.pay');
            Route::post('/orders/{order}/cancel', [POSController::class, 'cancelOrder'])->name('orders.cancel');
            Route::get('/search/products', [POSController::class, 'searchProducts'])->name('search.products');
            Route::get('/search/customers', [POSController::class, 'searchCustomers'])->name('search.customers');
            Route::post('/customers', [POSController::class, 'createCustomer'])->name('customers.store');
        });

        // Shifts
        Route::prefix('shifts')->name('shifts.')->group(function () {
            Route::get('/', [ShiftController::class, 'index'])->name('index');
            Route::get('/current', [ShiftController::class, 'current'])->name('current');
            Route::post('/open', [ShiftController::class, 'open'])->name('open');
            Route::post('/close', [ShiftController::class, 'close'])->name('close');
            Route::post('/cash-log', [ShiftController::class, 'addCashLog'])->name('cash-log');
            Route::get('/{shift}', [ShiftController::class, 'show'])->name('show');
        });

        // Receipts
        Route::get('/receipt/{order}', [ReceiptController::class, 'show'])->name('receipt.show');
        Route::get('/receipt/{order}/data', [ReceiptController::class, 'data'])->name('receipt.data');

        // Kitchen Display
        Route::get('/kitchen', [KitchenController::class, 'index'])->name('kitchen.index');
        Route::post('/kitchen/{order}/status', [KitchenController::class, 'updateStatus'])->name('kitchen.status');
        Route::post('/kitchen/{order}/items/{item}/done', [KitchenController::class, 'markItemDone'])->name('kitchen.item.done');

        // Tables
        Route::get('/tables', [TableController::class, 'index'])->name('tables.index');
        Route::post('/tables/{table}/status', [TableController::class, 'updateStatus'])->name('tables.status');

        // Reservations (view)
        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::post('/reservations/{reservation}/status', [ReservationController::class, 'updateStatus'])->name('reservations.status');
        Route::delete('/reservations/{reservation}', [ReservationController::class, 'cancel'])->name('reservations.cancel');
    });

    // ===================
    // Orders Management
    // ===================
    Route::middleware('permission:view_orders')->group(function () {
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });

    Route::middleware('permission:refund_orders')->group(function () {
        Route::post('/pos/orders/{order}/refund', [POSController::class, 'refundOrder'])->name('pos.orders.refund');
    });

    // ===================
    // Products & Categories
    // ===================
    // Create routes must come before show route to prevent {product} matching "create"
    Route::middleware('permission:create_products')->group(function () {
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    });

    Route::middleware('permission:view_products')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
    });

    Route::middleware('permission:edit_products')->group(function () {
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/products/{product}/adjust-stock', [ProductController::class, 'adjustStock'])->name('products.adjust-stock');
        Route::post('/products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
    });

    Route::middleware('permission:delete_products')->group(function () {
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    Route::middleware('permission:manage_categories')->group(function () {
        Route::post('/categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::post('/categories/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        Route::resource('categories', CategoryController::class);
    });

    Route::middleware('permission:edit_products')->group(function () {
        Route::resource('modifiers', ModifierController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // ===================
    // Inventory
    // ===================
    Route::middleware('permission:view_inventory')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/warehouse-balances',[\App\Http\Controllers\WarehouseBalanceController::class,'index'])->middleware('throttle:60,1')->name('warehouse-balances.index');
        Route::get('/warehouse-control',[\App\Http\Controllers\WarehouseControlController::class,'index'])->middleware('throttle:60,1')->name('warehouse-control.index');
        Route::get('/inventory/variants',[\App\Http\Controllers\VariantInventoryController::class,'index'])->name('inventory.variants');
        Route::get('/inventory/variants/export',[\App\Http\Controllers\VariantInventoryController::class,'export'])->middleware('throttle:10,1')->name('inventory.variants.export');
    });

    Route::middleware('permission:stock_opname')->group(function () {
        Route::get('/stock-opname', [StockOpnameController::class, 'index'])->name('stock-opname.index');
        Route::post('/stock-opname', [StockOpnameController::class, 'store'])->name('stock-opname.store');
    });

    Route::middleware('permission:manage_inventory')->group(function () {
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/warehouse-registry',[\App\Http\Controllers\WarehouseRegistryController::class,'index'])->name('warehouse-registry.index');
        Route::post('/warehouse-registry',[\App\Http\Controllers\WarehouseRegistryController::class,'store'])->middleware('throttle:20,1');
        Route::put('/warehouse-registry/{id}',[\App\Http\Controllers\WarehouseRegistryController::class,'update'])->whereNumber('id')->middleware('throttle:20,1');
        Route::post('/warehouse-registry/{id}/state',[\App\Http\Controllers\WarehouseRegistryController::class,'state'])->whereNumber('id')->middleware('throttle:20,1');
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::post('/purchase-orders/{po}/status', [PurchaseOrderController::class, 'updateStatus'])->name('purchase-orders.status');
        Route::post('/purchase-orders/{po}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');

        Route::post('/tables', [TableController::class, 'store'])->name('tables.store');
        Route::delete('/tables/{table}', [TableController::class, 'destroy'])->name('tables.destroy');
    });

    // ===================
    // Customers
    // ===================
    Route::middleware('permission:view_customers')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    });

    Route::middleware('permission:manage_customers')->group(function () {
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('/customers/{customer}/add-points', [CustomerController::class, 'addPoints'])->name('customers.add-points');
        Route::post('/customers/{customer}/redeem-points', [CustomerController::class, 'redeemPoints'])->name('customers.redeem-points');
    });

    // ===================
    // Reports & Analytics
    // ===================
    Route::middleware('permission:view_reports')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    });

    Route::middleware('permission:export_reports')->group(function () {
        Route::get('/export/sales', [ExportController::class, 'salesCsv'])->name('export.sales');
        Route::get('/export/expenses', [ExportController::class, 'expensesCsv'])->name('export.expenses');
        Route::get('/export/inventory', [ExportController::class, 'inventoryCsv'])->name('export.inventory');
        Route::get('/export/shifts', [ExportController::class, 'shiftsCsv'])->name('export.shifts');
    });

    // ===================
    // Finance & Expenses
    // ===================
    Route::middleware('permission:manage_expenses')->group(function () {
        Route::resource('expenses', ExpenseController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::middleware('permission:apply_discount')->group(function () {
        Route::get('/discounts', [DiscountController::class, 'index'])->name('discounts.index');
        Route::post('/discounts', [DiscountController::class, 'store'])->name('discounts.store');
        Route::put('/discounts/{discount}', [DiscountController::class, 'update'])->name('discounts.update');
        Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy'])->name('discounts.destroy');
        Route::post('/discounts/{discount}/toggle', [DiscountController::class, 'toggleStatus'])->name('discounts.toggle');
        Route::post('/discounts/validate', [DiscountController::class, 'validate'])->name('discounts.validate');
    });

    // ===================
    // User Management
    // ===================
    Route::middleware('permission:manage_users')->group(function () {
        Route::resource('employees', EmployeeController::class);
        Route::post('/employees/{employee}/toggle-status', [EmployeeController::class, 'toggleStatus'])->name('employees.toggle-status');
    });

    Route::middleware('permission:manage_roles')->group(function () {
        Route::resource('roles', RoleController::class);
    });

    // ===================
    // Settings
    // ===================
    Route::middleware('permission:manage_settings')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::get('/storesetting', [SettingsController::class, 'store'])->name('settings.store');
        Route::put('/storesetting', [SettingsController::class, 'updateStore'])->name('settings.store.update');
        Route::get('/settings/receipt', [SettingsController::class, 'receipt'])->name('settings.receipt');
        Route::put('/settings/receipt', [SettingsController::class, 'updateReceipt'])->name('settings.receipt.update');
        Route::get('/settings/tax', [SettingsController::class, 'tax'])->name('settings.tax');
        Route::post('/settings/tax', [SettingsController::class, 'storeTax'])->name('settings.tax.store');
        Route::put('/settings/tax/{tax}', [SettingsController::class, 'updateTax'])->name('settings.tax.update');
        Route::delete('/settings/tax/{tax}', [SettingsController::class, 'destroyTax'])->name('settings.tax.destroy');
        Route::get('/settings/notifications', [SettingsController::class, 'notifications'])->name('settings.notifications');
        Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
        Route::get('/settings/appearance', [SettingsController::class, 'appearance'])->name('settings.appearance');
        Route::put('/settings/appearance', [SettingsController::class, 'updateAppearance'])->name('settings.appearance.update');

        Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');

        Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
        Route::post('/backup/create', [BackupController::class, 'create'])->name('backup.create');
        Route::get('/backup/{backup}/download', [BackupController::class, 'download'])->name('backup.download');
        Route::post('/backup/{backup}/restore', [BackupController::class, 'restore'])->name('backup.restore');
        Route::delete('/backup/{backup}', [BackupController::class, 'destroy'])->name('backup.destroy');
    });
});
