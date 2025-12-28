<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Find cashier user
$cashier = \App\Models\User::whereHas('roles', function ($q) {
    $q->where('name', 'cashier');
})->first();

if ($cashier) {
    echo "Cashier user: " . $cashier->name . " (" . $cashier->email . ")" . PHP_EOL;
    echo PHP_EOL . "Permissions:" . PHP_EOL;

    $permissions = $cashier->getAllPermissions()->pluck('name')->values()->toArray();
    foreach ($permissions as $perm) {
        echo "- " . $perm . PHP_EOL;
    }

    echo PHP_EOL . "Expected menu items that should be visible:" . PHP_EOL;

    // Check against our menu permissions
    $menuPermissions = [
        'Dashboard' => null,
        'POS / Kasir' => 'access_pos',
        'Orders' => 'view_orders',
        'Tables' => 'access_pos',
        'Reservations' => 'access_pos',
        'Kitchen' => 'access_pos',
        'Products' => 'view_products',
        'Categories' => 'manage_categories',
        'Modifiers' => 'edit_products',
        'Discounts' => 'apply_discount',
        'Stock' => 'view_inventory',
        'Stock Opname' => 'stock_opname',
        'Suppliers' => 'manage_inventory',
        'Purchase Orders' => 'manage_inventory',
        'Customers' => 'view_customers',
        'Shifts' => 'manage_shifts',
        'Expenses' => 'manage_expenses',
        'Reports' => 'view_reports',
        'Analytics' => 'view_reports',
        'Employees' => 'manage_users',
        'Roles & Permissions' => 'manage_roles',
        'Notifications' => null,
        'Activity Log' => 'manage_settings',
        'Backup' => 'manage_settings',
        'Store Settings' => 'manage_store',
        'System' => 'manage_settings',
    ];

    foreach ($menuPermissions as $menu => $perm) {
        $hasAccess = $perm === null || in_array($perm, $permissions);
        echo ($hasAccess ? "✓" : "✗") . " " . $menu . " (requires: " . ($perm ?: "none") . ")" . PHP_EOL;
    }
} else {
    echo "No cashier user found!" . PHP_EOL;
}
