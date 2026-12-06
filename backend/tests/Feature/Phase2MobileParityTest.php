<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Discount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase2MobileParityTest extends TestCase
{
    use PosFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_mobile_shift_open_summary_and_close_reconcile_cash(): void
    {
        $token = $this->tokenFor($this->cashier);
        $product = $this->product('Nasi Goreng Special');

        $this->api('GET', '/shift/summary', $token)
            ->assertOk()
            ->assertJsonPath('data', null);

        $opened = $this->api('POST', '/shift/open', $token, [
            'opening_cash' => 150000,
            'notes' => 'Modal awal mobile',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.opening_cash', 150000);

        $shiftId = $opened->json('data.id');

        // Duplicate open must fail with 422
        $this->api('POST', '/shift/open', $token, ['opening_cash' => 50000])
            ->assertUnprocessable();

        // Checkout split payment: 25,000 cash + 25,000 qris = 50,000 total
        $this->api('POST', '/orders/checkout', $token, [
            'idempotency_key' => 'p2-split-001',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'order_type' => 'takeaway',
            'payments' => [
                ['payment_method' => 'cash', 'amount' => 25000],
                ['payment_method' => 'qris', 'amount' => 25000],
            ],
        ])->assertCreated();

        $this->api('GET', '/shift/summary', $token)
            ->assertOk()
            ->assertJsonPath('data.id', $shiftId)
            ->assertJsonPath('data.opening_cash', 150000)
            ->assertJsonPath('data.total_sales', 50000)
            ->assertJsonPath('data.total_transactions', 1)
            ->assertJsonPath('data.cash_sales', 25000)
            ->assertJsonPath('data.non_cash_sales', 25000)
            ->assertJsonPath('data.expected_cash', 175000)
            ->assertJsonPath('data.payments_by_method.cash', 25000)
            ->assertJsonPath('data.payments_by_method.qris', 25000);

        $this->api('POST', '/shift/close', $token, [
            'closing_cash' => 170000,
            'notes' => 'Selisih -5000',
        ])->assertOk()
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.expected_cash', 175000)
            ->assertJsonPath('data.closing_cash', 170000)
            ->assertJsonPath('data.cash_difference', -5000)
            ->assertJsonPath('data.total_sales', 50000);

        // No open shift left -> close must fail
        $this->api('POST', '/shift/close', $token, ['closing_cash' => 0])
            ->assertUnprocessable();
    }

    public function test_mobile_discounts_list_and_voucher_validation_are_store_scoped(): void
    {
        $token = $this->tokenFor($this->cashier);

        Discount::create([
            'store_id' => $this->store->id,
            'name' => 'Promo Harian 10%',
            'code' => 'HEMAT10',
            'type' => 'percentage',
            'value' => 10,
            'min_order' => 40000,
            'max_discount' => 15000,
            'is_active' => true,
        ]);

        Discount::create([
            'store_id' => $this->store->id,
            'name' => 'Expired Promo',
            'code' => 'LAMA',
            'type' => 'fixed',
            'value' => 5000,
            'end_date' => now()->subDay(),
            'is_active' => true,
        ]);

        $otherStore = Store::create(['name' => 'Toko Sebelah', 'slug' => 'toko-sebelah', 'settings' => Store::defaultSettings()]);
        Discount::create([
            'store_id' => $otherStore->id,
            'name' => 'Promo Asing',
            'code' => 'ASING50',
            'type' => 'fixed',
            'value' => 50000,
            'is_active' => true,
        ]);

        $list = $this->api('GET', '/discounts', $token)->assertOk();
        $list->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'HEMAT10')
            ->assertJsonPath('data.0.min_order_amount', 40000);

        $this->api('POST', '/discounts/validate', $token, [
            'code' => 'hemat10',
            'subtotal' => 50000,
        ])->assertOk()
            ->assertJsonPath('data.code', 'HEMAT10')
            ->assertJsonPath('data.discount_amount', 5000);

        $this->api('POST', '/discounts/validate', $token, [
            'code' => 'HEMAT10',
            'subtotal' => 20000,
        ])->assertUnprocessable();

        $this->api('POST', '/discounts/validate', $token, [
            'code' => 'ASING50',
            'subtotal' => 100000,
        ])->assertUnprocessable();
    }

    public function test_mobile_customers_search_create_and_checkout_with_voucher_and_loyalty(): void
    {
        $token = $this->tokenFor($this->cashier);
        $this->openShift($this->cashier);

        $this->store->update([
            'settings' => array_merge($this->store->settings, [
                'loyalty_point_value' => 100,
                'loyalty_idr_per_point' => 1000,
            ]),
        ]);

        $product = $this->product('Nasi Goreng Special');
        $product->update(['barcode' => '8991234567890']);

        $otherStore = Store::create(['name' => 'Toko B', 'slug' => 'toko-b', 'settings' => Store::defaultSettings()]);
        Customer::create([
            'store_id' => $otherStore->id,
            'name' => 'Pelanggan Toko B',
            'phone' => '0811111111',
            'loyalty_points' => 500,
        ]);

        $created = $this->api('POST', '/customers', $token, [
            'name' => 'Siti Aminah',
            'phone' => '089988776655',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Siti Aminah')
            ->assertJsonPath('data.loyalty_points', 0);

        $customerId = $created->json('data.id');
        Customer::whereKey($customerId)->update(['loyalty_points' => 50]); // worth 50 * 100 = 5,000

        // Duplicate phone within same store must fail
        $this->api('POST', '/customers', $token, [
            'name' => 'Duplikat HP',
            'phone' => '089988776655',
        ])->assertUnprocessable()->assertJsonValidationErrors('phone');

        // Store-scoped search
        $this->api('GET', '/customers?search=Siti', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $customerId)
            ->assertJsonPath('data.0.loyalty_points', 50);

        $this->api('GET', '/customers?search=Toko%20B', $token)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Catalog exposes barcode + loyalty settings
        $products = $this->api('GET', '/products', $token)->assertOk()->json('data');
        $matched = collect($products)->firstWhere('id', $product->id);
        $this->assertSame('8991234567890', $matched['barcode']);

        $this->api('GET', '/store/settings', $token)
            ->assertOk()
            ->assertJsonPath('settings.loyalty_point_value', 100)
            ->assertJsonPath('settings.loyalty_idr_per_point', 1000);

        $discount = Discount::create([
            'store_id' => $this->store->id,
            'name' => 'Potongan 10rb',
            'code' => 'POT10K',
            'type' => 'fixed',
            'value' => 10000,
            'is_active' => true,
        ]);

        // Subtotal 50,000 - 10,000 voucher - 5,000 loyalty (50 pts * 100) = 35,000
        $this->api('POST', '/orders/checkout', $token, [
            'idempotency_key' => 'p2-full-parity-001',
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'order_type' => 'takeaway',
            'customer_id' => $customerId,
            'discount_id' => $discount->id,
            'loyalty_points' => 50,
            'notes' => 'Tidak pakai sambal',
            'payments' => [
                ['payment_method' => 'cash', 'amount' => 20000],
                ['payment_method' => 'qris', 'amount' => 15000],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.subtotal', 50000)
            ->assertJsonPath('data.discount_amount', 10000)
            ->assertJsonPath('data.loyalty_discount', 5000)
            ->assertJsonPath('data.loyalty_points_used', 50)
            ->assertJsonPath('data.total', 35000)
            ->assertJsonPath('data.notes', 'Tidak pakai sambal')
            ->assertJsonPath('data.customer.id', $customerId);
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
