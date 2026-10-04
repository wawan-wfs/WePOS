<?php

namespace Tests\Concerns;

use App\Models\Discount;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Testing\TestResponse;

/**
 * Shared fixtures: seeds the demo store (roles, 3 users, catalog) and offers small helpers
 * to open shifts, build carts and drive the POS endpoints.
 */
trait PosFixtures
{
    protected Store $store;
    protected User $owner;
    protected User $manager;
    protected User $cashier;

    protected function bootPos(array $storeSettings = []): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->store = Store::first();
        $this->owner = User::where('email', 'owner@wepos.test')->firstOrFail();
        $this->manager = User::where('email', 'manager@wepos.test')->firstOrFail();
        $this->cashier = User::where('email', 'cashier@wepos.test')->firstOrFail();

        // Default for tests: no kitchen flow, no tax, no service → orders complete on payment
        $this->configureStore(array_merge([
            'kitchen_display_enabled' => false,
            'tax_enabled' => false,
            'service_charge_enabled' => false,
        ], $storeSettings));
    }

    protected function configureStore(array $settings, array $columns = []): void
    {
        $this->store->settings = array_merge($this->store->settings, $settings);
        $this->store->fill($columns);
        $this->store->save();
        $this->store->refresh();
    }

    protected function openShift(User $user, float $cash = 100000): Shift
    {
        return Shift::create([
            'store_id' => $user->store_id,
            'user_id' => $user->id,
            'opened_at' => now(),
            'opening_cash' => $cash,
            'status' => 'open',
        ]);
    }

    protected function product(string $name): Product
    {
        return Product::where('store_id', $this->store->id)->where('name', $name)->firstOrFail();
    }

    protected function line(Product $product, int $qty = 1, array $extra = []): array
    {
        return array_merge(['product_id' => $product->id, 'quantity' => $qty], $extra);
    }

    protected function voucher(array $attrs = []): Discount
    {
        return Discount::create(array_merge([
            'store_id' => $this->store->id,
            'name' => 'Test Voucher',
            'code' => 'TEST'.random_int(100, 999),
            'type' => 'percentage',
            'value' => 10,
            'min_order' => 0,
            'is_active' => true,
        ], $attrs));
    }

    protected function createOrder(User $user, array $items, array $extra = []): TestResponse
    {
        return $this->actingAs($user)->postJson('/pos/orders', array_merge([
            'items' => $items,
            'order_type' => 'takeaway',
        ], $extra));
    }

    protected function payOrder(User $user, int $orderId, array $payments): TestResponse
    {
        return $this->actingAs($user)->postJson("/pos/orders/{$orderId}/pay", ['payments' => $payments]);
    }

    /** Create + pay in one go; returns the created order id. */
    protected function sale(User $user, array $items, array $extra = [], string $method = 'cash', ?float $tendered = null): int
    {
        $created = $this->createOrder($user, $items, $extra)->assertOk();
        $orderId = $created->json('order.id');
        $total = (float) $created->json('order.total');

        $this->payOrder($user, $orderId, [['payment_method' => $method, 'amount' => $tendered ?? $total]])->assertOk();

        return $orderId;
    }
}
