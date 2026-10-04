<?php

namespace Tests\Feature;

use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class ShiftCashTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    public function test_open_shift_via_json_and_reject_a_second_one(): void
    {
        $this->actingAs($this->cashier)->postJson('/shifts/open', ['opening_cash' => 150000])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->actingAs($this->cashier)->postJson('/shifts/open', ['opening_cash' => 1])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_expected_cash_counts_cash_net_of_change_plus_cash_in_minus_cash_out(): void
    {
        $shift = $this->openShift($this->cashier, 100000);

        // 20.000 cash sale paid with 50.000 → drawer only keeps 20.000
        $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'), 4)], [], 'cash', 50000);
        // 25.000 by QRIS does not touch the drawer
        $this->sale($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], [], 'qris');

        $this->actingAs($this->cashier)->postJson('/shifts/cash-log', ['type' => 'cash_in', 'amount' => 10000, 'reason' => 'Tambah modal'])->assertOk();
        $this->actingAs($this->cashier)->postJson('/shifts/cash-log', ['type' => 'cash_out', 'amount' => 5000, 'reason' => 'Beli es batu'])->assertOk();

        $current = $this->actingAs($this->cashier)->getJson('/shifts/current')->assertOk();
        $this->assertEquals(20000, $current->json('stats.cash_sales'));
        $this->assertEquals(45000, $current->json('stats.total_sales'));
        // 100.000 + 20.000 + 10.000 − 5.000
        $this->assertEquals(125000, $current->json('stats.expected_cash'));

        $this->actingAs($this->cashier)->postJson('/shifts/close', ['closing_cash' => 120000])->assertOk();

        $shift->refresh();
        $this->assertSame('closed', $shift->status);
        $this->assertEquals(125000, $shift->expected_cash);
        $this->assertEquals(-5000, $shift->cash_difference);
        $this->assertEquals(45000, $shift->total_sales);
        $this->assertSame(2, $shift->total_transactions);

        // A cash difference raises a notification for the owner
        $this->assertDatabaseHas('notifications', ['type' => 'shift', 'title' => 'Selisih kas kurang']);
    }

    public function test_voided_sales_leave_the_drawer_calculation(): void
    {
        $shift = $this->openShift($this->cashier, 0);

        $orderId = $this->sale($this->cashier, [$this->line($this->product('Nasi Goreng Special'))]);
        $this->assertEquals(25000, $shift->calculateExpectedCash());

        $this->actingAs($this->manager)->postJson("/pos/orders/{$orderId}/refund", ['reason' => 'Batal'])->assertOk();

        $this->assertEquals(0, $shift->fresh()->calculateExpectedCash());
    }

    public function test_kitchen_orders_count_in_shift_sales_as_soon_as_they_are_paid(): void
    {
        $this->configureStore(['kitchen_display_enabled' => true]);
        $shift = $this->openShift($this->cashier);

        $this->sale($this->cashier, [$this->line($this->product('Nasi Goreng Special'))], ['order_type' => 'dine_in']);

        $stats = $this->actingAs($this->cashier)->getJson('/shifts/current')->json('stats');
        $this->assertEquals(25000, $stats['total_sales']);
        $this->assertSame(Shift::class, $shift::class);
    }

    public function test_shift_detail_page_renders_payment_breakdown(): void
    {
        $shift = $this->openShift($this->cashier);
        $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'))], [], 'qris');

        $this->actingAs($this->cashier)->get("/shifts/{$shift->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Shifts/Show')->where('stats.payment_breakdown.qris', 5000));
    }
}
