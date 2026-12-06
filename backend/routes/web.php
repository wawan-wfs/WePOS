<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\IngredientController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\ModifierController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\POSController;
use App\Http\Controllers\SelfOrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\StoreSwitcherController;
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

// Self-order: guests scan the QR on their table (no auth — see SelfOrderController)
Route::get('/self-order/{token}', [SelfOrderController::class, 'show'])->name('self-order.show');
Route::post('/self-order/{token}', [SelfOrderController::class, 'store'])
    ->middleware('throttle:self-order')->name('self-order.store');

// Guest routes (registration disabled)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');
    // Registration disabled - managed internally
    // Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    // Route::post('/register', [RegisteredUserController::class, 'store']);
});

// Authenticated routes
Route::middleware('auth')->group(function () {
    // Logout
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Dashboard - accessible by all authenticated users
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/stores/switch', [StoreSwitcherController::class, 'switch'])->name('stores.switch');
    Route::post('/stores', [StoreSwitcherController::class, 'store'])->middleware('role:owner')->name('stores.store');

    // Notifications - read for all, delete restricted to settings managers
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::middleware('permission:manage_settings')->group(function () {
        Route::delete('/notifications/read', [NotificationController::class, 'clearRead'])->name('notifications.clear-read');
        Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    });

    // ===================
    // POS - Kasir Access
    // ===================
    Route::middleware('permission:access_pos')->group(function () {
        Route::prefix('pos')->name('pos.')->group(function () {
            Route::get('/', [POSController::class, 'index'])->name('index');
            Route::post('/orders', [POSController::class, 'createOrder'])->name('orders.store');
            Route::get('/orders/{order}', [POSController::class, 'getOrder'])->name('orders.show');
            Route::patch('/orders/{order}', [POSController::class, 'appendOrderItems'])->name('orders.append');
            Route::post('/orders/{order}/pay', [POSController::class, 'processPayment'])->name('orders.pay');
            Route::post('/orders/{order}/qris', [POSController::class, 'generateQris'])->name('orders.qris');
            Route::get('/orders/{order}/qris/status', [POSController::class, 'qrisStatus'])->name('orders.qris.status');
            Route::post('/orders/{order}/move-table', [POSController::class, 'moveTable'])->name('orders.move-table');
            Route::post('/orders/{order}/split', [POSController::class, 'splitOrder'])->name('orders.split');
            Route::post('/orders/{order}/cancel', [POSController::class, 'cancelOrder'])->name('orders.cancel');
            Route::post('/verify-pin', [POSController::class, 'verifyPin'])->name('verify-pin');
            Route::get('/search/products', [POSController::class, 'searchProducts'])->name('search.products');
            Route::get('/search/customers', [POSController::class, 'searchCustomers'])->name('search.customers');
            Route::post('/customers', [POSController::class, 'createCustomer'])->name('customers.store');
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

    // Staff Attendance & Commissions
    Route::middleware('permission:access_pos|manage_users')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
        Route::get('/attendance/kiosk', [AttendanceController::class, 'kiosk'])->name('attendance.kiosk');
        Route::post('/attendance/clock', [AttendanceController::class, 'clock'])->name('attendance.clock');
        Route::post('/attendance/enroll-face', [AttendanceController::class, 'enrollFace'])->name('attendance.enroll-face');
        Route::post('/attendance/face', [AttendanceController::class, 'clockFace'])->name('attendance.face');
    });

    // Shifts (cashier/POS manage their own shifts; finance/manager/owner can view all shifts)
    Route::prefix('shifts')->name('shifts.')->group(function () {
        Route::get('/current', [ShiftController::class, 'current'])
            ->middleware('permission:access_pos|manage_shifts')->name('current');
        Route::middleware('permission:manage_shifts')->group(function () {
            Route::post('/open', [ShiftController::class, 'open'])->name('open');
            Route::post('/close', [ShiftController::class, 'close'])->name('close');
            Route::post('/cash-log', [ShiftController::class, 'addCashLog'])->name('cash-log');
        });
        Route::middleware('permission:manage_shifts|view_all_shifts')->group(function () {
            Route::get('/', [ShiftController::class, 'index'])->name('index');
            Route::get('/{shift}/report', [ShiftController::class, 'report'])->name('report');
            Route::get('/{shift}', [ShiftController::class, 'show'])->name('show');
        });
    });

    // ===================
    // Orders Management
    // ===================
    Route::middleware('permission:view_orders')->group(function () {
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    });

    Route::middleware('permission:access_pos|refund_orders')->group(function () {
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
        Route::put('/products/{product}/recipes', [ProductController::class, 'syncRecipes'])->name('products.recipes');
        Route::post('/products/{product}/adjust-stock', [ProductController::class, 'adjustStock'])->name('products.adjust-stock');
        Route::post('/products/{product}/toggle', [ProductController::class, 'toggle'])->name('products.toggle');
    });

    Route::middleware('permission:delete_products')->group(function () {
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    Route::middleware('permission:manage_categories')->group(function () {
        Route::post('/categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::post('/categories/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        Route::resource('categories', CategoryController::class)->except(['show']);
    });

    Route::middleware('permission:edit_products')->group(function () {
        Route::resource('modifiers', ModifierController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // ===================
    // Inventory
    // ===================
    Route::middleware('permission:view_inventory')->group(function () {
        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/ingredients', [IngredientController::class, 'index'])->name('ingredients.index');
    });

    Route::middleware('permission:stock_opname')->group(function () {
        Route::get('/stock-opname', [StockOpnameController::class, 'index'])->name('stock-opname.index');
        Route::post('/stock-opname', [StockOpnameController::class, 'store'])->name('stock-opname.store');
    });

    Route::middleware('permission:manage_inventory')->group(function () {
        Route::post('/ingredients', [IngredientController::class, 'store'])->name('ingredients.store');
        Route::put('/ingredients/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
        Route::delete('/ingredients/{ingredient}', [IngredientController::class, 'destroy'])->name('ingredients.destroy');
        Route::post('/ingredients/{ingredient}/adjust', [IngredientController::class, 'adjust'])->name('ingredients.adjust');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::post('/purchase-orders/{po}/status', [PurchaseOrderController::class, 'updateStatus'])->name('purchase-orders.status');
        Route::post('/purchase-orders/{po}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');

        Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('stock-transfers.index');
        Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('stock-transfers.store');
        Route::post('/stock-transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('stock-transfers.receive');

        Route::post('/tables', [TableController::class, 'store'])->name('tables.store');
        Route::post('/tables/positions', [TableController::class, 'savePositions'])->name('tables.positions');
        Route::delete('/tables/{table}', [TableController::class, 'destroy'])->name('tables.destroy');
    });

    // ===================
    // Customers
    // ===================
    Route::middleware('permission:manage_customers')->group(function () {
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('/customers/{customer}/add-points', [CustomerController::class, 'addPoints'])->name('customers.add-points');
        Route::post('/customers/{customer}/redeem-points', [CustomerController::class, 'redeemPoints'])->name('customers.redeem-points');
    });

    Route::middleware('permission:view_customers')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    });

    // ===================
    // Reports & Analytics
    // ===================
    Route::middleware('permission:view_reports')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/consolidated', [ReportController::class, 'consolidated'])->name('reports.consolidated');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    });

    Route::middleware('permission:export_reports')->group(function () {
        Route::get('/export/sales', [ExportController::class, 'salesCsv'])->name('export.sales');
        Route::get('/export/expenses', [ExportController::class, 'expensesCsv'])->name('export.expenses');
        Route::get('/export/inventory', [ExportController::class, 'inventoryCsv'])->name('export.inventory');
        Route::get('/export/shifts', [ExportController::class, 'shiftsCsv'])->name('export.shifts');
        Route::get('/export/pnl', [ExportController::class, 'pnlCsv'])->name('export.pnl');
    });

    // ===================
    // Finance & Expenses
    // ===================
    Route::middleware('permission:manage_expenses')->group(function () {
        Route::resource('expenses', ExpenseController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::middleware('permission:apply_discount')->group(function () {
        Route::post('/discounts/validate', [DiscountController::class, 'validate'])->name('discounts.validate');
    });

    Route::middleware('permission:manage_discounts')->group(function () {
        Route::get('/discounts', [DiscountController::class, 'index'])->name('discounts.index');
        Route::post('/discounts', [DiscountController::class, 'store'])->name('discounts.store');
        Route::put('/discounts/{discount}', [DiscountController::class, 'update'])->name('discounts.update');
        Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy'])->name('discounts.destroy');
        Route::post('/discounts/{discount}/toggle', [DiscountController::class, 'toggleStatus'])->name('discounts.toggle');
    });

    // ===================
    // User Management
    // ===================
    Route::middleware('permission:manage_users')->group(function () {
        Route::resource('employees', EmployeeController::class)->except(['show']);
        Route::post('/employees/{employee}/toggle-status', [EmployeeController::class, 'toggleStatus'])->name('employees.toggle-status');
        Route::post('/employees/{employee}/pin', [EmployeeController::class, 'setPin'])->name('employees.pin');
    });

    Route::middleware('permission:manage_roles')->group(function () {
        Route::resource('roles', RoleController::class)->except(['show']);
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

        Route::middleware('role:owner')->group(function () {
            Route::get('/backup', [BackupController::class, 'index'])->name('backup.index');
            Route::post('/backup/create', [BackupController::class, 'create'])->name('backup.create');
            Route::get('/backup/{backup}/download', [BackupController::class, 'download'])->name('backup.download');
            Route::post('/backup/{backup}/restore', [BackupController::class, 'restore'])->name('backup.restore');
            Route::delete('/backup/{backup}', [BackupController::class, 'destroy'])->name('backup.destroy');
        });
    });
});
