<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Notification;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftController
{
    /**
     * The operator's open shift, with live totals so the app can gate checkout.
     */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();

        $shift = Shift::where('store_id', $user->store_id)
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->withSum(['orders as live_sales' => fn ($query) => $query->revenue()], 'total')
            ->withCount(['orders as live_transactions' => fn ($query) => $query->revenue()])
            ->latest('opened_at')
            ->first();

        return response()->json([
            'data' => [
                'shift' => $shift ? [
                    'id' => $shift->id,
                    'user_id' => $shift->user_id,
                    'opened_at' => $shift->opened_at?->toIso8601String(),
                    'status' => $shift->status,
                    'opening_cash' => (float) $shift->opening_cash,
                    'total_sales' => (float) ($shift->live_sales ?? 0),
                    'total_transactions' => (int) $shift->live_transactions,
                ] : null,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Open a shift for the authenticated cashier.
     */
    public function open(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $request->user();
        $store = $user->store;

        if (! $store || ! $store->is_active) {
            return response()->json([
                'message' => 'Toko tidak aktif.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        $shift = DB::transaction(function () use ($user, $validated) {
            User::lockForUpdate()->findOrFail($user->id);

            $existing = Shift::where('store_id', $user->store_id)
                ->where('user_id', $user->id)
                ->where('status', 'open')
                ->first();

            if ($existing) {
                return null;
            }

            return Shift::create([
                'store_id' => $user->store_id,
                'user_id' => $user->id,
                'device_id' => $validated['device_id'] ?? null,
                'opened_at' => now(),
                'opening_cash' => $validated['opening_cash'],
                'notes' => $validated['notes'] ?? null,
                'status' => 'open',
            ]);
        });

        if (! $shift) {
            return response()->json([
                'message' => 'Anda sudah memiliki shift yang aktif.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        ActivityLogger::log('shift', 'opened', "Membuka shift #{$shift->id} (mobile)", $shift, [
            'opening_cash' => (float) $shift->opening_cash,
        ], $user);

        return response()->json([
            'data' => $this->serializeShift($shift),
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Close the authenticated cashier's active shift and reconcile cash.
     */
    public function close(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'closing_cash' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();

        $shift = DB::transaction(function () use ($user, $validated) {
            $openShift = Shift::where('store_id', $user->store_id)
                ->where('user_id', $user->id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->latest('opened_at')
                ->first();

            if (! $openShift) {
                return null;
            }

            $openShift->close((float) $validated['closing_cash'], $validated['notes'] ?? null);

            return $openShift->fresh();
        });

        if (! $shift) {
            return response()->json([
                'message' => 'Tidak ada shift aktif untuk ditutup.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        ActivityLogger::log('shift', 'closed', "Menutup shift #{$shift->id} (mobile)", $shift, [
            'expected_cash' => (float) $shift->expected_cash,
            'closing_cash' => (float) $shift->closing_cash,
            'difference' => (float) $shift->cash_difference,
            'total_sales' => (float) $shift->total_sales,
        ], $user);

        if (! empty($shift->store?->settings['notifications']['shift_report'])) {
            Notification::create([
                'store_id' => $shift->store_id,
                'type' => 'shift',
                'title' => 'Shift ditutup',
                'message' => sprintf(
                    '%s menutup shift #%d • penjualan Rp %s • selisih kas Rp %s',
                    $user->name,
                    $shift->id,
                    number_format((float) $shift->total_sales, 0, ',', '.'),
                    number_format((float) $shift->cash_difference, 0, ',', '.')
                ),
                'action_url' => "/shifts/{$shift->id}",
            ]);
        }

        if (abs((float) $shift->cash_difference) >= 1) {
            $diff = (float) $shift->cash_difference;
            Notification::create([
                'store_id' => $shift->store_id,
                'type' => 'shift',
                'title' => $diff < 0 ? 'Selisih kas kurang' : 'Selisih kas lebih',
                'message' => sprintf(
                    'Shift #%d (%s) ditutup dengan selisih %sRp %s.',
                    $shift->id,
                    $user->name,
                    $diff < 0 ? '-' : '+',
                    number_format(abs($diff), 0, ',', '.')
                ),
                'action_url' => "/shifts/{$shift->id}",
            ]);
        }

        return response()->json([
            'data' => $this->serializeShift($shift),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Live cash drawer and payment-method summary for the current open shift.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        $shift = Shift::where('store_id', $user->store_id)
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();

        if (! $shift) {
            return response()->json([
                'data' => null,
            ])->header('Cache-Control', 'no-store, private');
        }

        $revenueIds = $shift->orders()->revenue()->select('id');
        $totalSales = (float) $shift->orders()->revenue()->sum('total');
        $totalTransactions = (int) $shift->orders()->revenue()->count();

        $paymentsByMethod = Payment::whereIn('order_id', $revenueIds)
            ->selectRaw('payment_method, COALESCE(SUM(amount), 0) as total')
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($amount) => (float) $amount)
            ->all();

        $cashSales = (float) ($paymentsByMethod['cash'] ?? 0);
        $nonCashSales = (float) collect($paymentsByMethod)
            ->except('cash')
            ->sum();
        $cashIn = (float) $shift->cashLogs()->where('type', 'cash_in')->sum('amount');
        $cashOut = (float) $shift->cashLogs()->where('type', 'cash_out')->sum('amount');
        $expectedCash = (float) $shift->opening_cash + $cashSales + $cashIn - $cashOut;
        $blindClose = (bool) ($user->store?->settings['blind_shift_close'] ?? false);

        return response()->json([
            'data' => [
                'id' => $shift->id,
                'user_id' => $shift->user_id,
                'opened_at' => $shift->opened_at?->toIso8601String(),
                'status' => $shift->status,
                'opening_cash' => (float) $shift->opening_cash,
                'total_sales' => $totalSales,
                'total_transactions' => $totalTransactions,
                'blind_close' => $blindClose,
                'cash_sales' => $blindClose ? null : $cashSales,
                'non_cash_sales' => $nonCashSales,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'expected_cash' => $blindClose ? null : $expectedCash,
                'payments_by_method' => $paymentsByMethod,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Record a manual cash-in or cash-out entry on the active mobile shift.
     */
    public function addCashLog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $shift = Shift::where('store_id', $user->store_id)
            ->where('user_id', $user->id)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();

        if (! $shift) {
            return response()->json([
                'message' => 'Tidak ada shift aktif untuk mencatat kas.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        $cashLog = $shift->addCashLog(
            $validated['type'],
            (float) $validated['amount'],
            $validated['reason'],
            $validated['notes'] ?? null
        );

        ActivityLogger::log(
            'shift',
            $validated['type'],
            ($validated['type'] === 'cash_in' ? 'Kas masuk (mobile)' : 'Kas keluar (mobile)') . ': ' . $validated['reason'],
            $shift,
            ['amount' => (float) $validated['amount']],
            $user
        );

        return response()->json([
            'data' => [
                'id' => $cashLog->id,
                'shift_id' => $cashLog->shift_id,
                'type' => $cashLog->type,
                'amount' => (float) $cashLog->amount,
                'reason' => $cashLog->reason,
                'notes' => $cashLog->notes,
                'created_at' => $cashLog->created_at?->toIso8601String(),
            ],
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeShift(Shift $shift): array
    {
        return [
            'id' => $shift->id,
            'user_id' => $shift->user_id,
            'opened_at' => $shift->opened_at?->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'status' => $shift->status,
            'opening_cash' => (float) $shift->opening_cash,
            'closing_cash' => $shift->closing_cash !== null ? (float) $shift->closing_cash : null,
            'expected_cash' => $shift->expected_cash !== null ? (float) $shift->expected_cash : null,
            'cash_difference' => $shift->cash_difference !== null ? (float) $shift->cash_difference : null,
            'total_sales' => (float) ($shift->total_sales ?? 0),
            'total_transactions' => (int) ($shift->total_transactions ?? 0),
            'notes' => $shift->notes,
        ];
    }
}
