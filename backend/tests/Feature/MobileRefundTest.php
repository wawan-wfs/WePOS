<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MobileRefundTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_manager_refunds_once_and_replays_without_side_effects(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');
        $customer = Customer::create(['store_id' => $this->store->id, 'name' => 'Budi']);
        $cashierToken = $this->tokenFor($this->cashier);

        $checkout = $this->api('POST', '/orders/checkout', $cashierToken, [
            'idempotency_key' => 'refund-source-0001',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
            'customer_id' => $customer->id,
            'payments' => [['payment_method' => 'cash', 'amount' => 25000]],
        ])->assertCreated();

        $orderId = $checkout->json('data.id');
        $managerToken = $this->tokenFor($this->manager);

        $refund = $this->api('POST', "/orders/{$orderId}/refund", $managerToken, [
            'idempotency_key' => 'refund-key-0001',
            'reason' => 'Pelanggan membatalkan pesanan',
        ]);

        $refund->assertOk()
            ->assertJsonPath('meta.replayed', false)
            ->assertJsonPath('data.id', $orderId)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payment_status', 'refunded');

        $this->assertSame(100, $product->fresh()->stock_quantity);
        $this->assertSame(0, $customer->fresh()->loyalty_points);
        $this->assertSame(1, Refund::count());
        $this->assertDatabaseHas('refund_requests', [
            'idempotency_key' => 'refund-key-0001',
            'status' => 'completed',
            'http_status' => 200,
        ]);

        $this->api('POST', "/orders/{$orderId}/refund", $managerToken, [
            'idempotency_key' => 'refund-key-0001',
            'reason' => 'Pelanggan membatalkan pesanan',
        ])->assertOk()
            ->assertJsonPath('meta.replayed', true)
            ->assertJsonPath('data.payment_status', 'refunded');

        $this->assertSame(1, Refund::count());
        $this->assertSame(100, $product->fresh()->stock_quantity);

        $this->api('POST', "/orders/{$orderId}/refund", $managerToken, [
            'idempotency_key' => 'refund-key-0001',
            'reason' => 'Alasan berbeda',
        ])->assertStatus(409)->assertJsonPath('code', 'idempotency_key_reused');

        $this->api('POST', "/orders/{$orderId}/refund", $managerToken, [
            'idempotency_key' => 'refund-key-0002',
            'reason' => 'Refund kedua',
        ])->assertUnprocessable();

        $this->assertSame(1, Refund::count());
    }

    public function test_refund_requires_permission_store_scope_and_valid_reason(): void
    {
        $this->openShift($this->cashier);
        $product = $this->product('Mie Goreng');
        $cashierToken = $this->tokenFor($this->cashier);

        $orderId = $this->api('POST', '/orders/checkout', $cashierToken, [
            'idempotency_key' => 'refund-source-0002',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
            'payments' => [['payment_method' => 'cash', 'amount' => 20000]],
        ])->assertCreated()->json('data.id');

        $this->api('POST', "/orders/{$orderId}/refund", $cashierToken, [
            'idempotency_key' => 'refund-key-0003',
            'reason' => 'Kasir mencoba refund',
        ])->assertForbidden();

        $managerToken = $this->tokenFor($this->manager);

        $this->api('POST', "/orders/{$orderId}/refund", $managerToken, [
            'idempotency_key' => 'refund-key-0004',
            'reason' => 'ab',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $otherStore = Store::create([
            'name' => 'Toko Lain',
            'slug' => 'toko-lain',
            'settings' => Store::defaultSettings(),
        ]);
        $foreign = User::factory()->create(['store_id' => $otherStore->id]);
        $foreign->assignRole(Role::findByName('manager', 'web'));

        $this->api('POST', "/orders/{$orderId}/refund", $this->tokenFor($foreign), [
            'idempotency_key' => 'refund-key-0005',
            'reason' => 'Refund lintas toko',
        ])->assertNotFound();

        $this->assertSame(0, Refund::count());
        // Scoped by the acting user, which is still the foreign one after the API call
        $this->assertSame(1, Order::withoutGlobalScope('store')->where('store_id', $this->store->id)->count());
    }

    public function test_profile_exposes_refund_permission_per_role(): void
    {
        $this->api('GET', '/auth/user', $this->tokenFor($this->manager))
            ->assertOk()->assertJsonPath('can_refund', true);

        $this->api('GET', '/auth/user', $this->tokenFor($this->cashier))
            ->assertOk()->assertJsonPath('can_refund', false);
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
