<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileShiftOrdersTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_current_shift_is_empty_until_one_is_open_and_then_reports_live_totals(): void
    {
        $token = $this->tokenFor($this->cashier);

        $this->api('GET', '/shift/current', $token)
            ->assertOk()
            ->assertJsonPath('data.shift', null);

        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');

        $this->api('POST', '/orders/checkout', $token, [
            'idempotency_key' => 'shift-total-0001',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'order_type' => 'takeaway',
            'payments' => [['payment_method' => 'cash', 'amount' => 50000]],
        ])->assertCreated();

        $this->api('GET', '/shift/current', $token)
            ->assertOk()
            ->assertJsonPath('data.shift.status', 'open')
            ->assertJsonPath('data.shift.total_sales', 50000)
            ->assertJsonPath('data.shift.total_transactions', 1)
            ->assertJsonPath('data.shift.user_id', $this->cashier->id);
    }

    public function test_current_shift_is_per_account_and_store(): void
    {
        $this->openShift($this->manager);

        $this->api('GET', '/shift/current', $this->tokenFor($this->cashier))
            ->assertOk()
            ->assertJsonPath('data.shift', null);

        $otherStore = Store::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'settings' => Store::defaultSettings()]);
        $foreign = User::factory()->create(['store_id' => $otherStore->id]);
        $foreign->assignRole(\Spatie\Permission\Models\Role::findByName('cashier', 'web'));

        $this->api('GET', '/shift/current', $this->tokenFor($foreign))
            ->assertOk()
            ->assertJsonPath('data.shift', null);
    }

    public function test_order_history_is_store_scoped_newest_first_and_paginated(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $token = $this->tokenFor($this->cashier);

        foreach ([1, 2, 3] as $index) {
            $this->api('POST', '/orders/checkout', $token, [
                'idempotency_key' => 'history-key-000'.$index,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
                'order_type' => 'takeaway',
                'payments' => [['payment_method' => 'cash', 'amount' => 25000]],
            ])->assertCreated();
        }

        $this->assertSame(3, Order::where('store_id', $this->store->id)->count());

        $response = $this->api('GET', '/orders?per_page=2', $token)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.total', 25000)
            ->assertJsonPath('data.0.items_count', 1)
            ->assertJsonPath('data.0.status', 'completed');

        $this->assertGreaterThan($response->json('data.1.id'), $response->json('data.0.id'));

        $this->api('GET', '/orders?status=refunded', $token)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->api('GET', '/orders?status=bogus', $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $otherStore = Store::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'settings' => Store::defaultSettings()]);
        $foreign = User::factory()->create(['store_id' => $otherStore->id]);
        $foreign->assignRole(\Spatie\Permission\Models\Role::findByName('cashier', 'web'));

        $this->api('GET', '/orders', $this->tokenFor($foreign))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_catalog_exposes_variants_and_modifiers_used_by_checkout(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $variant = $product->variants()->create([
            'name' => 'Porsi Jumbo',
            'price' => 30000,
            'stock_quantity' => 10,
            'is_active' => true,
        ]);
        $modifier = \App\Models\Modifier::create([
            'store_id' => $this->store->id,
            'name' => 'Level Pedas',
            'is_required' => true,
            'min_selections' => 1,
            'max_selections' => 1,
            'is_active' => true,
        ]);
        $option = $modifier->options()->create([
            'name' => 'Extra Pedas',
            'price' => 2000,
            'is_default' => true,
            'is_active' => true,
        ]);
        $product->modifiers()->attach($modifier->id);
        $product->update(['has_variants' => true, 'has_modifiers' => true]);

        $token = $this->tokenFor($this->cashier);

        $catalog = $this->api('GET', '/products', $token)->assertOk()->json('data');
        $row = collect($catalog)->firstWhere('id', $product->id);

        $this->assertNotNull($row, 'Produk harus ada di katalog mobile.');
        $this->assertSame($variant->id, $row['variants'][0]['id']);
        $this->assertSame(30000, $row['variants'][0]['price']);
        $this->assertSame($modifier->id, $row['modifiers'][0]['id']);
        $this->assertTrue($row['modifiers'][0]['is_required']);
        $this->assertSame($option->id, $row['modifiers'][0]['options'][0]['id']);
        $this->assertSame(2000, $row['modifiers'][0]['options'][0]['price']);

        $this->api('GET', '/store/settings', $token)
            ->assertOk()
            ->assertJsonPath('settings.tax_inclusive', false);

        $this->api('POST', '/orders/checkout', $token, [
            'idempotency_key' => 'variant-key-0001',
            'items' => [[
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'quantity' => 1,
                'modifiers' => [['modifier_option_id' => $option->id]],
            ]],
            'order_type' => 'takeaway',
            'payments' => [['payment_method' => 'cash', 'amount' => 32000]],
        ])->assertCreated()
            ->assertJsonPath('data.total', 32000)
            ->assertJsonPath('data.items.0.unit_price', 30000)
            ->assertJsonPath('data.items.0.modifiers.0.name', 'Level Pedas: Extra Pedas');
    }

    private function tokenFor(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->json('token');
    }

    private function api(string $method, string $path, string $token, array $body = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $this->json($method, '/api/v1'.$path, $body, ['Authorization' => 'Bearer '.$token]);
    }
}
