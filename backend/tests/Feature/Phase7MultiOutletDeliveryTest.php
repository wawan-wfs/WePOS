<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\StaffAttendance;
use App\Models\StockTransfer;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class Phase7MultiOutletDeliveryTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    private function mobileTokenFor(string $email): string
    {
        $res = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'password',
        ])->assertOk();

        return (string) $res->json('token');
    }

    public function test_delivery_channel_markup_override_commission_and_pnl_deduction(): void
    {
        $this->bootPos([
            'delivery_channels' => [
                'gofood' => ['enabled' => true, 'markup_pct' => 20, 'commission_pct' => 20],
                'grabfood' => ['enabled' => true, 'markup_pct' => 25, 'commission_pct' => 20],
                'shopeefood' => ['enabled' => true, 'markup_pct' => 20, 'commission_pct' => 20],
            ],
        ]);
        $this->openShift($this->cashier);

        $nasi = $this->product('Nasi Goreng Special'); // base 25.000
        $teh = $this->product('Es Teh Manis'); // base 5.000

        // Custom override for Es Teh Manis on GoFood (7.500 instead of +20% = 6.000)
        ProductChannelPrice::create([
            'store_id' => $this->store->id,
            'product_id' => $teh->id,
            'channel' => 'gofood',
            'price' => 7500,
            'is_active' => true,
        ]);

        // Nasi Goreng uses +20% markup => 30.000; Es Teh uses override => 7.500
        // Subtotal = 30.000 + 7.500 = 37.500; Commission 20% = 7.500
        $orderId = $this->sale(
            $this->cashier,
            [
                $this->line($nasi, 1),
                $this->line($teh, 1),
            ],
            [
                'order_type' => 'delivery',
                'sales_channel' => 'gofood',
            ]
        );

        $order = Order::findOrFail($orderId);
        $this->assertSame('gofood', $order->sales_channel);
        $this->assertSame(37500.0, (float) $order->subtotal);
        $this->assertSame(37500.0, (float) $order->total);
        $this->assertSame(7500.0, (float) $order->channel_commission);

        // Verify Report P&L deducts channel_commissions
        $this->actingAs($this->owner)->get('/reports?period=today')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Reports/Index')
                ->where('pnl.channel_commissions', 7500)
                ->where('pnl.net_profit', (int) round((float) $order->total - (float) $order->items->sum(fn ($i) => $i->cost_price * $i->quantity) - 7500))
                ->has('channelBreakdown', 1)
                ->where('channelBreakdown.0.channel', 'gofood')
                ->where('channelBreakdown.0.commission', 7500)
            );

        // Verify CSV P&L export includes channel commissions row
        $csv = $this->actingAs($this->owner)->get('/export/pnl?period=today');
        $csv->assertOk();
        $this->assertStringContainsString('Komisi Channel Delivery', $csv->streamedContent());
    }

    public function test_mobile_checkout_applies_sales_channel_and_returns_commission(): void
    {
        $this->bootPos([
            'delivery_channels' => [
                'grabfood' => ['enabled' => true, 'markup_pct' => 25, 'commission_pct' => 20],
            ],
        ]);
        $this->openShift($this->cashier);
        $token = $this->mobileTokenFor('cashier@wepos.test');

        $nasi = $this->product('Nasi Goreng Special'); // 25.000 -> +25% = 31.250

        $res = $this->withToken($token)->postJson('/api/v1/orders/checkout', [
            'idempotency_key' => 'phase7-grabfood-001',
            'order_type' => 'delivery',
            'sales_channel' => 'grabfood',
            'items' => [
                ['product_id' => $nasi->id, 'quantity' => 1],
            ],
            'payments' => [
                ['payment_method' => 'transfer', 'amount' => 31250],
            ],
        ])->assertCreated();

        $res->assertJsonPath('data.sales_channel', 'grabfood');
        $this->assertSame(31250.0, (float) $res->json('data.total'));
        $this->assertSame(6250.0, (float) $res->json('data.channel_commission'));
    }

    public function test_multi_outlet_create_switch_stock_transfer_and_consolidated_report(): void
    {
        $this->bootPos();
        $this->openShift($this->owner);

        $nasi = $this->product('Nasi Goreng Special');
        $initialStock = (int) $nasi->stock_quantity;

        // Cashier cannot create a new branch
        $this->actingAs($this->cashier)
            ->post('/stores', ['name' => 'Cabang Illegal'])
            ->assertForbidden();

        // Owner creates a second outlet
        $this->actingAs($this->owner)
            ->post('/stores', ['name' => 'Cabang Kemang', 'address' => 'Jl. Kemang 1'])
            ->assertRedirect();

        $branch = Store::where('name', 'Cabang Kemang')->firstOrFail();

        // Cashier cannot switch to unauthorized branch
        $this->actingAs($this->cashier)
            ->post('/stores/switch', ['store_id' => $branch->id])
            ->assertForbidden();

        // Owner creates stock transfer of 5 units from main store to Cabang Kemang
        $this->actingAs($this->owner)
            ->post('/stock-transfers', [
                'to_store_id' => $branch->id,
                'items' => [
                    ['product_id' => $nasi->id, 'quantity' => 5],
                ],
                'notes' => 'Pasokan awal cabang',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $nasi->refresh();
        $this->assertSame($initialStock - 5, (int) $nasi->stock_quantity);

        $transfer = StockTransfer::firstOrFail();
        $this->assertSame('in_transit', $transfer->status);

        // Origin store cannot receive its own outgoing transfer
        $this->actingAs($this->owner)
            ->post("/stock-transfers/{$transfer->id}/receive")
            ->assertForbidden();

        // Owner switches active outlet to Cabang Kemang
        $this->actingAs($this->owner)
            ->post('/stores/switch', ['store_id' => $branch->id])
            ->assertRedirect('/dashboard');

        $this->owner->refresh();
        $this->assertSame($branch->id, (int) $this->owner->store_id);

        // Receive stock in Cabang Kemang
        $this->actingAs($this->owner)
            ->post("/stock-transfers/{$transfer->id}/receive")
            ->assertRedirect()
            ->assertSessionHas('success');

        $transfer->refresh();
        $this->assertSame('received', $transfer->status);

        $destProduct = Product::withoutGlobalScope('store')
            ->where('store_id', $branch->id)
            ->where('sku', $nasi->sku)
            ->firstOrFail();
        $this->assertSame(5, (int) $destProduct->stock_quantity);

        // Duplicate receive is blocked cleanly with error flash and does not double-credit stock
        $this->actingAs($this->owner)
            ->post("/stock-transfers/{$transfer->id}/receive")
            ->assertSessionHas('error');
        $destProduct->refresh();
        $this->assertSame(5, (int) $destProduct->stock_quantity);

        // Consolidated report shows both accessible outlets
        $this->actingAs($this->owner)->get('/reports/consolidated?period=month')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Reports/Consolidated')
                ->has('outlets', 2)
            );
    }

    public function test_staff_pin_attendance_web_and_mobile_plus_commission(): void
    {
        $this->bootPos();
        $this->openShift($this->cashier);

        // Set 6-digit PIN + 5% commission rate for cashier
        $this->actingAs($this->owner)->post("/employees/{$this->cashier->id}/pin", ['pin' => '246810']);
        $this->actingAs($this->owner)->put("/employees/{$this->cashier->id}", [
            'name' => $this->cashier->name,
            'email' => $this->cashier->email,
            'role' => 'cashier',
            'commission_rate' => 5,
            'is_active' => true,
        ])->assertRedirect('/employees');

        // Cashier makes 100.000 in sales -> expected commission = 5.000
        $this->sale($this->cashier, [
            $this->line($this->product('Nasi Goreng Special'), 4),
        ]);

        // Invalid PIN rejected on web & mobile
        $this->actingAs($this->owner)
            ->postJson('/attendance/clock', ['pin' => '999999', 'mode' => 'in'])
            ->assertStatus(422);

        $token = $this->mobileTokenFor('cashier@wepos.test');
        $this->withToken($token)
            ->postJson('/api/v1/attendance/pin', ['pin' => '999999', 'mode' => 'in'])
            ->assertStatus(422);

        // Clock-in via Mobile API succeeds (201)
        $this->withToken($token)
            ->postJson('/api/v1/attendance/pin', ['pin' => '246810', 'mode' => 'in', 'notes' => 'Shift pagi'])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $this->cashier->id);

        // Duplicate clock-in rejected (422)
        $this->withToken($token)
            ->postJson('/api/v1/attendance/pin', ['pin' => '246810', 'mode' => 'in'])
            ->assertStatus(422);

        // Clock-out via Web succeeds (200 JSON)
        $this->actingAs($this->owner)
            ->postJson('/attendance/clock', ['pin' => '246810', 'mode' => 'out'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $attendance = StaffAttendance::where('user_id', $this->cashier->id)->firstOrFail();
        $this->assertNotNull($attendance->clock_out_at);

        // Verify Attendance & Commission page shows earned commission 5.000
        $this->actingAs($this->owner)->get('/attendance?period=today')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Attendance/Index')
                ->has('records', 1)
                ->where('commissions', function ($rows) {
                    $cashierRow = collect($rows)->firstWhere('user_id', $this->cashier->id);
                    return $cashierRow
                        && (float) $cashierRow['commission_rate'] === 5.0
                        && (float) $cashierRow['commission_earned'] === 5000.0;
                })
            );
    }
}
