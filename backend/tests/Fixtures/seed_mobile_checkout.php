<?php

// Disposable acceptance server only. Never run against a production database.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (getenv('WEPOS_CI_FIXTURE') !== '1' || !app()->environment('testing') ||
    config('database.default') !== 'sqlite' ||
    realpath(\Illuminate\Support\Facades\DB::connection()->getDatabaseName()) !== realpath(database_path('database.sqlite'))) {
    throw new RuntimeException('Refusing to seed outside the isolated mobile CI database.');
}

$user = \App\Models\User::where('email', 'manager@wepos.test')->firstOrFail();
$store = $user->store;
$store->settings = array_merge($store->settings, [
    'tax_enabled' => false, 'service_charge_enabled' => false, 'kitchen_display_enabled' => false,
]);
$store->save();

\App\Models\Product::create([
    'store_id' => $store->id, 'name' => 'AAA Checkout fixture',
    'price' => 10000, 'stock_quantity' => 10, 'track_stock' => true,
    'has_modifiers' => false, 'has_variants' => false, 'is_active' => true,
]);
\App\Models\Shift::create([
    'store_id' => $store->id, 'user_id' => $user->id,
    'opened_at' => now(), 'opening_cash' => 100000, 'status' => 'open',
]);
