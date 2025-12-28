<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Store;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReceiptController extends Controller
{
    /**
     * Show print-friendly receipt
     */
    public function show(Request $request, Order $order)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        $order->load([
            'items.modifiers',
            'payments',
            'customer:id,name,phone',
            'user:id,name',
        ]);

        $store = Store::find($user->store_id);

        return Inertia::render('Receipt/Print', [
            'order' => $order,
            'store' => $store,
        ]);
    }

    /**
     * Get receipt data as JSON (for thermal printer integration)
     */
    public function data(Request $request, Order $order)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        $order->load([
            'items',
            'payments',
            'customer:id,name,phone',
            'user:id,name',
        ]);

        $store = Store::find($user->store_id);

        return response()->json([
            'success' => true,
            'data' => [
                'store' => [
                    'name' => $store->name,
                    'address' => $store->address,
                    'phone' => $store->phone,
                    'receipt_header' => $store->receipt_header,
                    'receipt_footer' => $store->receipt_footer,
                ],
                'order' => [
                    'number' => $order->order_number,
                    'date' => $order->created_at->format('d/m/Y H:i'),
                    'cashier' => $order->user?->name,
                    'customer' => $order->customer?->name ?? 'Walk-in',
                    'type' => $order->order_type,
                    'table' => $order->table_number,
                ],
                'items' => $order->items->map(fn($item) => [
                    'name' => $item->name,
                    'qty' => $item->quantity,
                    'price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                    'notes' => $item->notes,
                ]),
                'totals' => [
                    'subtotal' => $order->subtotal,
                    'discount' => $order->discount_amount,
                    'tax' => $order->tax_amount,
                    'service' => $order->service_charge,
                    'total' => $order->total,
                ],
                'payment' => [
                    'method' => $order->payments->first()?->payment_method,
                    'paid' => $order->paid_amount,
                    'change' => $order->change_amount,
                ],
            ],
        ]);
    }
}
