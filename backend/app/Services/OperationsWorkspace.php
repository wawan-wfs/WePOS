<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Shift;
use App\Models\StockLedger;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class OperationsWorkspace
{
    public const PERMISSIONS = [
        'orders' => 'view_orders', 'refunds' => 'view_orders',
        'shifts' => 'manage_shifts', 'inventory' => 'view_inventory',
        'movements' => 'view_inventory', 'suppliers' => 'manage_inventory',
        'purchases' => 'manage_inventory', 'tables' => 'access_pos',
        'vouchers' => 'apply_discount', 'customers' => 'view_customers',
    ];

    public function modules(User $user): array
    {
        return array_keys(array_filter(self::PERMISSIONS, fn ($permission) =>
            $user->checkPermissionTo($permission, 'web')));
    }

    /** Bounded projections only; no contact details, costs, tokens or internal notes. */
    public function listing(User $user, string $module, array $input): array
    {
        abort_unless(isset(self::PERMISSIONS[$module]), 404);
        abort_unless(in_array($module, $this->modules($user), true), 403);
        $store = $user->store_id;
        $search = trim($input['q'] ?? '');
        $page = (int) ($input['page'] ?? 1);
        $query = match ($module) {
            'orders' => Order::where('store_id', $store),
            'refunds' => Order::where('store_id', $store)->where('payment_status', 'refunded'),
            'shifts' => Shift::where('store_id', $store)
                ->when(!$user->checkPermissionTo('view_all_shifts', 'web'), fn ($q) => $q->where('user_id', $user->id)),
            'inventory' => Product::where('store_id', $store)->active()->where('track_stock', true),
            'movements' => StockLedger::where('store_id', $store)
                ->whereHas('product', fn ($q) => $q->where('store_id', $store)),
            'suppliers' => Supplier::where('store_id', $store),
            'purchases' => PurchaseOrder::where('store_id', $store),
            'tables' => Table::where('store_id', $store)->active(),
            'vouchers' => Discount::where('store_id', $store)->active()->valid()
                ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit')),
            'customers' => Customer::where('store_id', $store),
        };
        if ($search !== '') {
            match ($module) {
                'orders', 'refunds' => $query->where('order_number', 'like', '%'.$search.'%'),
                'inventory' => $query->search($search),
                'purchases' => $query->where('po_number', 'like', '%'.$search.'%'),
                'movements' => $query->whereHas('product', fn ($q) => $q->where('store_id', $store)->where('name', 'like', '%'.$search.'%')),
                'shifts' => $query->where('status', $search),
                default => $query->where('name', 'like', '%'.$search.'%'),
            };
        }
        $result = $query->orderByDesc('id')->paginate(30, ['*'], 'page', $page);
        $rows = $result->getCollection()->map(fn ($row) => match ($module) {
            'orders', 'refunds' => ['id'=>$row->id, 'title'=>$row->order_number,
                'subtitle'=>$row->created_at->toISOString(), 'status'=>$row->payment_status,
                'value'=>$row->total, 'detail'=>$row->status],
            'shifts' => ['id'=>$row->id, 'title'=>'Shift #'.$row->id,
                'subtitle'=>$row->opened_at?->toISOString(), 'status'=>$row->status,
                'value'=>$row->status === 'closed' ? $row->total_sales : null, 'detail'=>'Kasir #'.$row->user_id],
            'inventory' => ['id'=>$row->id, 'title'=>$row->name, 'subtitle'=>$row->sku,
                'status'=>$row->stock_quantity <= 0 ? 'out' : ($row->stock_quantity <= $row->low_stock_threshold ? 'low' : 'ok'),
                'value'=>$row->stock_quantity, 'detail'=>$row->unit],
            'movements' => ['id'=>$row->id, 'title'=>'Produk #'.$row->product_id,
                'subtitle'=>$row->created_at->toISOString(), 'status'=>$row->type, 'value'=>$row->quantity,
                'detail'=>$row->quantity_before.' → '.$row->quantity_after],
            'suppliers' => ['id'=>$row->id, 'title'=>$row->name, 'subtitle'=>$row->code,
                'status'=>$row->status, 'value'=>$row->total_orders, 'detail'=>'Pesanan pembelian'],
            'purchases' => ['id'=>$row->id, 'title'=>$row->po_number, 'subtitle'=>$row->order_date?->toDateString(),
                'status'=>$row->status, 'value'=>$row->total, 'detail'=>'Supplier #'.$row->supplier_id],
            'tables' => ['id'=>$row->id, 'title'=>$row->name, 'subtitle'=>$row->zone,
                'status'=>$row->status, 'value'=>$row->capacity, 'detail'=>'Kapasitas'],
            'vouchers' => ['id'=>$row->id, 'title'=>$row->name, 'subtitle'=>$row->code,
                'status'=>$row->type, 'value'=>$row->value, 'detail'=>'Pratinjau; belum direservasi'],
            'customers' => ['id'=>$row->id, 'title'=>$row->name, 'subtitle'=>null,
                'status'=>$row->tier, 'value'=>$row->loyalty_points, 'detail'=>'Poin'],
        ])->values();
        return ['module'=>$module, 'data'=>$rows, 'meta'=>['current_page'=>$result->currentPage(),
            'last_page'=>$result->lastPage(), 'total'=>$result->total()],
            'currency'=>$user->store->currency, 'as_of'=>now()->toISOString()];
    }

    public function order(User $user, int $id): array
    {
        abort_unless($user->checkPermissionTo('view_orders', 'web'), 403);
        $order = Order::where('store_id', $user->store_id)->with(['items.modifiers','payments','refunds'])->findOrFail($id);
        return [
            'id'=>$order->id, 'number'=>$order->order_number, 'status'=>$order->status,
            'created_at'=>$order->created_at->toISOString(),
            'payment_status'=>$order->payment_status, 'total'=>$order->total,
            'subtotal'=>$order->subtotal, 'discount'=>$order->discount_amount, 'tax'=>$order->tax_amount,
            'service'=>$order->service_charge, 'currency'=>$user->store->currency,
            'items'=>$order->items->map(fn ($i)=>['name'=>$i->name,'quantity'=>$i->quantity,'subtotal'=>$i->subtotal,
                'modifiers'=>$i->modifiers->map(fn ($m)=>['name'=>$m->name,'price'=>$m->price])]),
            'payments'=>$order->payments->map(fn ($p)=>['method'=>$p->payment_method,'amount'=>$p->amount]),
            'refunds'=>$order->refunds->map(fn ($r)=>['status'=>$r->status,'amount'=>$r->amount]),
        ];
    }
}
