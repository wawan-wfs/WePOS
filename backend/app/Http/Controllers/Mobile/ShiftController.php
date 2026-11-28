<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Shift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController
{
    /**
     * The operator's open shift, with live totals so the app can gate checkout.
     * Opening and closing shifts stays on the web.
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
}
