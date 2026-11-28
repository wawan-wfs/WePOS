<?php

namespace Tests\Feature;

use App\Models\CheckoutRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileCheckoutTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_checkout_prices_on_the_server_and_creates_one_paid_order(): void
    {
        $shift = $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $customer = Customer::create(['store_id' => $this->store->id, 'name' => 'Budi']);

        $response = $this->checkout($this->cashier, 'checkout-key-0001', [
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'unit_price' => 1,
                'subtotal' => 1,
            ]],
            'order_type' => 'takeaway',
            'customer_id' => $customer->id,
        ], [['payment_method' => 'cash', 'amount' => 60000]]);

        $response->assertCreated()
            ->assertJsonPath('meta.replayed', false)
            ->assertJsonPath('data.total', 50000)
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.change_amount', 10000)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.unit_price', 25000)
            ->assertJsonPath('data.items.0.subtotal', 50000)
            ->assertJsonPath('data.payments.0.payment_method', 'cash')
            ->assertJsonPath('data.payments.0.amount', 50000)
            ->assertJsonPath('data.payments.0.tendered_amount', 60000)
            ->assertJsonPath('data.customer.loyalty_points', 50)
            ->assertJsonPath('data.customer.id', $customer->id);

        $this->assertSame(100 - 2, $product->fresh()->stock_quantity);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, $customer->fresh()->total_transactions);
        $this->assertSame(50, $customer->fresh()->loyalty_points);
        $this->assertSame(50000.0, (float) $shift->orders()->sum('total'));
        $this->assertDatabaseHas('checkout_requests', [
            'user_id' => $this->cashier->id,
            'idempotency_key' => 'checkout-key-0001',
            'status' => CheckoutRequest::STATUS_COMPLETED,
            'http_status' => 201,
        ]);
    }

    public function test_replay_after_commit_returns_the_same_order_without_side_effects_even_after_shift_closed(): void
    {
        $shift = $this->openShift($this->cashier);
        $product = $this->product('Mie Goreng');
        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'dine_in',
            'table_number' => 'A1',
        ];
        $payments = [['payment_method' => 'cash', 'amount' => 20000]];

        $first = $this->checkout($this->cashier, 'checkout-key-0002', $payload, $payments)->assertCreated();
        $orderId = $first->json('data.id');
        $orderNumber = $first->json('data.order_number');

        $shift->update(['status' => 'closed', 'closed_at' => now()]);

        $replay = $this->checkout($this->cashier, 'checkout-key-0002', $payload, $payments)
            ->assertOk()
            ->assertJsonPath('meta.replayed', true)
            ->assertJsonPath('data.id', $orderId)
            ->assertJsonPath('data.order_number', $orderNumber);

        $this->assertSame($first->json('data'), $replay->json('data'));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, CheckoutRequest::count());
        $this->assertSame(99, $product->fresh()->stock_quantity);
        $this->assertSame(1, \DB::table('payments')->count());
    }

    public function test_same_key_with_different_payload_is_rejected_without_a_second_sale(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Ayam Geprek');

        $this->checkout($this->cashier, 'checkout-key-0003', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 30000]])->assertCreated();

        $this->checkout($this->cashier, 'checkout-key-0003', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 60000]])
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertSame(1, Order::count());
        $this->assertSame(79, $product->fresh()->stock_quantity);
    }

    public function test_idempotency_key_is_scoped_per_store_and_account(): void
    {
        $this->openShift($this->cashier);
        $second = User::factory()->create(['store_id' => $this->store->id]);
        $second->assignRole('cashier');
        $this->openShift($second);

        $product = $this->product('Es Teh Manis');

        $one = $this->checkout($this->cashier, 'shared-key-0001', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 10000]])->assertCreated();

        $two = $this->checkout($second, 'shared-key-0001', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 10000]])->assertCreated();

        $this->assertNotSame($one->json('data.id'), $two->json('data.id'));
        $this->assertSame(2, Order::count());
    }

    public function test_checkout_refuses_to_sell_without_an_open_shift_or_from_another_store(): void
    {
        $product = $this->product('Ayam Bakar');

        $this->checkout($this->cashier, 'checkout-key-0004', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 50000]])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Anda harus membuka shift terlebih dahulu.');

        $this->assertSame(0, Order::count());
        $this->assertSame(50, $product->fresh()->stock_quantity);

        $other = Store::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'settings' => Store::defaultSettings()]);
        $foreign = User::factory()->create(['store_id' => $other->id]);
        $foreign->assignRole(\Spatie\Permission\Models\Role::findByName('cashier', 'web'));
        $this->openShift($foreign);

        $this->checkout($foreign, 'checkout-key-0004', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 50000]])
            ->assertUnprocessable();

        $this->assertSame(0, Order::count());
        $this->assertSame(50, $product->fresh()->stock_quantity);
    }

    public function test_failed_attempt_rolls_back_and_can_be_retried_with_the_same_key(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $payload = [
            'items' => [['product_id' => $product->id, 'quantity' => 500]],
            'order_type' => 'takeaway',
        ];
        $payments = [['payment_method' => 'cash', 'amount' => 12500000]];

        $this->checkout($this->cashier, 'checkout-key-0005', $payload, $payments)
            ->assertUnprocessable();

        $this->assertSame(0, Order::count());
        $this->assertSame(100, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('checkout_requests', [
            'idempotency_key' => 'checkout-key-0005',
            'status' => CheckoutRequest::STATUS_FAILED,
            'order_id' => null,
        ]);

        $product->update(['stock_quantity' => 1000]);

        $this->checkout($this->cashier, 'checkout-key-0005', $payload, $payments)
            ->assertCreated()
            ->assertJsonPath('meta.replayed', false)
            ->assertJsonPath('data.total', 12500000);

        $this->assertSame(1, Order::count());
        $this->assertSame(500, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('checkout_requests', [
            'idempotency_key' => 'checkout-key-0005',
            'status' => CheckoutRequest::STATUS_COMPLETED,
            'attempts' => 2,
        ]);
    }

    public function test_underpayment_is_rejected_and_the_sale_is_not_recorded(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');

        $this->checkout($this->cashier, 'checkout-key-0006', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 1000]])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Pembayaran kurang Rp 24.000.');

        $this->assertSame(0, Order::count());
        $this->assertSame(100, $product->fresh()->stock_quantity);

        $this->checkout($this->cashier, 'checkout-key-0007', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 25000]])->assertCreated();
    }

    public function test_key_and_payload_validation_and_store_scoped_receipt(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Mie Goreng');

        $this->checkout($this->cashier, 'short', [], [])->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->checkout($this->cashier, 'checkout-key-0008', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 20000]])
            ->assertCreated();

        $order = Order::firstOrFail();
        $token = $this->tokenFor($this->cashier);

        $this->api('GET', "/orders/{$order->id}", $token)
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.items.0.name', $product->name);

        $other = Store::create(['name' => 'Toko Lain', 'slug' => 'toko-lain', 'settings' => Store::defaultSettings()]);
        $foreign = User::factory()->create(['store_id' => $other->id]);
        $foreign->assignRole(\Spatie\Permission\Models\Role::findByName('cashier', 'web'));
        $this->api('GET', "/orders/{$order->id}", $this->tokenFor($foreign))->assertNotFound();

        $this->api('POST', '/orders/checkout', $token)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
    }

    public function test_checkpoint_scope_is_enforced_by_a_unique_index(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Mie Goreng');

        $this->checkout($this->cashier, 'checkout-key-0009', [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
        ], [['payment_method' => 'cash', 'amount' => 20000]])->assertCreated();

        $duplicate = CheckoutRequest::insertOrIgnore([
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'idempotency_key' => 'checkout-key-0009',
            'payload_hash' => str_repeat('a', 64),
            'status' => CheckoutRequest::STATUS_PENDING,
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(0, $duplicate, 'Dua baris dengan scope dan kunci yang sama harus ditolak database.');
        $this->assertSame(1, CheckoutRequest::count());
    }

    private function checkout(User $user, string $key, array $payload, array $payments)
    {
        return $this->api('POST', '/orders/checkout', $this->tokenFor($user), array_merge([
            'idempotency_key' => $key,
            'payments' => $payments,
        ], $payload));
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
