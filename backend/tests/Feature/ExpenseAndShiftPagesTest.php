<?php

namespace Tests\Feature;

use App\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;

class ExpenseAndShiftPagesTest extends TestCase
{
    use PosFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
    }

    private function expense(string $date, float $amount, string $category = 'Operasional'): Expense
    {
        return Expense::create([
            'store_id' => $this->store->id,
            'user_id' => $this->owner->id,
            'description' => 'Test '.$date,
            'category' => $category,
            'amount' => $amount,
            'date' => $date,
        ]);
    }

    public function test_expenses_dated_today_count_in_the_month_total_and_breakdown(): void
    {
        $this->expense(today()->toDateString(), 100000, 'Bahan Baku');
        $this->expense(today()->startOfMonth()->toDateString(), 50000, 'Gaji');

        $this->actingAs($this->owner)->get('/expenses')->assertOk()->assertInertia(
            fn (Assert $p) => $p->component('Expenses/Index')
                ->where('stats.total_today', 100000)
                ->where('stats.total_month', 150000)
                ->where('stats.count_month', 2)
                ->has('breakdown', 2)
                ->has('daily', 14)
        );
    }

    public function test_report_expense_total_includes_the_last_day_of_the_range(): void
    {
        $this->expense(today()->toDateString(), 75000);

        $this->actingAs($this->owner)->get('/reports?period=today')->assertOk()->assertInertia(
            fn (Assert $p) => $p->component('Reports/Index')->where('stats.expenses', 75000)
        );
    }

    public function test_shift_list_shows_live_sales_for_open_shifts(): void
    {
        $this->openShift($this->cashier, 100000);
        $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'), 2)], [], 'cash', 20000);

        $this->actingAs($this->owner)->get('/shifts')->assertOk()->assertInertia(
            fn (Assert $p) => $p->component('Shifts/Index')
                ->where('shifts.data.0.status', 'open')
                ->where('shifts.data.0.total_sales', '10000.00')
                ->where('shifts.data.0.total_transactions', 1)
        );
    }

    public function test_shift_detail_returns_live_cash_reconciliation(): void
    {
        $shift = $this->openShift($this->cashier, 100000);
        $this->sale($this->cashier, [$this->line($this->product('Es Teh Manis'), 2)], [], 'cash', 20000);

        $this->actingAs($this->owner)->get("/shifts/{$shift->id}")->assertOk()->assertInertia(
            fn (Assert $p) => $p->component('Shifts/Show')
                ->where('stats.cash_sales', 10000)
                ->where('stats.expected_cash', 110000)
                ->has('orders', 1)
                ->missing('shift.orders')
        );
    }
}
