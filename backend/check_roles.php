<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "=== Users and their Roles ===" . PHP_EOL;

$users = \App\Models\User::with('roles')->get();
foreach ($users as $user) {
    $roles = $user->roles->pluck('name')->implode(', ');
    $permCount = $user->getAllPermissions()->count();
    echo $user->id . ". " . $user->name . " - Roles: " . ($roles ?: 'none') . " (" . $permCount . " permissions)" . PHP_EOL;
}

echo PHP_EOL . "=== Role Permissions ===" . PHP_EOL;
$roles = \Spatie\Permission\Models\Role::with('permissions')->get();
foreach ($roles as $role) {
    echo $role->name . ": " . $role->permissions->count() . " permissions" . PHP_EOL;
}
