<?php

namespace App\Services;

use App\Models\CashDrawerLog;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Ingredient;
use App\Models\ModifierOption;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\ProductRecipe;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Shift;
use App\Models\Store;
use App\Models\Table;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * All order money/stock rules live here so POS, kitchen and future API clients agree.
 *
 *  price  → prices always come from the database (client-sent prices are ignored)
 *  total  → subtotal − discount, then service charge and tax on the discounted amount, rounded to whole rupiah
 *           (tax_inclusive: tax is extracted from the amount instead of added)
 *  stock  → checked when the order is created, deducted when it is PAID (restored on void/refund)
 */
class OrderService
{
    /**
     * Price a cart without persisting anything.
     *
     * @param  array<int, array<string, mixed>>  $items  [{product_id, variant_id?, quantity, discount_amount?, notes?, modifiers?:[{modifier_option_id}]}]
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, discount_amount: float, loyalty_discount: float, loyalty_points_used: int, tax_amount: float, service_charge: float, total: float, discount: ?Discount, sales_channel: ?string, channel_commission: float}
     */
    public function price(Store $store, array $items, ?int $discountId = null, float $manualDiscount = 0.0, int $loyaltyPoints = 0, ?Customer $customer = null, bool $allowItemDiscount = false, ?string $salesChannel = null): array
    {
        if (empty($items)) {
            throw new OrderException('Keranjang masih kosong.');
        }

        $channel = in_array($salesChannel, ['gofood', 'grabfood', 'shopeefood'], true) ? $salesChannel : null;
        $channelCfg = $channel ? ($store->settings['delivery_channels'][$channel] ?? ['markup_pct' => 0, 'commission_pct' => 0]) : null;

        ['lines' => $lines, 'subtotal' => $subtotal] = $this->resolveCartLines($store, $items, $channel, $channelCfg, $allowItemDiscount);
        ['discount' => $discount, 'discount_amount' => $discountAmount] = $this->resolveCartDiscount($store, $lines, $subtotal, $discountId, $manualDiscount);

        $settings = $store->settings;
        $afterDiscount = $subtotal - $discountAmount;

        // Loyalty points are worth real money: every point is `loyalty_point_value` rupiah off the bill.
        // Only the points that actually buy something are consumed (never pay points for nothing).
        $loyaltyDiscount = 0.0;
        $loyaltyPointsUsed = 0;
        if ($loyaltyPoints > 0) {
            if (!$customer) {
                throw new OrderException('Pilih pelanggan terlebih dahulu untuk menukar poin.');
            }
            $pointValue = (int) ($settings['loyalty_point_value'] ?? 1);
            if ($pointValue <= 0) {
                throw new OrderException('Penukaran poin tidak aktif untuk toko ini.');
            }
            if ($loyaltyPoints > (int) $customer->loyalty_points) {
                throw new OrderException("Poin {$customer->name} tidak mencukupi (tersedia: {$customer->loyalty_points}).");
            }
            $loyaltyPointsUsed = min($loyaltyPoints, (int) floor($afterDiscount / $pointValue));
            $loyaltyDiscount = min($loyaltyPointsUsed * $pointValue, $afterDiscount);
            $afterDiscount = max(0.0, $afterDiscount - $loyaltyDiscount);
        }

        $serviceCharge = 0.0;
        if ($settings['service_charge_enabled'] ?? false) {
            $pct = (float) ($settings['service_charge_percentage'] ?? ($store->service_charge ?? 0));
            $serviceCharge = round($afterDiscount * ($pct / 100));
        }

        // Tax is either added on top (exclusive, default) or already part of the shelf prices (inclusive).
        // Restaurant PB1 standard can apply tax on subtotal + service charge when enabled.
        $tax = 0.0;
        $taxRate = (float) ($store->tax_rate ?? 0);
        $taxInclusive = (bool) ($settings['tax_inclusive'] ?? false);
        $taxBase = ($settings['tax_on_service_charge'] ?? false)
            ? ($afterDiscount + $serviceCharge)
            : $afterDiscount;
        if (($settings['tax_enabled'] ?? false) && $taxRate > 0) {
            $tax = $taxInclusive
                ? round($taxBase - $taxBase / (1 + $taxRate / 100))
                : round($taxBase * ($taxRate / 100));
        }

        $rawTotal = round($afterDiscount + ($taxInclusive ? 0 : $tax) + $serviceCharge);
        $rounding = (int) ($settings['cash_rounding'] ?? 0);
        $total = in_array($rounding, [100, 500], true)
            ? round($rawTotal / $rounding) * $rounding
            : $rawTotal;

        $commissionPct = $channel ? (float) ($channelCfg['commission_pct'] ?? 0) : 0.0;
        $channelCommission = $channel && $commissionPct > 0
            ? round(max(0.0, $subtotal - $discountAmount) * ($commissionPct / 100))
            : 0.0;

        return [
            'lines' => $lines,
            'subtotal' => round($subtotal),
            'discount_amount' => $discountAmount,
            'loyalty_discount' => (float) $loyaltyDiscount,
            'loyalty_points_used' => $loyaltyPointsUsed,
            'tax_amount' => $tax,
            'service_charge' => $serviceCharge,
            'channel_commission' => $channelCommission,
            'sales_channel' => $channel,
            'total' => $total,
            'discount' => $discount,
        ];
    }

    /**
     * Stock needed per product across all cart lines (the same product may appear on several
     * lines with different modifiers) vs. what is on the shelf.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function assertStock(array $lines, bool $lock = false): void
    {
        $needed = [];
        $neededVariants = [];
        foreach ($lines as $line) {
            $needed[$line['product']->id] = ($needed[$line['product']->id] ?? 0) + $line['quantity'];
            if (!empty($line['variant_id'])) {
                $neededVariants[(int) $line['variant_id']] = ($neededVariants[(int) $line['variant_id']] ?? 0) + $line['quantity'];
            }
        }

        $errors = [];
        $productFlags = [];
        foreach ($needed as $productId => $qty) {
            $query = Product::query();
            if ($lock) {
                $query->lockForUpdate();
            }
            $product = $query->find($productId);
            if ($product) {
                $productFlags[$product->id] = (bool) $product->track_stock;
                if ($product->track_stock && $product->stock_quantity < $qty) {
                    $errors[] = "Stok {$product->name} tidak mencukupi (tersedia: {$product->stock_quantity}, diminta: {$qty})";
                }
            }
        }

        foreach ($neededVariants as $variantId => $qty) {
            $vQuery = ProductVariant::query();
            if ($lock) {
                $vQuery->lockForUpdate();
            }
            $variant = $vQuery->find($variantId);
            if ($variant && ($productFlags[$variant->product_id] ?? false) && $variant->stock_quantity < $qty) {
                $errors[] = "Stok varian {$variant->name} tidak mencukupi (tersedia: {$variant->stock_quantity}, diminta: {$qty})";
            }
        }

        // Check ingredient stock for lines backed by BOM recipes
        $neededIngredients = $this->ingredientQuantitiesForLines($lines);
        foreach ($neededIngredients as $ingredientId => $requiredQty) {
            $iQuery = Ingredient::query();
            if ($lock) {
                $iQuery->lockForUpdate();
            }
            $ingredient = $iQuery->find($ingredientId);
            if ($ingredient && $ingredient->is_active && (float) $ingredient->stock_quantity + 0.0005 < $requiredQty) {
                $avail = rtrim(rtrim(number_format((float) $ingredient->stock_quantity, 3, '.', ''), '0'), '.');
                $req = rtrim(rtrim(number_format($requiredQty, 3, '.', ''), '0'), '.');
                $errors[] = "Bahan {$ingredient->name} tidak mencukupi (tersedia: {$avail} {$ingredient->unit}, butuh: {$req} {$ingredient->unit})";
            }
        }

        if ($errors) {
            throw new OrderException(implode('. ', $errors), 422, ['stock' => $errors]);
        }
    }

    /**
     * Create an unpaid order. Idempotent per `idempotency_key`.
     */
    public function create(User $user, Shift $shift, array $data): Order
    {
        $store = $user->store;

        if (!empty($data['idempotency_key'])) {
            $existing = Order::where('store_id', $store->id)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing->load('items.modifiers');
            }
        }

        $canDiscount = $user->can('apply_discount');
        $manual = 0.0;
        if (empty($data['discount_id']) && !empty($data['discount_amount']) && $canDiscount) {
            $manual = (float) $data['discount_amount'];
        }

        $salesChannel = ($data['order_type'] ?? '') === 'delivery' && !empty($data['sales_channel'])
            ? (string) $data['sales_channel']
            : null;

        $priced = $this->price(
            $store,
            $data['items'],
            $data['discount_id'] ?? null,
            $manual,
            (int) ($data['loyalty_points'] ?? 0),
            $this->customerForOrder($store, $data['customer_id'] ?? null),
            $canDiscount,
            $salesChannel
        );
        $this->assertStock($priced['lines']);

        return DB::transaction(function () use ($user, $store, $shift, $data, $priced) {
            // Points are taken when the order is created so the same points can't be spent twice;
            // cancel/refund gives the unearned ones back.
            if ($priced['loyalty_points_used'] > 0) {
                $customer = Customer::lockForUpdate()->find($data['customer_id']);
                if (!$customer || (int) $customer->loyalty_points < $priced['loyalty_points_used']) {
                    throw new OrderException('Poin pelanggan tidak mencukupi.');
                }
                $customer->decrement('loyalty_points', $priced['loyalty_points_used']);
            }

            $lockedDiscount = null;
            if ($priced['discount']) {
                $lockedDiscount = Discount::where('store_id', $store->id)->lockForUpdate()->find($priced['discount']->id);
                if (!$lockedDiscount) {
                    throw new OrderException('Voucher tidak ditemukan.');
                }
                if ($reason = $lockedDiscount->invalidReason($priced['subtotal'])) {
                    throw new OrderException($reason);
                }
            }

            $table = null;
            if ($data['order_type'] === 'dine_in' && !empty($data['table_number'])) {
                $table = Table::where('store_id', $store->id)
                    ->where('name', $data['table_number'])
                    ->first();
            }

            $order = Order::create([
                'store_id' => $store->id,
                'shift_id' => $shift->id,
                'user_id' => $user->id,
                'customer_id' => $data['customer_id'] ?? null,
                'discount_id' => $lockedDiscount?->id,
                'order_number' => $store->generateOrderNumber(),
                'order_type' => $data['order_type'],
                'sales_channel' => $priced['sales_channel'],
                'table_number' => $data['order_type'] === 'dine_in' ? ($data['table_number'] ?? null) : null,
                'table_id' => $table?->id,
                'status' => 'pending',
                'payment_status' => 'unpaid',
                'subtotal' => $priced['subtotal'],
                'discount_amount' => $priced['discount_amount'],
                'loyalty_discount' => $priced['loyalty_discount'],
                'loyalty_points_used' => $priced['loyalty_points_used'],
                'tax_amount' => $priced['tax_amount'],
                'service_charge' => $priced['service_charge'],
                'channel_commission' => $priced['channel_commission'],
                'total' => $priced['total'],
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ]);

            foreach ($priced['lines'] as $line) {
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product']->id,
                    'variant_id' => $line['variant_id'],
                    'name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'cost_price' => $line['cost_price'] ?? 0,
                    'discount_amount' => $line['discount_amount'],
                    'tax_amount' => 0,
                    'subtotal' => $line['subtotal'],
                    'notes' => $line['notes'],
                    'kitchen_status' => 'pending',
                    'kitchen_station' => $line['product']->kitchen_station ?? 'kitchen',
                ]);

                foreach ($line['modifiers'] as $modifier) {
                    OrderItemModifier::create([
                        'order_item_id' => $orderItem->id,
                        'modifier_option_id' => $modifier['modifier_option_id'],
                        'name' => $modifier['name'],
                        'price' => $modifier['price'],
                    ]);
                }
            }

            $lockedDiscount?->increment('usage_count');

            ActivityLogger::log('order', 'created', "Membuat order {$order->order_number}", $order, [
                'total' => (float) $order->total,
                'items' => count($priced['lines']),
            ], $user);

            return $order->load('items.modifiers');
        });
    }

    /**
     * Take payment. `payments` = [{payment_method, amount, reference?, notes?}].
     *
     * Cash is the only method that may exceed the bill (the excess is change). Cash rows are stored
     * net of change in `amount` (so shift cash & reports are right) with the handed-over sum in
     * `tendered_amount`.
     */
    public function pay(Order $order, User $user, array $payments): Order
    {
        return DB::transaction(function () use ($order, $user, $payments) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->payment_status === 'paid') {
                throw new OrderException('Order sudah dibayar.');
            }
            if ($order->status === 'cancelled') {
                throw new OrderException('Order sudah dibatalkan.');
            }

            $total = max(0.0, (float) $order->total);
            $cashTendered = 0.0;
            $nonCash = 0.0;
            $cashRef = null;
            $cashNotes = null;
            $rows = [];

            foreach ($payments as $p) {
                $amount = (float) $p['amount'];
                if ($total > 0 && $amount <= 0) {
                    throw new OrderException('Jumlah pembayaran harus lebih dari 0.');
                }
                if ($amount < 0) {
                    throw new OrderException('Jumlah pembayaran tidak valid.');
                }
                if ($p['payment_method'] === 'cash') {
                    $cashTendered += $amount;
                    $cashRef ??= $p['reference'] ?? null;
                    $cashNotes ??= $p['notes'] ?? null;
                } elseif ($amount > 0) {
                    $nonCash += $amount;
                    $rows[] = [
                        'payment_method' => $p['payment_method'],
                        'amount' => $amount,
                        'tendered_amount' => $amount,
                        'reference' => $p['reference'] ?? null,
                        'notes' => $p['notes'] ?? null,
                    ];
                }
            }

            if ($nonCash > $total + 0.5) {
                throw new OrderException('Pembayaran non-tunai melebihi total tagihan.');
            }

            $cashDue = max(0.0, $total - $nonCash);
            if ($cashDue > 0 && $cashTendered + 0.5 < $cashDue) {
                $short = number_format($cashDue - $cashTendered, 0, ',', '.');
                throw new OrderException("Pembayaran kurang Rp {$short}.");
            }

            if ($cashDue > 0) {
                $rows[] = [
                    'payment_method' => 'cash',
                    'amount' => $cashDue,
                    'tendered_amount' => $cashTendered,
                    'reference' => $cashRef,
                    'notes' => $cashNotes,
                ];
            }

            $change = $total <= 0 ? max(0.0, $cashTendered) : ($cashDue > 0 ? max(0.0, $cashTendered - $cashDue) : 0.0);

            foreach ($rows as $row) {
                Payment::create($row + ['order_id' => $order->id, 'user_id' => $user->id]);
            }

            $order->paid_amount = $total <= 0 ? $cashTendered : ($nonCash + ($cashDue > 0 ? $cashTendered : 0));
            $order->change_amount = $change;
            $order->payment_status = 'paid';
            $order->save();

            // Deduct stock now (re-checked under lock) — a paid order owns its stock.
            $order->load('items.product');
            $this->assertStock(
                $order->items->map(fn ($i) => [
                    'product' => $i->product,
                    'variant_id' => $i->variant_id,
                    'quantity' => $i->quantity,
                ])->filter(fn ($l) => $l['product'])->all(),
                lock: true
            );
            $this->deductStock($order, $user);

            $kitchenEnabled = (bool) ($order->store->settings['kitchen_display_enabled'] ?? false);
            if ($kitchenEnabled && in_array($order->order_type, ['dine_in', 'takeaway'], true)) {
                $order->status = 'processing';
                $order->save();
            } else {
                $order->complete();
            }

            ActivityLogger::log('order', 'paid', "Pembayaran order {$order->order_number}", $order, [
                'total' => $total,
                'methods' => collect($rows)->pluck('payment_method')->unique()->values()->all(),
                'change' => $change,
            ], $user);

            return $order->fresh(['items.modifiers', 'payments', 'customer']);
        });
    }

    /**
     * Append new items to an existing unpaid open bill and recalculate totals.
     *
     * @param  array<int, array<string, mixed>>  $newItems
     */
    public function addItems(Order $order, User $user, array $newItems): Order
    {
        return DB::transaction(function () use ($order, $user, $newItems) {
            $order = Order::lockForUpdate()->with(['items.product', 'store', 'discount'])->findOrFail($order->id);

            if ($order->payment_status !== 'unpaid' || !in_array($order->status, ['pending', 'processing', 'ready'], true)) {
                throw new OrderException('Item hanya dapat ditambahkan ke open bill yang belum dibayar.');
            }

            $store = $order->store;
            $pricedNew = $this->price($store, $newItems, null, 0.0, 0, null, $user->can('apply_discount'));

            // Validate cumulative stock (existing items + newly appended items)
            $combinedLines = $order->items
                ->filter(fn (OrderItem $i) => $i->product !== null)
                ->map(fn (OrderItem $i) => [
                    'product' => $i->product,
                    'variant_id' => $i->variant_id,
                    'quantity' => (int) $i->quantity,
                ])
                ->values()
                ->all();

            foreach ($pricedNew['lines'] as $line) {
                $combinedLines[] = [
                    'product' => $line['product'],
                    'variant_id' => $line['variant_id'],
                    'quantity' => $line['quantity'],
                ];
            }
            $this->assertStock($combinedLines);

            foreach ($pricedNew['lines'] as $line) {
                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product']->id,
                    'variant_id' => $line['variant_id'],
                    'name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'cost_price' => $line['cost_price'] ?? 0,
                    'discount_amount' => $line['discount_amount'],
                    'tax_amount' => 0,
                    'subtotal' => $line['subtotal'],
                    'notes' => $line['notes'],
                    'kitchen_status' => 'pending',
                    'kitchen_station' => $line['product']->kitchen_station ?? 'kitchen',
                ]);

                foreach ($line['modifiers'] as $modifier) {
                    OrderItemModifier::create([
                        'order_item_id' => $orderItem->id,
                        'modifier_option_id' => $modifier['modifier_option_id'],
                        'name' => $modifier['name'],
                        'price' => $modifier['price'],
                    ]);
                }
            }

            $order->load('items');
            $this->recalculateOrderTotals($order);

            ActivityLogger::log('order', 'items_added', "Menambah item ke order {$order->order_number}", $order, [
                'added_items' => count($pricedNew['lines']),
                'new_total' => (float) $order->total,
            ], $user);

            return $order->fresh(['items.modifiers', 'customer']);
        });
    }

    /**
     * Move an active dine-in order to another table and keep table occupancy in sync.
     */
    public function moveTable(Order $order, User $user, string $tableNumber): Order
    {
        return DB::transaction(function () use ($order, $user, $tableNumber) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if (in_array($order->status, ['cancelled', 'completed'], true)) {
                throw new OrderException('Order yang sudah selesai atau dibatalkan tidak bisa pindah meja.');
            }
            if ($order->order_type !== 'dine_in') {
                throw new OrderException('Hanya order dine-in yang dapat dipindahkan ke meja lain.');
            }

            $oldTableName = $order->table_number;
            $oldTableId = $order->table_id;

            $targetTable = Table::where('store_id', $order->store_id)
                ->where('name', $tableNumber)
                ->first();

            $order->table_number = $tableNumber;
            $order->table_id = $targetTable?->id;
            $order->save();

            if ($oldTableName && $oldTableName !== $tableNumber) {
                $stillBusy = Order::where('store_id', $order->store_id)
                    ->where('id', '!=', $order->id)
                    ->active()
                    ->where('table_number', $oldTableName)
                    ->exists();

                if (!$stillBusy) {
                    Table::where('store_id', $order->store_id)
                        ->when($oldTableId, fn ($q) => $q->whereKey($oldTableId), fn ($q) => $q->where('name', $oldTableName))
                        ->update(['status' => 'available']);
                }
            }

            if ($targetTable && $targetTable->status !== 'occupied') {
                $targetTable->occupy();
            }

            ActivityLogger::log('order', 'table_moved', "Memindahkan order {$order->order_number} ke {$tableNumber}", $order, [
                'from' => $oldTableName,
                'to' => $tableNumber,
            ], $user);

            return $order->fresh(['items.modifiers', 'customer']);
        });
    }

    /**
     * Split selected item quantities from an unpaid order into a new unpaid child order.
     *
     * @param  array<int, array{order_item_id: int, quantity: int}>  $selections
     * @return array{parent: Order, child: Order}
     */
    public function splitByItems(Order $order, User $user, Shift $shift, array $selections): array
    {
        return DB::transaction(function () use ($order, $user, $shift, $selections) {
            $order = Order::lockForUpdate()->with(['items.modifiers', 'store', 'discount'])->findOrFail($order->id);

            if ($order->payment_status !== 'unpaid' || in_array($order->status, ['cancelled', 'completed'], true)) {
                throw new OrderException('Hanya order yang belum dibayar yang dapat di-split.');
            }

            $itemsById = $order->items->keyBy('id');
            $moveByItem = [];

            foreach ($selections as $sel) {
                $itemId = (int) $sel['order_item_id'];
                $qty = (int) $sel['quantity'];
                $item = $itemsById->get($itemId);

                if (!$item) {
                    throw new OrderException('Salah satu item tidak ditemukan pada order ini.');
                }
                $newMoved = ($moveByItem[$itemId] ?? 0) + $qty;
                if ($qty <= 0 || $newMoved > (int) $item->quantity) {
                    throw new OrderException("Jumlah split untuk {$item->name} tidak valid.");
                }
                $moveByItem[$itemId] = $newMoved;
            }

            if (empty($moveByItem)) {
                throw new OrderException('Pilih minimal satu item untuk dipisahkan.');
            }

            $totalUnits = (int) $order->items->sum('quantity');
            $movedUnits = array_sum($moveByItem);
            if ($movedUnits >= $totalUnits) {
                throw new OrderException('Minimal 1 item harus tetap berada pada tagihan utama.');
            }

            $child = Order::create([
                'store_id' => $order->store_id,
                'shift_id' => $shift->id,
                'parent_order_id' => $order->id,
                'user_id' => $user->id,
                'customer_id' => $order->customer_id,
                'discount_id' => null,
                'order_number' => $order->store->generateOrderNumber(),
                'order_type' => $order->order_type,
                'table_number' => $order->table_number,
                'table_id' => $order->table_id,
                'status' => $order->status,
                'payment_status' => 'unpaid',
                'subtotal' => 0,
                'discount_amount' => 0,
                'loyalty_discount' => 0,
                'loyalty_points_used' => 0,
                'tax_amount' => 0,
                'service_charge' => 0,
                'total' => 0,
                'notes' => $order->notes ? "Split dari #{$order->order_number} · {$order->notes}" : "Split dari #{$order->order_number}",
            ]);

            foreach ($moveByItem as $itemId => $moveQty) {
                /** @var OrderItem $item */
                $item = $itemsById->get($itemId);
                $origQty = (int) $item->quantity;

                if ($moveQty === $origQty) {
                    $item->order_id = $child->id;
                    $item->save();
                    continue;
                }

                $remainingQty = $origQty - $moveQty;
                $unitEffective = $origQty > 0 ? ((float) $item->subtotal / $origQty) : (float) $item->unit_price;
                $movedDiscount = round(((float) $item->discount_amount / $origQty) * $moveQty, 2);
                $remainDiscount = round((float) $item->discount_amount - $movedDiscount, 2);

                $movedSubtotal = round($unitEffective * $moveQty);
                $remainSubtotal = max(0.0, round((float) $item->subtotal - $movedSubtotal));

                $item->fill([
                    'quantity' => $remainingQty,
                    'discount_amount' => $remainDiscount,
                    'subtotal' => $remainSubtotal,
                ])->save();

                $clonedItem = OrderItem::create([
                    'order_id' => $child->id,
                    'product_id' => $item->product_id,
                    'variant_id' => $item->variant_id,
                    'name' => $item->name,
                    'quantity' => $moveQty,
                    'unit_price' => $item->unit_price,
                    'cost_price' => $item->cost_price,
                    'discount_amount' => $movedDiscount,
                    'tax_amount' => 0,
                    'subtotal' => $movedSubtotal,
                    'notes' => $item->notes,
                    'kitchen_status' => $item->kitchen_status,
                    'kitchen_station' => $item->kitchen_station ?? 'kitchen',
                ]);

                foreach ($item->modifiers as $mod) {
                    OrderItemModifier::create([
                        'order_item_id' => $clonedItem->id,
                        'modifier_option_id' => $mod->modifier_option_id,
                        'name' => $mod->name,
                        'price' => $mod->price,
                    ]);
                }
            }

            $order->load('items');
            $child->load('items');
            $this->recalculateOrderTotals($order);
            $this->recalculateOrderTotals($child);

            ActivityLogger::log('order', 'split', "Split bill {$order->order_number} → {$child->order_number}", $order, [
                'child_order_id' => $child->id,
                'child_order_number' => $child->order_number,
                'parent_total' => (float) $order->total,
                'child_total' => (float) $child->total,
            ], $user);

            return [
                'parent' => $order->fresh(['items.modifiers', 'customer']),
                'child' => $child->fresh(['items.modifiers', 'customer']),
            ];
        });
    }

    /**
     * Cancel an order.
     *  - unpaid  → simply cancelled (voucher usage released)
     *  - paid but not yet served → void: stock is restored and the sale is marked refunded
     *  - completed → not allowed here (use refund())
     */
    public function cancel(Order $order, User $user, ?string $reason = null, ?User $approver = null): Order
    {
        return DB::transaction(function () use ($order, $user, $reason, $approver) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->status === 'cancelled') {
                throw new OrderException('Order sudah dibatalkan.');
            }
            if ($order->status === 'completed') {
                throw new OrderException('Order yang sudah selesai tidak bisa dibatalkan. Gunakan fitur refund.');
            }

            $wasPaid = $order->payment_status === 'paid';
            $authorized = $user->can('void_order') || ($approver && $approver->can('void_order'));
            if ($wasPaid && !$authorized) {
                throw new OrderException('Anda tidak memiliki izin untuk membatalkan order yang sudah dibayar.', 403);
            }

            if ($wasPaid) {
                $this->restoreStock($order, $user, 'Void');
                Refund::create([
                    'order_id' => $order->id,
                    'user_id' => $user->id,
                    'approved_by' => ($approver ?? $user)->id,
                    'amount' => $order->total,
                    'reason' => $reason ?: 'Void order',
                    'status' => 'approved',
                    'approved_at' => now(),
                ]);
                $this->recordCrossShiftCashRefund($order, $user, $reason ?: 'Void order');
                $order->payment_status = 'refunded';
            }

            if ($order->discount_id && $order->discount && $order->discount->usage_count > 0) {
                $order->discount->decrement('usage_count');
            }

            $this->restoreLoyaltyPoints($order);

            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancel_reason = $reason;
            $order->save();

            ActivityLogger::log('order', 'cancelled', "Membatalkan order {$order->order_number}", $order, [
                'reason' => $reason,
                'was_paid' => $wasPaid,
                'approved_by' => ($approver ?? $user)->id,
            ], $user);

            return $order;
        });
    }

    /**
     * Refund a completed order: restores stock, reverses customer stats/points and takes it out of revenue.
     */
    public function refund(Order $order, User $user, string $reason, ?User $approver = null): Order
    {
        return DB::transaction(function () use ($order, $user, $reason, $approver) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->payment_status !== 'paid') {
                throw new OrderException('Hanya order yang sudah dibayar yang bisa direfund.');
            }
            if ($order->status === 'cancelled') {
                throw new OrderException('Order sudah dibatalkan/direfund.');
            }

            $this->restoreStock($order, $user, 'Refund');

            if ($order->status === 'completed' && $order->customer) {
                $order->customer->reversePurchase((float) $order->total, $order->store);
            }

            $this->restoreLoyaltyPoints($order);

            Refund::create([
                'order_id' => $order->id,
                'user_id' => $user->id,
                'approved_by' => ($approver ?? $user)->id,
                'amount' => $order->total,
                'reason' => $reason,
                'status' => 'approved',
                'approved_at' => now(),
            ]);

            $this->recordCrossShiftCashRefund($order, $user, $reason);

            if ($order->discount_id && $order->discount && $order->discount->usage_count > 0) {
                $order->discount->decrement('usage_count');
            }

            $order->payment_status = 'refunded';
            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancel_reason = "Refund: {$reason}";
            $order->save();

            ActivityLogger::log('order', 'refunded', "Refund order {$order->order_number}", $order, [
                'amount' => (float) $order->total,
                'reason' => $reason,
                'approved_by' => ($approver ?? $user)->id,
            ], $user);

            return $order;
        });
    }

    /**
     * Recalculate order subtotal, discount, service charge, tax, and cash rounding from current items.
     */
    protected function recalculateOrderTotals(Order $order): void
    {
        $store = $order->store;
        $settings = $store->settings;
        $subtotal = round((float) $order->items->sum('subtotal'));

        $discountAmount = (float) $order->discount_amount;
        if ($order->discount_id && $order->discount) {
            $discountAmount = $order->discount->calculateDiscount($subtotal);
        } else {
            $discountAmount = min($discountAmount, $subtotal);
        }

        $loyaltyDiscount = min((float) $order->loyalty_discount, max(0.0, $subtotal - $discountAmount));
        $afterDiscount = max(0.0, $subtotal - $discountAmount - $loyaltyDiscount);

        $serviceCharge = 0.0;
        if ($settings['service_charge_enabled'] ?? false) {
            $pct = (float) ($settings['service_charge_percentage'] ?? ($store->service_charge ?? 0));
            $serviceCharge = round($afterDiscount * ($pct / 100));
        }

        $tax = 0.0;
        $taxRate = (float) ($store->tax_rate ?? 0);
        $taxInclusive = (bool) ($settings['tax_inclusive'] ?? false);
        $taxBase = ($settings['tax_on_service_charge'] ?? false)
            ? ($afterDiscount + $serviceCharge)
            : $afterDiscount;
        if (($settings['tax_enabled'] ?? false) && $taxRate > 0) {
            $tax = $taxInclusive
                ? round($taxBase - $taxBase / (1 + $taxRate / 100))
                : round($taxBase * ($taxRate / 100));
        }

        $rawTotal = round($afterDiscount + ($taxInclusive ? 0 : $tax) + $serviceCharge);
        $rounding = (int) ($settings['cash_rounding'] ?? 0);
        $total = in_array($rounding, [100, 500], true)
            ? round($rawTotal / $rounding) * $rounding
            : $rawTotal;

        $order->fill([
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'loyalty_discount' => $loyaltyDiscount,
            'service_charge' => $serviceCharge,
            'tax_amount' => $tax,
            'total' => $total,
        ])->save();
    }

    /**
     * When a paid order from an earlier shift is refunded/voided using cash, record a cash_out log
     * in the refunding cashier's active shift so their physical drawer reconciles.
     */
    protected function recordCrossShiftCashRefund(Order $order, User $user, string $reason): void
    {
        $cashPaid = (float) $order->payments()->where('payment_method', 'cash')->sum('amount');
        if ($cashPaid <= 0) {
            return;
        }

        $currentShift = $user->getCurrentShift();
        if (!$currentShift || (int) $currentShift->id === (int) $order->shift_id) {
            return;
        }

        CashDrawerLog::create([
            'shift_id' => $currentShift->id,
            'user_id' => $user->id,
            'type' => 'cash_out',
            'amount' => $cashPaid,
            'reason' => "Refund tunai #{$order->order_number}",
            'notes' => $reason,
        ]);
    }

    /* ------------------------------------------------------------------ */

    protected function deductStock(Order $order, User $user): void
    {
        $perProduct = $this->quantitiesByProduct($order->items);
        $low = [];
        $trackMap = [];

        foreach ($perProduct as $productId => $qty) {
            $product = Product::lockForUpdate()->find($productId);
            if (!$product) {
                continue;
            }
            $trackMap[$productId] = (bool) $product->track_stock;
            if (!$product->track_stock) {
                continue;
            }
            $wasAbove = $product->stock_quantity > $product->low_stock_threshold;
            $product->adjustStock(-$qty, 'sale', "Order #{$order->order_number}", $user->id, 'order', $order->id);

            if ($wasAbove && $product->stock_quantity <= $product->low_stock_threshold) {
                $low[] = $product;
            }
        }

        // Deduct variant stock when item tracks stock at variant level
        foreach ($this->quantitiesByVariant($order->items) as $variantId => $qty) {
            $variant = ProductVariant::lockForUpdate()->find($variantId);
            if ($variant && ($trackMap[$variant->product_id] ?? false)) {
                $variant->stock_quantity = max(0, (int) $variant->stock_quantity - $qty);
                $variant->save();
            }
        }

        // Deduct BOM recipe ingredients
        $lowIngredients = [];
        $lines = $order->items->map(fn ($i) => [
            'product_id' => $i->product_id,
            'variant_id' => $i->variant_id,
            'quantity' => (int) $i->quantity,
        ])->all();
        foreach ($this->ingredientQuantitiesForLines($lines) as $ingredientId => $qty) {
            $ingredient = Ingredient::lockForUpdate()->find($ingredientId);
            if (!$ingredient || !$ingredient->is_active) {
                continue;
            }
            $wasAbove = (float) $ingredient->stock_quantity > (float) $ingredient->low_stock_threshold;
            $ingredient->adjustStock(-$qty, 'sale', "Order #{$order->order_number}", $user->id, 'order', $order->id);
            if ($wasAbove && (float) $ingredient->stock_quantity <= (float) $ingredient->low_stock_threshold) {
                $lowIngredients[] = $ingredient;
            }
        }

        // Store preference (Pengaturan → Notifikasi); on unless explicitly switched off
        $alertsOn = (bool) (($order->store?->settings['notifications']['low_stock_alert'] ?? true));
        foreach ($alertsOn ? $low : [] as $product) {
            Notification::create([
                'store_id' => $order->store_id,
                'type' => 'stock',
                'title' => 'Stok menipis',
                'message' => "{$product->name} tersisa {$product->stock_quantity} {$product->unit} (batas {$product->low_stock_threshold}).",
                'action_url' => '/inventory',
            ]);
        }
        foreach ($alertsOn ? $lowIngredients : [] as $ingredient) {
            Notification::create([
                'store_id' => $order->store_id,
                'type' => 'stock',
                'title' => 'Bahan baku menipis',
                'message' => "{$ingredient->name} tersisa {$ingredient->stock_quantity} {$ingredient->unit} (batas {$ingredient->low_stock_threshold}).",
                'action_url' => '/ingredients',
            ]);
        }
    }

    /**
     * The customer must belong to the store; only their own points can be spent.
     */
    protected function customerForOrder(Store $store, mixed $customerId): ?Customer
    {
        if (!$customerId) {
            return null;
        }

        $customer = Customer::where('store_id', $store->id)->find($customerId);
        if (!$customer) {
            throw new OrderException('Pelanggan tidak ditemukan.');
        }

        return $customer;
    }

    /**
     * Give back points spent on an order that is cancelled or refunded.
     */
    protected function restoreLoyaltyPoints(Order $order): void
    {
        $points = (int) $order->loyalty_points_used;
        if ($points <= 0 || !$order->customer_id) {
            return;
        }

        Customer::where('id', $order->customer_id)->increment('loyalty_points', $points);
        $order->loyalty_points_used = 0;
        $order->save();
    }

    protected function restoreStock(Order $order, User $user, string $label): void
    {
        $order->loadMissing('items');
        $trackMap = [];
        foreach ($this->quantitiesByProduct($order->items) as $productId => $qty) {
            $product = Product::lockForUpdate()->find($productId);
            if ($product) {
                $trackMap[$productId] = (bool) $product->track_stock;
                if ($product->track_stock) {
                    $product->adjustStock($qty, 'refund', "{$label} order #{$order->order_number}", $user->id, 'order', $order->id);
                }
            }
        }

        foreach ($this->quantitiesByVariant($order->items) as $variantId => $qty) {
            $variant = ProductVariant::lockForUpdate()->find($variantId);
            if ($variant && ($trackMap[$variant->product_id] ?? false)) {
                $variant->stock_quantity = (int) $variant->stock_quantity + $qty;
                $variant->save();
            }
        }

        $lines = $order->items->map(fn ($i) => [
            'product_id' => $i->product_id,
            'variant_id' => $i->variant_id,
            'quantity' => (int) $i->quantity,
        ])->all();
        foreach ($this->ingredientQuantitiesForLines($lines) as $ingredientId => $qty) {
            $ingredient = Ingredient::lockForUpdate()->find($ingredientId);
            if ($ingredient && $ingredient->is_active) {
                $ingredient->adjustStock($qty, 'refund', "{$label} order #{$order->order_number}", $user->id, 'order', $order->id);
            }
        }
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array<int, int>
     */
    protected function quantitiesByProduct(Collection $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[$item->product_id] = ($out[$item->product_id] ?? 0) + (int) $item->quantity;
        }

        return $out;
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @return array<int, int>
     */
    protected function quantitiesByVariant(Collection $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if ($item->variant_id) {
                $out[(int) $item->variant_id] = ($out[(int) $item->variant_id] ?? 0) + (int) $item->quantity;
            }
        }

        return $out;
    }

    /**
     * Aggregate BOM recipe quantities per ingredient across priced/order lines.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, float>
     */
    protected function ingredientQuantitiesForLines(array $lines): array
    {
        $productIds = collect($lines)
            ->map(fn ($l) => isset($l['product']) ? $l['product']->id : ($l['product_id'] ?? null))
            ->filter()
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return [];
        }

        $recipes = ProductRecipe::whereIn('product_id', $productIds)->get()->groupBy('product_id');
        if ($recipes->isEmpty()) {
            return [];
        }

        $out = [];
        foreach ($lines as $line) {
            $productId = isset($line['product']) ? $line['product']->id : ($line['product_id'] ?? null);
            $qty = (int) ($line['quantity'] ?? 0);
            if (!$productId || $qty <= 0 || !$recipes->has($productId)) {
                continue;
            }

            $productRecipes = $recipes->get($productId);
            $variantId = $line['variant_id'] ?? null;
            $matched = $variantId ? $productRecipes->where('variant_id', $variantId) : collect();
            if ($matched->isEmpty()) {
                $matched = $productRecipes->whereNull('variant_id');
            }

            foreach ($matched as $recipe) {
                $needed = round((float) $recipe->quantity * $qty, 3);
                if ($needed > 0) {
                    $out[$recipe->ingredient_id] = round(($out[$recipe->ingredient_id] ?? 0) + $needed, 3);
                }
            }
        }

        return $out;
    }

    /**
     * Resolve validated cart lines, unit prices, delivery channel overrides/markups, and subtotal.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>|null  $channelCfg
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float}
     */
    protected function resolveCartLines(Store $store, array $items, ?string $channel, ?array $channelCfg, bool $allowItemDiscount): array
    {
        $catalog = $this->loadCartCatalog($store, $items, $channel);

        $lines = [];
        $subtotal = 0.0;

        foreach ($items as $index => $item) {
            /** @var Product|null $product */
            $product = $catalog['products'][$item['product_id']] ?? null;
            if (!$product || !$product->is_active) {
                throw new OrderException('Salah satu produk tidak ditemukan atau sudah tidak aktif.');
            }

            $quantity = (int) $item['quantity'];
            $variant = null;
            if (!empty($item['variant_id'])) {
                $variant = ProductVariant::where('product_id', $product->id)->find($item['variant_id']);
                if (!$variant || !$variant->is_active) {
                    throw new OrderException("Varian untuk {$product->name} tidak valid.");
                }
            }

            $unitPrice = $this->resolveUnitPrice($product, $variant, $channel, $channelCfg, $catalog['channelPrices']);
            $bomCost = $product->bomCost($variant?->id);
            $unitCost = $bomCost ?? (float) ($variant?->cost_price ?: $product->cost_price ?: 0);

            $selected = $this->resolveLineModifiers($product, $item['modifiers'] ?? [], $catalog['options']);

            $modifiersPerUnit = array_sum(array_column($selected, 'price'));
            $gross = ($unitPrice + $modifiersPerUnit) * $quantity;
            $itemDiscount = $allowItemDiscount
                ? min(max(0.0, (float) ($item['discount_amount'] ?? 0)), $gross)
                : 0.0;
            $lineSubtotal = $gross - $itemDiscount;

            $subtotal += $lineSubtotal;
            $lines[] = [
                'index' => $index,
                'product' => $product,
                'variant_id' => $item['variant_id'] ?? null,
                'name' => $variant ? "{$product->name} ({$variant->name})" : $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'cost_price' => $unitCost,
                'discount_amount' => $itemDiscount,
                'subtotal' => $lineSubtotal,
                'notes' => $item['notes'] ?? null,
                'modifiers' => $selected,
            ];
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
        ];
    }

    /**
     * Resolve voucher, manual discount, or best auto-apply promo against cart lines.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{discount: ?Discount, discount_amount: float}
     */
    protected function resolveCartDiscount(Store $store, array $lines, float $subtotal, ?int $discountId, float $manualDiscount): array
    {
        $discount = null;
        $discountAmount = 0.0;

        if ($discountId) {
            $discount = Discount::where('store_id', $store->id)->find($discountId);
            if (!$discount) {
                throw new OrderException('Voucher tidak ditemukan.');
            }
            if ($reason = $discount->invalidReason($subtotal)) {
                throw new OrderException($reason);
            }
            $discountAmount = $discount->calculateForLines($lines, $subtotal);
        } elseif ($manualDiscount > 0) {
            $discountAmount = round(min($manualDiscount, $subtotal));
        } else {
            $autoCandidates = Discount::where('store_id', $store->id)
                ->active()
                ->valid()
                ->where('auto_apply', true)
                ->get();

            foreach ($autoCandidates as $candidate) {
                if (!$candidate instanceof Discount || $candidate->invalidReason($subtotal) !== null) {
                    continue;
                }
                $amt = $candidate->calculateForLines($lines, $subtotal);
                if ($amt > $discountAmount) {
                    $discount = $candidate;
                    $discountAmount = $amt;
                }
            }
        }

        return [
            'discount' => $discount,
            'discount_amount' => $discountAmount,
        ];
    }

    /**
     * Load active products, delivery channel price overrides, and modifier options for cart resolution.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{products: array<int, Product>, channelPrices: array<int, ProductChannelPrice>, options: array<int, ModifierOption>}
     */
    protected function loadCartCatalog(Store $store, array $items, ?string $channel): array
    {
        $products = Product::where('store_id', $store->id)
            ->whereIn('id', collect($items)->pluck('product_id')->unique())
            ->with('modifiers')
            ->get()
            ->keyBy('id')
            ->all();

        $channelPrices = $channel
            ? ProductChannelPrice::where('store_id', $store->id)
                ->where('channel', $channel)
                ->where('is_active', true)
                ->get()
                ->keyBy('product_id')
                ->all()
            : [];

        $optionIds = collect($items)->flatMap(fn ($i) => collect($i['modifiers'] ?? [])->pluck('modifier_option_id'))->unique()->values();
        $options = $optionIds->isEmpty()
            ? []
            : ModifierOption::whereIn('id', $optionIds)->get()->keyBy('id')->all();

        return [
            'products' => $products,
            'channelPrices' => $channelPrices,
            'options' => $options,
        ];
    }

    /**
     * Resolve effective unit price with optional variant and delivery-channel override/markup.
     *
     * @param  array<string, mixed>|null  $channelCfg
     * @param  array<int, ProductChannelPrice>  $channelPrices
     */
    protected function resolveUnitPrice(Product $product, ?ProductVariant $variant, ?string $channel, ?array $channelCfg, array $channelPrices): float
    {
        $unitPrice = $variant ? (float) $variant->price : (float) $product->price;

        if ($channel) {
            $override = !$variant ? ($channelPrices[$product->id] ?? null) : null;
            if ($override) {
                return (float) $override->price;
            }
            $markupPct = (float) ($channelCfg['markup_pct'] ?? 0);
            if ($markupPct > 0) {
                return round($unitPrice * (1 + $markupPct / 100));
            }
        }

        return $unitPrice;
    }

    /**
     * Validate and resolve selected modifier options for a single product line.
     *
     * @param  array<int, array<string, mixed>>  $modifierInputs
     * @param  array<int, ModifierOption>  $options
     * @return array<int, array{modifier_option_id: int, name: string, price: float}>
     */
    protected function resolveLineModifiers(Product $product, array $modifierInputs, array $options): array
    {
        $allowedModifiers = $product->modifiers->keyBy('id');
        $selected = [];
        $perModifierCount = [];

        foreach ($modifierInputs as $mod) {
            $option = $options[$mod['modifier_option_id']] ?? null;
            if (!$option || !$option->is_active || !$allowedModifiers->has($option->modifier_id)) {
                throw new OrderException("Opsi tambahan untuk {$product->name} tidak valid.");
            }
            $modifier = $allowedModifiers->get($option->modifier_id);
            $perModifierCount[$modifier->id] = ($perModifierCount[$modifier->id] ?? 0) + 1;
            $selected[] = [
                'modifier_option_id' => $option->id,
                'name' => "{$modifier->name}: {$option->name}",
                'price' => (float) $option->price,
            ];
        }

        foreach ($allowedModifiers as $modifier) {
            if (!$modifier->is_active) {
                continue;
            }
            $count = $perModifierCount[$modifier->id] ?? 0;
            $min = max((int) $modifier->min_selections, $modifier->is_required ? 1 : 0);
            if ($count < $min) {
                throw new OrderException("Pilih opsi \"{$modifier->name}\" untuk {$product->name}.");
            }
            if ($modifier->max_selections > 0 && $count > $modifier->max_selections) {
                throw new OrderException("Opsi \"{$modifier->name}\" untuk {$product->name} maksimal {$modifier->max_selections} pilihan.");
            }
        }

        return $selected;
    }
}
