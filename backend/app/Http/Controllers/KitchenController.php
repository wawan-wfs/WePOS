<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KitchenController extends Controller
{
    /**
     * Kitchen Display System
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        // Get pending and processing orders
        $orders = Order::where('store_id', $user->store_id)
            ->whereIn('status', ['pending', 'processing'])
            ->with([
                'items:id,order_id,name,quantity,notes',
                'customer:id,name',
            ])
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'order_type' => $order->order_type,
                    'table_number' => $order->table_number,
                    'customer_name' => $order->customer?->name,
                    'status' => $order->status,
                    'items' => $order->items,
                    'created_at' => $order->created_at,
                    'minutes_ago' => $order->created_at->diffInMinutes(now()),
                ];
            });

        // Get ready orders
        $readyOrders = Order::where('store_id', $user->store_id)
            ->where('status', 'ready')
            ->with(['customer:id,name'])
            ->orderBy('updated_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'table_number' => $order->table_number,
                    'customer_name' => $order->customer?->name,
                ];
            });

        return Inertia::render('Kitchen/Index', [
            'orders' => $orders,
            'readyOrders' => $readyOrders,
        ]);
    }

    /**
     * Update order status from kitchen
     */
    public function updateStatus(Request $request, Order $order)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:processing,ready,completed'],
        ]);

        $order->update([
            'status' => $validated['status'],
        ]);

        return back()->with('success', 'Status order diperbarui.');
    }

    /**
     * Mark single item as done
     */
    public function markItemDone(Request $request, Order $order, int $itemId)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        $item = $order->items()->find($itemId);
        if ($item) {
            $item->update(['kitchen_status' => 'done']);
        }

        // Check if all items are done
        $allDone = $order->items()->where('kitchen_status', '!=', 'done')->count() === 0;
        if ($allDone) {
            $order->update(['status' => 'ready']);
        }

        return back()->with('success', 'Item selesai diproses.');
    }
}
