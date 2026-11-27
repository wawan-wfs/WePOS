<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shift;
use App\Support\Period;
use App\Services\PaymentReconciliation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InsightsController
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('view_reports', 'web'), 403);
        $request->validate(['period' => ['sometimes', 'in:today,yesterday,7days,30days']]);
        // Do not let the generic Period helper accept unbounded custom dates.
        abort_if($request->hasAny(['from', 'to']), 422);
        $period = Period::fromRequest($request);
        $orders = Order::where('store_id', $user->store_id)->revenue()
            ->whereBetween('created_at', [$period->start, $period->end]);
        $summary = (clone $orders)->selectRaw('COUNT(*) as transactions, COALESCE(SUM(total), 0) as revenue')->first();
        $payments = Payment::whereIn('order_id', (clone $orders)->select('id'))
            ->select('payment_method', DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')->orderBy('payment_method')->get()
            ->map(fn ($p) => ['method' => $p->payment_method, 'total' => (float) $p->total]);

        return $this->json([
            'period' => $period->key,
            'from' => $period->start->toISOString(),
            'to' => $period->end->toISOString(),
            'timezone' => config('app.timezone'),
            'currency' => $user->store->currency,
            'revenue' => (float) $summary->revenue,
            'transactions' => (int) $summary->transactions,
            'average_order' => $summary->transactions ? round((float) $summary->revenue / (int) $summary->transactions, 2) : 0,
            'payments' => $payments,
            'open_shifts' => Shift::where('store_id', $user->store_id)->open()->count(),
            'as_of' => now()->toISOString(),
        ]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('view_inventory', 'web'), 403);
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', 'in:all,low,out'],
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $tracked = Product::where('store_id', $user->store_id)->active()->where('track_stock', true);
        $query = clone $tracked;
        if (($input['status'] ?? 'all') === 'low') {
            $query->where('stock_quantity', '>', 0)->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
        } elseif (($input['status'] ?? 'all') === 'out') {
            $query->where('stock_quantity', '<=', 0);
        }
        if (!empty($input['q'])) {
            $query->search($input['q']);
        }
        $page = $query->orderBy('stock_quantity')->orderBy('id')->paginate(50, ['*'], 'page', (int) ($input['page'] ?? 1));

        return $this->json([
            'summary' => [
                'tracked' => (clone $tracked)->count(),
                'out' => (clone $tracked)->where('stock_quantity', '<=', 0)->count(),
                'low' => (clone $tracked)->where('stock_quantity', '>', 0)->whereColumn('stock_quantity', '<=', 'low_stock_threshold')->count(),
            ],
            'data' => $page->getCollection()->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku,
                'stock' => (int) $p->stock_quantity, 'threshold' => (int) $p->low_stock_threshold, 'unit' => $p->unit,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'as_of' => now()->toISOString(),
        ]);
    }

    public function reconciliation(Request $request,PaymentReconciliation $service): JsonResponse
    {
        abort_unless($request->user()->checkPermissionTo('view_reports','web'),403);
        $request->validate(['period'=>['sometimes','in:today,yesterday,7days,30days']]);
        abort_if($request->hasAny(['from','to']),422);
        return $this->json($service->report($request->user(),Period::fromRequest($request)));
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
