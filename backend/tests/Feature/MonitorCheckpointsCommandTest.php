<?php

namespace Tests\Feature;

use App\Models\CheckoutRequest;
use App\Models\Notification;
use App\Models\RefundRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class MonitorCheckpointsCommandTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_it_notifies_once_about_stuck_and_repeatedly_failing_checkpoints(): void
    {
        $this->staleCheckout(CheckoutRequest::STATUS_PENDING);
        $this->staleRefund($this->completedOrderId());

        $this->artisan('wepos:monitor-checkpoints', ['--minutes' => 5])
            ->expectsOutput('Toko diberi notifikasi: 1')
            ->assertExitCode(0);

        $notification = Notification::where('type', 'system')->firstOrFail();
        $this->assertSame($this->store->id, $notification->store_id);
        $this->assertStringContainsString('checkout menggantung', $notification->message);
        $this->assertStringContainsString('refund menggantung', $notification->message);

        // Running again within the hour does not duplicate the alert.
        $this->artisan('wepos:monitor-checkpoints', ['--minutes' => 5])->assertExitCode(0);
        $this->assertSame(1, Notification::where('type', 'system')->count());
    }

    public function test_recent_pending_rows_and_single_failures_are_not_alerted(): void
    {
        CheckoutRequest::insertOrIgnore([
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'idempotency_key' => 'fresh-pending-1',
            'payload_hash' => str_repeat('b', 64),
            'status' => CheckoutRequest::STATUS_PENDING,
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        CheckoutRequest::insertOrIgnore([
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'idempotency_key' => 'failed-once-1',
            'payload_hash' => str_repeat('c', 64),
            'status' => CheckoutRequest::STATUS_FAILED,
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('wepos:monitor-checkpoints', ['--minutes' => 5])
            ->expectsOutput('Toko diberi notifikasi: 0')
            ->assertExitCode(0);

        $this->assertSame(0, Notification::where('type', 'system')->count());
    }

    private function staleCheckout(string $status): CheckoutRequest
    {
        CheckoutRequest::insertOrIgnore([
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'idempotency_key' => 'stuck-checkout-1',
            'payload_hash' => str_repeat('a', 64),
            'status' => $status,
            'attempts' => 3,
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ]);

        return CheckoutRequest::where('idempotency_key', 'stuck-checkout-1')->firstOrFail();
    }

    private function staleRefund(int $orderId): RefundRequest
    {
        RefundRequest::insertOrIgnore([
            'store_id' => $this->store->id,
            'user_id' => $this->manager->id,
            'order_id' => $orderId,
            'idempotency_key' => 'stuck-refund-1',
            'payload_hash' => str_repeat('d', 64),
            'status' => RefundRequest::STATUS_PENDING,
            'attempts' => 1,
            'created_at' => now()->subMinutes(30),
            'updated_at' => now()->subMinutes(30),
        ]);

        return RefundRequest::where('idempotency_key', 'stuck-refund-1')->firstOrFail();
    }

    private function completedOrderId(): int
    {
        $this->openShift($this->cashier);
        $product = $this->product('Nasi Goreng Special');

        return $this->api('POST', '/orders/checkout', $this->tokenFor($this->cashier), [
            'idempotency_key' => 'monitor-source-1',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'order_type' => 'takeaway',
            'payments' => [['payment_method' => 'cash', 'amount' => 25000]],
        ])->assertCreated()->json('data.id');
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
