<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        // Orders waiting for / being prepared by the kitchen
        $orders = Order::where('store_id', $user->store_id)
            ->whereIn('status', ['pending', 'processing'])
            ->with([
                'items:id,order_id,name,quantity,notes,kitchen_status,kitchen_station',
                'items.modifiers:id,order_item_id,name',
                'customer:id,name',
            ])
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'order_type' => $order->order_type,
                'table_number' => $order->table_number,
                'customer_name' => $order->customer?->name,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'notes' => $order->notes,
                'items' => $order->items,
                'created_at' => $order->created_at,
                'minutes_ago' => (int) $order->created_at->diffInMinutes(now()),
            ]);

        // Ready for pickup / serving
        $readyOrders = Order::where('store_id', $user->store_id)
            ->where('status', 'ready')
            ->with(['customer:id,name'])
            ->orderBy('updated_at', 'desc')
            ->limit(12)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'order_type' => $order->order_type,
                'table_number' => $order->table_number,
                'customer_name' => $order->customer?->name,
                'payment_status' => $order->payment_status,
            ]);

        return Inertia::render('Kitchen/Index', [
            'orders' => $orders,
            'readyOrders' => $readyOrders,
            'slaMinutes' => (int) ($user->store?->settings['kds_sla_minutes'] ?? 15),
        ]);
    }

    /**
     * Update order status from kitchen: processing → ready → completed
     */
    public function updateStatus(Request $request, Order $order)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        if (in_array($order->status, ['completed', 'cancelled'], true)) {
            return back()->with('error', 'Order ini sudah '.($order->status === 'completed' ? 'selesai' : 'dibatalkan').'.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:processing,ready,completed'],
        ]);

        $error = DB::transaction(function () use ($order, $validated) {
            $locked = Order::lockForUpdate()->findOrFail($order->id);

            if (in_array($locked->status, ['cancelled', 'completed'], true)) {
                return 'Order ini sudah '.($locked->status === 'completed' ? 'selesai' : 'dibatalkan').'.';
            }

            switch ($validated['status']) {
                case 'processing':
                    $locked->update(['status' => 'processing']);
                    $locked->items()->where('kitchen_status', 'pending')->update(['kitchen_status' => 'preparing']);
                    break;

                case 'ready':
                    $locked->update(['status' => 'ready']);
                    $locked->items()->update(['kitchen_status' => 'done']);
                    break;

                case 'completed':
                    if ($locked->payment_status !== 'paid') {
                        return 'Order belum dibayar, tidak bisa diselesaikan.';
                    }
                    $locked->items()->update(['kitchen_status' => 'done']);
                    $locked->complete(); // finalises the order + credits the customer
                    break;
            }

            return null;
        });

        if ($error !== null) {
            return back()->with('error', $error);
        }

        return back()->with('success', "Order {$order->order_number} diperbarui.");
    }

    /**
     * Mark a single item as done; when every item is done the order becomes "ready".
     */
    public function markItemDone(Request $request, Order $order, int $itemId)
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        if (in_array($order->status, ['completed', 'cancelled'], true)) {
            return back()->with('error', 'Order ini sudah '.($order->status === 'completed' ? 'selesai' : 'dibatalkan').'.');
        }

        /** @var OrderItem|null $item */
        $item = $order->items()->find($itemId);
        if (!$item) {
            return back()->with('error', 'Item tidak ditemukan.');
        }

        $item->update(['kitchen_status' => $item->kitchen_status === 'done' ? 'preparing' : 'done']);

        if ($order->status === 'pending') {
            $order->update(['status' => 'processing']);
        }

        $allDone = $order->items()->where('kitchen_status', '!=', 'done')->doesntExist();
        if ($allDone && in_array($order->status, ['pending', 'processing'], true)) {
            $order->update(['status' => 'ready']);

            return back()->with('success', "Order {$order->order_number} siap diantar.");
        }

        return back();
    }
}
