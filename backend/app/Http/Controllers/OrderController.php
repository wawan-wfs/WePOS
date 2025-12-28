<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    /**
     * Display a listing of orders
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = Order::where('store_id', $user->store_id)
            ->with(['customer:id,name', 'user:id,name', 'items']);

        // Filter by status
        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        // Filter by payment status
        if ($paymentStatus = $request->get('payment_status')) {
            $query->where('payment_status', $paymentStatus);
        }

        // Filter by date
        if ($date = $request->get('date')) {
            $query->whereDate('created_at', $date);
        }

        // Search
        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        $orders = $query->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'filters' => [
                'status' => $request->get('status', ''),
                'payment_status' => $request->get('payment_status', ''),
                'date' => $request->get('date', ''),
                'search' => $request->get('search', ''),
            ],
        ]);
    }

    /**
     * Display the specified order
     */
    public function show(Request $request, Order $order): Response
    {
        $user = $request->user();

        if ($order->store_id !== $user->store_id) {
            abort(403);
        }

        $order->load([
            'customer',
            'user:id,name',
            'items.product:id,name,image',
            'items.modifiers',
            'payments.user:id,name',
        ]);

        return Inertia::render('Orders/Show', [
            'order' => $order,
        ]);
    }
}
