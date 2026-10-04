<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Expense;
use App\Models\Modifier;
use App\Models\Notification;
use App\Models\Order;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Reservation;
use App\Models\Shift;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Realistic demo data: catalogue, customers, 30 days of sales (with shifts, payments, stock ledger),
 * expenses, reservations, purchase orders, notifications and an activity feed.
 *
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Idempotent for master data; sales are only generated when the store has no orders yet.
 * Randomness is seeded, so every run produces the same history.
 */
class DemoDataSeeder extends Seeder
{
    private Store $store;

    public function run(): void
    {
        $store = Store::first();
        if (!$store) {
            $this->command?->error('Store not found. Run DatabaseSeeder first.');

            return;
        }
        $this->store = $store;

        mt_srand(20261004);

        $this->command?->info('Seeding demo data…');

        $this->clearPristineStarterCatalog();
        $this->seedCategories();
        $this->seedProducts();
        $this->attachModifiers();
        $this->seedCustomers();
        $this->seedSuppliers();
        $this->seedTables();
        $this->seedDiscounts();

        if (Order::where('store_id', $store->id)->doesntExist()) {
            $this->seedSales();
        } else {
            $this->command?->info('  ✓ Orders already exist, skipping sales history');
        }

        $this->seedExpenses();
        $this->seedReservations();
        $this->seedPurchaseOrders();

        $this->command?->info('Demo data seeded.');
    }

    /* ------------------------------------------------------------------ */
    /* Master data                                                         */
    /* ------------------------------------------------------------------ */

    /** DatabaseSeeder ships a tiny starter catalogue; replace it when nothing has been sold yet. */
    private function clearPristineStarterCatalog(): void
    {
        if (Order::where('store_id', $this->store->id)->exists()) {
            return;
        }

        $legacy = Category::where('store_id', $this->store->id)->whereIn('slug', ['makanan', 'minuman', 'snack'])->pluck('id');
        if ($legacy->isNotEmpty()) {
            Product::withTrashed()->where('store_id', $this->store->id)->whereIn('category_id', $legacy)->forceDelete();
            Category::whereIn('id', $legacy)->delete();
        }
    }

    private function seedCategories(): void
    {
        $categories = [
            ['Nasi & Rice Bowl', 'nasi'], ['Mie & Pasta', 'mie'], ['Ayam & Daging', 'ayam'], ['Sup & Soto', 'sup'],
            ['Kopi', 'kopi'], ['Minuman Segar', 'minuman'], ['Snack & Camilan', 'snack'], ['Dessert', 'dessert'],
        ];

        foreach ($categories as $i => [$name, $slug]) {
            Category::updateOrCreate(
                ['store_id' => $this->store->id, 'slug' => $slug],
                ['name' => $name, 'position' => $i + 1, 'is_active' => true]
            );
        }
    }

    /** [category, name, description, price, cost, popularity weight] */
    private function catalogue(): array
    {
        return [
            ['nasi', 'Nasi Goreng Spesial', 'Nasi goreng dengan telur, ayam suwir, dan acar', 28000, 15000, 10],
            ['nasi', 'Nasi Ayam Bakar', 'Nasi putih dengan ayam bakar kecap, lalapan, dan sambal', 32000, 18000, 8],
            ['nasi', 'Gado-Gado', 'Sayuran segar dengan bumbu kacang, tahu, tempe, dan telur', 25000, 12000, 4],
            ['mie', 'Mie Ayam Bakso', 'Mie dengan topping ayam cincang dan bakso sapi', 22000, 12000, 8],
            ['mie', 'Mie Goreng Seafood', 'Mie goreng dengan udang, cumi, dan sayuran', 30000, 16000, 4],
            ['ayam', 'Ayam Geprek Sambal Matah', 'Ayam geprek crispy dengan sambal matah Bali', 28000, 15000, 9],
            ['ayam', 'Sate Ayam Madura', '10 tusuk sate ayam dengan bumbu kacang dan lontong', 30000, 16000, 5],
            ['sup', 'Bakso Urat Spesial', 'Bakso urat, tahu, mie, dengan kuah kaldu sapi', 25000, 13000, 6],
            ['sup', 'Soto Ayam Lamongan', 'Soto kuning dengan ayam suwir, soun, dan telur', 22000, 11000, 5],
            ['kopi', 'Es Kopi Susu Gula Aren', 'Espresso, fresh milk, dan gula aren', 22000, 8000, 14],
            ['kopi', 'Cappuccino', 'Espresso dengan steam milk dan foam', 25000, 9000, 6],
            ['kopi', 'Espresso', 'Double shot espresso', 18000, 6000, 3],
            ['kopi', 'Matcha Latte', 'Premium matcha dengan steam milk', 28000, 12000, 5],
            ['minuman', 'Es Teh Manis', 'Teh manis segar dengan es', 8000, 2000, 12],
            ['minuman', 'Es Jeruk Segar', 'Jeruk peras segar dengan es', 12000, 4000, 7],
            ['minuman', 'Jus Alpukat', 'Alpukat blend dengan susu dan coklat', 20000, 10000, 4],
            ['minuman', 'Lemon Tea', 'Iced lemon tea segar', 12000, 4000, 6],
            ['snack', 'Pisang Goreng Coklat', 'Pisang goreng crispy dengan topping coklat', 15000, 6000, 6],
            ['snack', 'Roti Bakar Coklat Keju', 'Roti panggang dengan isian coklat dan keju', 18000, 7000, 5],
            ['snack', 'Kentang Goreng', 'French fries dengan saus sambal dan mayo', 18000, 8000, 7],
            ['snack', 'Cireng Bumbu Rujak', 'Cireng goreng dengan bumbu rujak pedas', 12000, 4000, 4],
            ['dessert', 'Es Campur', 'Es campur dengan cincau, kolang-kaling, dan buah', 18000, 8000, 3],
            ['dessert', 'Es Cendol', 'Cendol dengan gula merah dan santan', 15000, 6000, 3],
        ];
    }

    private function seedProducts(): void
    {
        $categories = Category::where('store_id', $this->store->id)->get()->keyBy('slug');

        foreach ($this->catalogue() as $i => [$cat, $name, $desc, $price, $cost]) {
            $slug = \Illuminate\Support\Str::slug($name);
            $product = Product::withTrashed()->firstOrNew(['store_id' => $this->store->id, 'slug' => $slug]);
            $product->fill([
                'category_id' => $categories[$cat]->id,
                'name' => $name,
                'description' => $desc,
                'price' => $price,
                'cost_price' => $cost,
                'sku' => 'SKU'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'unit' => in_array($cat, ['kopi', 'minuman', 'dessert'], true) ? 'gelas' : 'porsi',
                'track_stock' => true,
                'low_stock_threshold' => 10,
                'is_active' => true,
                'is_featured' => $i % 7 === 0,
            ]);
            if (!$product->exists) {
                $product->stock_quantity = 100;
            }
            $product->save();
            if ($product->trashed()) {
                $product->restore();
            }
        }

        $this->command?->info('  ✓ Products ('.count($this->catalogue()).')');
    }

    private function attachModifiers(): void
    {
        $mods = Modifier::where('store_id', $this->store->id)->get()->keyBy('name');
        $food = Product::where('store_id', $this->store->id)->whereHas('category', fn ($q) => $q->whereIn('slug', ['nasi', 'mie', 'ayam', 'sup']))->pluck('id');
        $drinks = Product::where('store_id', $this->store->id)->whereHas('category', fn ($q) => $q->whereIn('slug', ['kopi', 'minuman']))->pluck('id');

        foreach (['Level Pedas', 'Extra Topping'] as $name) {
            if ($mods->has($name)) {
                foreach ($food as $id) {
                    DB::table('product_modifier')->updateOrInsert(['product_id' => $id, 'modifier_id' => $mods[$name]->id]);
                }
            }
        }
        foreach (['Level Es', 'Level Gula'] as $name) {
            if ($mods->has($name)) {
                foreach ($drinks as $id) {
                    DB::table('product_modifier')->updateOrInsert(['product_id' => $id, 'modifier_id' => $mods[$name]->id]);
                }
            }
        }
    }

    private function seedCustomers(): void
    {
        $names = [
            'Ahmad Rizki', 'Siti Nurhaliza', 'Budi Santoso', 'Dewi Lestari', 'Eko Prasetyo', 'Fitri Handayani', 'Gunawan Wijaya',
            'Hana Pertiwi', 'Irfan Hakim', 'Julia Perez', 'Krisna Murti', 'Linda Agustina', 'Muhammad Fadli', 'Nina Zatulini',
            'Oscar Lawalata', 'Patricia Gunawan', 'Qori Sandioriva', 'Reza Rahardian', 'Sari Yanti', 'Tono Sucipto',
        ];

        foreach ($names as $i => $name) {
            $first = strtolower(explode(' ', $name)[0]);
            $customer = Customer::updateOrCreate(
                ['store_id' => $this->store->id, 'phone' => '0812345670'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT)],
                [
                    'name' => $name,
                    'email' => "{$first}@example.com",
                    'address' => 'Jl. Contoh No. '.($i + 10).', Jakarta',
                    'birthday' => Carbon::create(1988 + ($i % 12), 1 + ($i % 12), 1 + ($i * 3 % 27))->toDateString(),
                ]
            );
            // Spread sign-ups over the last ~5 months so "new this month" and "member since" look real
            Customer::whereKey($customer->id)->update(['created_at' => now()->subDays(12 + (($i * 29) % 150))->setTime(10, 0)]);
        }
    }

    private function seedSuppliers(): void
    {
        $suppliers = [
            ['PT. Sumber Pangan Nusantara', 'Budi Hartono', '021-5551234', 'Bahan Makanan'],
            ['CV. Sayur Segar Indonesia', 'Siti Rahayu', '021-5552345', 'Sayuran'],
            ['PT. Daging Prima Sejahtera', 'Ahmad Fauzi', '021-5553456', 'Daging & Ayam'],
            ['Toko Bumbu Lengkap', 'Lina Wijaya', '021-5554567', 'Bumbu & Rempah'],
            ['PT. Kopi Nusantara Abadi', 'Rizky Pratama', '021-5555678', 'Kopi & Teh'],
            ['CV. Minuman Segar Jaya', 'Diana Putri', '021-5556789', 'Minuman'],
            ['PT. Packaging Solutions', 'Eko Susanto', '021-5557890', 'Packaging'],
        ];

        foreach ($suppliers as $i => [$name, $contact, $phone, $category]) {
            Supplier::updateOrCreate(
                ['store_id' => $this->store->id, 'phone' => $phone],
                [
                    'name' => $name,
                    'contact_person' => $contact,
                    'email' => 'sales@'.strtolower(preg_replace('/[^a-z]/i', '', explode(' ', $name)[1] ?? 'supplier')).'.id',
                    'address' => 'Kawasan Industri No. '.($i + 1).', Jakarta',
                    'category' => $category,
                    'status' => $i === 6 ? 'inactive' : 'active',
                ]
            );
        }
    }

    private function seedTables(): void
    {
        if (Table::where('store_id', $this->store->id)->exists()) {
            return;
        }

        for ($i = 1; $i <= 15; $i++) {
            Table::create([
                'store_id' => $this->store->id,
                'name' => 'Meja '.$i,
                'capacity' => $i <= 5 ? 2 : ($i <= 10 ? 4 : 6),
                'zone' => $i <= 5 ? 'Indoor' : ($i <= 10 ? 'Outdoor' : 'VIP'),
                'status' => $i === 7 ? 'cleaning' : 'available',
                'position_x' => ($i - 1) % 5,
                'position_y' => intdiv($i - 1, 5),
            ]);
        }
    }

    private function seedDiscounts(): void
    {
        $discounts = [
            ['WELCOME10', 'Welcome Discount 10%', 'percentage', 10, 50000, 25000],
            ['HEMAT20K', 'Potongan Rp 20.000', 'fixed', 20000, 100000, null],
            ['WEEKDAY15', 'Weekday Special 15%', 'percentage', 15, 75000, 30000],
            ['MEMBER25', 'Member Discount 25%', 'percentage', 25, 100000, 50000],
        ];

        foreach ($discounts as [$code, $name, $type, $value, $min, $max]) {
            Discount::updateOrCreate(
                ['code' => $code],
                [
                    'store_id' => $this->store->id,
                    'name' => $name,
                    'type' => $type,
                    'value' => $value,
                    'min_order' => $min,
                    'max_discount' => $max,
                    'is_active' => true,
                    'start_date' => today()->subDays(30),
                    'end_date' => today()->addDays(60),
                    'usage_limit' => 500,
                ]
            );
        }
    }

    /* ------------------------------------------------------------------ */
    /* Sales history                                                       */
    /* ------------------------------------------------------------------ */

    private function seedSales(): void
    {
        $this->command?->info('  … generating 30 days of sales');

        $storeId = $this->store->id;
        $cashier = User::where('email', 'cashier@wepos.test')->first() ?? User::where('store_id', $storeId)->first();
        $manager = User::where('email', 'manager@wepos.test')->first() ?? $cashier;
        $products = Product::where('store_id', $storeId)->with('category:id,slug')->get()->values();
        $customers = Customer::where('store_id', $storeId)->pluck('id')->all();
        $vouchers = Discount::where('store_id', $storeId)->get();
        $weights = collect($this->catalogue())->mapWithKeys(fn ($c) => [\Illuminate\Support\Str::slug($c[1]) => $c[5]]);

        $hourWeights = [8 => 3, 9 => 4, 10 => 4, 11 => 7, 12 => 14, 13 => 13, 14 => 6, 15 => 5, 16 => 6, 17 => 8, 18 => 12, 19 => 13, 20 => 9, 21 => 4];

        $plan = [];          // every order, chronologically
        $sold = [];          // product_id => qty (paid & kept)
        $prefix = $this->store->settings['order_prefix'] ?? 'ORD';

        for ($day = 29; $day >= 0; $day--) {
            $date = today()->subDays($day);
            $isToday = $day === 0;
            $weekend = $date->isWeekend();
            $count = (int) round(($weekend ? 34 : 22) + (29 - $day) * 0.25 + mt_rand(-4, 5));
            $seq = 1;

            for ($i = 0; $i < $count; $i++) {
                $hour = $this->weighted($hourWeights);
                $at = $date->copy()->setTime($hour, mt_rand(0, 59), mt_rand(0, 59));
                if ($isToday && $at->gt(now()->subMinutes(5))) {
                    continue; // nothing in the future
                }

                $lines = [];
                $picked = [];
                foreach (range(1, mt_rand(1, 4)) as $_) {
                    $product = $products[$this->weighted($products->mapWithKeys(fn ($p, $k) => [$k => $weights[$p->slug] ?? 3])->all())];
                    if (isset($picked[$product->id])) {
                        continue;
                    }
                    $picked[$product->id] = true;
                    $qty = mt_rand(1, 100) <= 70 ? 1 : mt_rand(2, 3);
                    $lines[] = [$product, $qty, (float) $product->price * $qty];
                }

                $subtotal = array_sum(array_column($lines, 2));
                $discountId = null;
                $discountAmount = 0.0;
                if (mt_rand(1, 100) <= 8) {
                    $v = $vouchers[mt_rand(0, $vouchers->count() - 1)];
                    if ($subtotal >= (float) $v->min_order) {
                        $discountId = $v->id;
                        $discountAmount = $v->calculateDiscount($subtotal);
                    }
                }

                $roll = mt_rand(1, 100);
                $outcome = $roll <= 3 ? 'cancelled' : ($roll <= 4 ? 'refunded' : 'paid');
                $type = $this->weighted(['dine_in' => 55, 'takeaway' => 35, 'delivery' => 10]);
                $method = $this->weighted(['cash' => 40, 'qris' => 35, 'card' => 15, 'transfer' => 10]);
                $total = $subtotal - $discountAmount;

                $plan[] = [
                    'at' => $at, 'lines' => $lines, 'subtotal' => $subtotal, 'discount_id' => $discountId,
                    'discount_amount' => $discountAmount, 'total' => $total, 'outcome' => $outcome, 'type' => $type,
                    'method' => $method, 'customer' => mt_rand(1, 100) <= 60 ? $customers[min(count($customers) - 1, (int) floor(count($customers) * (mt_rand() / (mt_getrandmax() + 1)) ** 2.6))] : null,
                    'table' => $type === 'dine_in' ? 'Meja '.mt_rand(1, 15) : null,
                    'user' => $weekend && mt_rand(0, 1) ? $manager->id : $cashier->id,
                    'day' => $day,
                ];

                if ($outcome === 'paid') {
                    foreach ($lines as [$product, $qty]) {
                        $sold[$product->id] = ($sold[$product->id] ?? 0) + $qty;
                    }
                }
            }
        }

        usort($plan, fn ($a, $b) => $a['at']->timestamp <=> $b['at']->timestamp);

        // Starting stock = what's on the shelf today + everything that was sold
        $finalStock = [];
        foreach ($products as $i => $p) {
            $finalStock[$p->id] = in_array($i, [3, 13, 19], true) ? mt_rand(4, 9) : mt_rand(18, 140);
        }
        $balance = [];
        $ledger = [];
        $ledgerAt = today()->subDays(30)->setTime(7, 0);
        foreach ($products as $p) {
            $balance[$p->id] = $finalStock[$p->id] + ($sold[$p->id] ?? 0);
            $ledger[] = $this->ledgerRow($p->id, $cashier->id, 'in', $balance[$p->id], 0, $balance[$p->id], 'Stok awal', $ledgerAt);
        }

        // Shifts: one closed shift per day for the cashier; an open one today
        $shiftIds = [];
        $dayTotals = [];
        foreach ($plan as $o) {
            if ($o['outcome'] === 'paid') {
                $dayTotals[$o['day']]['sales'] = ($dayTotals[$o['day']]['sales'] ?? 0) + $o['total'];
                $dayTotals[$o['day']]['cash'] = ($dayTotals[$o['day']]['cash'] ?? 0) + ($o['method'] === 'cash' ? $o['total'] : 0);
                $dayTotals[$o['day']]['count'] = ($dayTotals[$o['day']]['count'] ?? 0) + 1;
            }
        }
        for ($day = 29; $day >= 0; $day--) {
            $date = today()->subDays($day);
            $opening = 200000;
            $t = $dayTotals[$day] ?? ['sales' => 0, 'cash' => 0, 'count' => 0];
            $expected = $opening + $t['cash'];
            $diff = $day === 0 ? null : [0, 0, 0, -5000, 2000, 0, -1000, 0][mt_rand(0, 7)];
            $shift = Shift::create([
                'store_id' => $storeId,
                'user_id' => $cashier->id,
                'opened_at' => $date->copy()->setTime(7, 45),
                'closed_at' => $day === 0 ? null : $date->copy()->setTime(22, 10),
                'opening_cash' => $opening,
                'closing_cash' => $day === 0 ? null : $expected + $diff,
                'expected_cash' => $day === 0 ? null : $expected,
                'cash_difference' => $diff,
                'total_sales' => $day === 0 ? 0 : $t['sales'],
                'total_transactions' => $day === 0 ? 0 : $t['count'],
                'status' => $day === 0 ? 'open' : 'closed',
            ]);
            $shiftIds[$day] = $shift->id;
        }

        // Persist orders in bulk
        $seqByDay = [];
        $now = now();
        $customerStats = [];
        foreach (array_chunk($plan, 150) as $chunk) {
            foreach ($chunk as $o) {
                $dayKey = $o['at']->format('ymd');
                $seqByDay[$dayKey] = ($seqByDay[$dayKey] ?? 0) + 1;
                $number = sprintf('%s-%s-%04d', $prefix, $dayKey, $seqByDay[$dayKey]);

                $paid = $o['outcome'] !== 'cancelled';
                $status = $o['outcome'] === 'paid' ? 'completed' : 'cancelled';
                $tendered = $o['method'] === 'cash' ? ceil($o['total'] / 5000) * 5000 + (mt_rand(1, 100) <= 25 ? 50000 : 0) : $o['total'];
                $change = $o['method'] === 'cash' && $paid ? $tendered - $o['total'] : 0;

                $orderId = DB::table('orders')->insertGetId([
                    'store_id' => $storeId,
                    'shift_id' => $shiftIds[$o['day']],
                    'user_id' => $o['user'],
                    'customer_id' => $o['customer'],
                    'discount_id' => $o['discount_id'],
                    'order_number' => $number,
                    'order_type' => $o['type'],
                    'table_number' => $o['table'],
                    'status' => $status,
                    'payment_status' => $o['outcome'] === 'paid' ? 'paid' : ($o['outcome'] === 'refunded' ? 'refunded' : 'unpaid'),
                    'subtotal' => $o['subtotal'],
                    'discount_amount' => $o['discount_amount'],
                    'tax_amount' => 0,
                    'service_charge' => 0,
                    'total' => $o['total'],
                    'paid_amount' => $paid ? $tendered : 0,
                    'change_amount' => $change,
                    'cancelled_at' => $status === 'cancelled' ? $o['at']->copy()->addMinutes(3) : null,
                    'cancel_reason' => $o['outcome'] === 'cancelled' ? 'Dibatalkan pelanggan' : ($o['outcome'] === 'refunded' ? 'Refund: Pesanan tidak sesuai' : null),
                    'completed_at' => $status === 'completed' ? $o['at']->copy()->addMinutes(mt_rand(8, 25)) : null,
                    'created_at' => $o['at'],
                    'updated_at' => $o['at'],
                ]);

                $itemRows = [];
                foreach ($o['lines'] as [$product, $qty, $lineTotal]) {
                    $itemRows[] = [
                        'order_id' => $orderId, 'product_id' => $product->id, 'name' => $product->name, 'quantity' => $qty,
                        'unit_price' => $product->price, 'discount_amount' => 0, 'tax_amount' => 0, 'subtotal' => $lineTotal,
                        'kitchen_status' => 'done', 'created_at' => $o['at'], 'updated_at' => $o['at'],
                    ];

                    if ($o['outcome'] === 'paid') {
                        $before = $balance[$product->id];
                        $balance[$product->id] -= $qty;
                        $ledger[] = $this->ledgerRow($product->id, $o['user'], 'sale', -$qty, $before, $balance[$product->id], "Order #{$number}", $o['at'], 'order', $orderId);
                    }
                }
                DB::table('order_items')->insert($itemRows);

                if ($paid) {
                    DB::table('payments')->insert([
                        'order_id' => $orderId, 'user_id' => $o['user'], 'payment_method' => $o['method'],
                        'amount' => $o['total'], 'tendered_amount' => $tendered, 'created_at' => $o['at'], 'updated_at' => $o['at'],
                    ]);
                }

                if ($o['outcome'] === 'paid' && $o['customer']) {
                    $customerStats[$o['customer']]['n'] = ($customerStats[$o['customer']]['n'] ?? 0) + 1;
                    $customerStats[$o['customer']]['spent'] = ($customerStats[$o['customer']]['spent'] ?? 0) + $o['total'];
                }
            }
        }

        foreach (array_chunk($ledger, 300) as $chunk) {
            DB::table('stock_ledgers')->insert($chunk);
        }

        foreach ($products as $p) {
            Product::whereKey($p->id)->update(['stock_quantity' => $balance[$p->id]]);
        }

        foreach ($customerStats as $id => $s) {
            Customer::whereKey($id)->update([
                'total_transactions' => $s['n'],
                'total_spent' => $s['spent'],
                'loyalty_points' => (int) floor($s['spent'] / 1000),
            ]);
        }

        $this->seedLiveState($cashier, $products, $shiftIds[0], $prefix, $seqByDay);
        $this->seedFeed($cashier, $manager, $shiftIds);

        $this->command?->info('  ✓ Sales history ('.count($plan).' orders)');
    }

    /** A few in-flight orders so Kitchen / Tables / held orders have something to show right away. */
    private function seedLiveState(User $cashier, $products, int $shiftId, string $prefix, array $seqByDay): void
    {
        $dayKey = now()->format('ymd');
        $seq = $seqByDay[$dayKey] ?? 0;

        $live = [
            ['status' => 'pending', 'paid' => false, 'table' => 'Meja 3', 'type' => 'dine_in', 'mins' => 2],
            ['status' => 'pending', 'paid' => false, 'table' => null, 'type' => 'takeaway', 'mins' => 5],
            ['status' => 'processing', 'paid' => true, 'table' => 'Meja 5', 'type' => 'dine_in', 'mins' => 9],
            ['status' => 'processing', 'paid' => true, 'table' => 'Meja 8', 'type' => 'dine_in', 'mins' => 14],
            ['status' => 'processing', 'paid' => true, 'table' => null, 'type' => 'takeaway', 'mins' => 3],
            ['status' => 'ready', 'paid' => true, 'table' => 'Meja 11', 'type' => 'dine_in', 'mins' => 20],
        ];

        foreach ($live as $o) {
            $seq++;
            $pick = $products->random(mt_rand(1, 3));
            $at = now()->subMinutes($o['mins']);
            $subtotal = 0;
            $items = [];
            foreach ($pick as $p) {
                $qty = mt_rand(1, 2);
                $subtotal += $p->price * $qty;
                $items[] = [$p, $qty];
            }

            $orderId = DB::table('orders')->insertGetId([
                'store_id' => $this->store->id, 'shift_id' => $shiftId, 'user_id' => $cashier->id,
                'order_number' => sprintf('%s-%s-%04d', $prefix, $dayKey, $seq),
                'order_type' => $o['type'], 'table_number' => $o['table'], 'status' => $o['status'],
                'payment_status' => $o['paid'] ? 'paid' : 'unpaid', 'subtotal' => $subtotal, 'discount_amount' => 0,
                'tax_amount' => 0, 'service_charge' => 0, 'total' => $subtotal, 'paid_amount' => $o['paid'] ? $subtotal : 0,
                'change_amount' => 0, 'created_at' => $at, 'updated_at' => $at,
            ]);

            foreach ($items as [$p, $qty]) {
                DB::table('order_items')->insert([
                    'order_id' => $orderId, 'product_id' => $p->id, 'name' => $p->name, 'quantity' => $qty,
                    'unit_price' => $p->price, 'discount_amount' => 0, 'tax_amount' => 0, 'subtotal' => $p->price * $qty,
                    'notes' => mt_rand(1, 100) <= 25 ? 'Tidak pedas' : null,
                    'kitchen_status' => $o['status'] === 'ready' ? 'done' : ($o['status'] === 'processing' ? 'preparing' : 'pending'),
                    'created_at' => $at, 'updated_at' => $at,
                ]);
            }

            if ($o['paid']) {
                DB::table('payments')->insert([
                    'order_id' => $orderId, 'user_id' => $cashier->id, 'payment_method' => 'qris', 'amount' => $subtotal,
                    'tendered_amount' => $subtotal, 'created_at' => $at, 'updated_at' => $at,
                ]);
            }
        }
    }

    private function seedFeed(User $cashier, User $manager, array $shiftIds): void
    {
        $rows = [];
        $add = function (string $type, string $action, string $desc, ?User $user, Carbon $at, ?string $subject = null, array $props = []) use (&$rows) {
            $rows[] = [
                'store_id' => $this->store->id, 'user_id' => $user?->id, 'type' => $type, 'action' => $action,
                'description' => $desc, 'subject_name' => $subject, 'properties' => $props ? json_encode($props) : null,
                'created_at' => $at, 'updated_at' => $at,
            ];
        };

        foreach (range(6, 0) as $day) {
            $date = today()->subDays($day);
            $add('shift', 'opened', 'Membuka shift #'.$shiftIds[$day], $cashier, $date->copy()->setTime(7, 45), 'Shift #'.$shiftIds[$day], ['opening_cash' => 200000]);
            if ($day > 0) {
                $add('shift', 'closed', 'Menutup shift #'.$shiftIds[$day], $cashier, $date->copy()->setTime(22, 10), 'Shift #'.$shiftIds[$day]);
            }
            $add('auth', 'login', 'Login ke sistem', $cashier, $date->copy()->setTime(7, 40));
        }

        $add('product', 'updated', 'Memperbarui produk Es Kopi Susu Gula Aren', $manager, now()->subDays(2)->setTime(9, 15), 'Es Kopi Susu Gula Aren', ['changes' => ['price' => ['old' => 20000, 'new' => 22000]]]);
        $add('stock', 'opname', 'Stock opname: 6 produk disesuaikan', $manager, now()->subDays(3)->setTime(21, 30), null, ['products' => 6]);
        $add('discount', 'created', 'Menambah diskon WEEKDAY15', $manager, now()->subDays(5)->setTime(10, 5), 'WEEKDAY15');
        $add('employee', 'created', 'Menambah karyawan Kasir Demo', $manager, now()->subDays(6)->setTime(8, 0), 'Kasir Demo');
        $add('customer', 'points_added', 'Menambah 500 poin untuk Siti Nurhaliza', $manager, now()->subDays(1)->setTime(14, 20), 'Siti Nurhaliza', ['points' => 500]);
        $add('settings', 'updated', 'Memperbarui pengaturan toko', $this->store->users()->first(), now()->subDays(4)->setTime(11, 0));

        DB::table('activity_logs')->insert($rows);

        $notes = [
            ['stock', 'Stok menipis', 'Espresso tersisa 6 gelas (batas 10).', '/inventory', 20],
            ['stock', 'Stok menipis', 'Es Jeruk Segar tersisa 8 gelas (batas 10).', '/inventory', 95],
            ['shift', 'Selisih kas kurang', 'Shift kemarin ditutup dengan selisih -Rp 5.000.', '/shifts', 600],
            ['reservation', 'Reservasi baru', 'Ani Wijaya • Meja 12 • malam ini 19:30 • 4 orang', '/reservations', 45],
            ['order', 'Pesanan siap diantar', 'Order di Meja 11 sudah siap diantar.', '/kitchen', 8],
        ];
        foreach ($notes as $i => [$type, $title, $msg, $url, $mins]) {
            Notification::create([
                'store_id' => $this->store->id, 'type' => $type, 'title' => $title, 'message' => $msg, 'action_url' => $url,
                'read' => $i >= 3, 'read_at' => $i >= 3 ? now() : null, 'created_at' => now()->subMinutes($mins), 'updated_at' => now()->subMinutes($mins),
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Expenses / reservations / purchase orders                            */
    /* ------------------------------------------------------------------ */

    private function seedExpenses(): void
    {
        if (Expense::where('store_id', $this->store->id)->exists()) {
            return;
        }

        $owner = User::where('email', 'owner@wepos.test')->first();
        $items = [
            ['Belanja bahan baku (sayur & bumbu)', 'Bahan Baku', 350000], ['Belanja daging ayam', 'Bahan Baku', 620000],
            ['Gas LPG 12kg', 'Operasional', 210000], ['Token listrik', 'Utilitas', 500000], ['Air galon', 'Operasional', 60000],
            ['Gaji kasir (mingguan)', 'Gaji', 900000], ['Iklan Instagram', 'Marketing', 250000], ['Perbaikan blender', 'Perawatan', 175000],
            ['Plastik & kemasan', 'Kemasan', 280000], ['Sewa tempat (cicilan)', 'Sewa', 1500000],
        ];

        foreach (range(29, 0) as $day) {
            if ($day % 3 !== 0) {
                continue;
            }
            [$desc, $cat, $amount] = $items[($day / 3) % count($items)];
            Expense::create([
                'store_id' => $this->store->id, 'user_id' => $owner->id, 'description' => $desc, 'category' => $cat,
                'amount' => $amount + mt_rand(-5, 5) * 1000, 'date' => today()->subDays($day), 'reference' => 'INV-'.(1000 + $day),
            ]);
        }
    }

    private function seedReservations(): void
    {
        if (Reservation::where('store_id', $this->store->id)->exists()) {
            return;
        }

        $tables = Table::where('store_id', $this->store->id)->orderBy('id')->get();
        $rows = [
            [0, '18:00', 'Ani Wijaya', '081200001111', 4, 'confirmed', 12],
            [0, '19:30', 'Bagus Pratama', '081200002222', 2, 'pending', 2],
            [0, '20:00', 'Citra Dewi', '081200003333', 6, 'confirmed', 14],
            [1, '12:30', 'Doni Saputra', '081200004444', 4, 'pending', 8],
            [1, '19:00', 'Eka Putri', '081200005555', 3, 'confirmed', 9],
        ];

        foreach ($rows as [$plus, $time, $name, $phone, $size, $status, $tableNo]) {
            $table = $tables->firstWhere('name', "Meja {$tableNo}") ?? $tables->first();
            Reservation::create([
                'store_id' => $this->store->id, 'table_id' => $table->id, 'customer_name' => $name, 'customer_phone' => $phone,
                'date' => today()->addDays($plus), 'time' => $time.':00', 'duration' => 2, 'party_size' => min($size, $table->capacity),
                'status' => $status, 'notes' => $size >= 6 ? 'Ulang tahun, mohon dihias' : null,
            ]);
        }
    }

    private function seedPurchaseOrders(): void
    {
        if (PurchaseOrder::where('store_id', $this->store->id)->exists()) {
            return;
        }

        $owner = User::where('email', 'owner@wepos.test')->first();
        $suppliers = Supplier::where('store_id', $this->store->id)->where('status', 'active')->get();
        $products = Product::where('store_id', $this->store->id)->get();
        $plans = [['received', 12], ['received', 6], ['ordered', 2], ['pending', 0]];

        foreach ($plans as $i => [$status, $daysAgo]) {
            $po = PurchaseOrder::create([
                'store_id' => $this->store->id, 'supplier_id' => $suppliers[$i % $suppliers->count()]->id, 'user_id' => $owner->id,
                'po_number' => sprintf('PO-%s-%03d', today()->subDays($daysAgo)->format('Ymd'), 1),
                'status' => $status, 'order_date' => today()->subDays($daysAgo), 'expected_date' => today()->subDays($daysAgo)->addDays(3),
                'received_date' => $status === 'received' ? today()->subDays(max(0, $daysAgo - 2)) : null,
                'notes' => $i === 0 ? 'Restock mingguan' : null,
            ]);

            foreach ($products->random(mt_rand(2, 4)) as $p) {
                $qty = mt_rand(2, 10) * 10;
                $po->items()->create([
                    'product_id' => $p->id, 'quantity' => $qty, 'unit_price' => $p->cost_price ?: 5000,
                    'received_quantity' => $status === 'received' ? $qty : 0,
                ]);
            }
            $po->calculateTotal();
            $po->supplier->updateStats();
        }
    }

    /* ------------------------------------------------------------------ */

    private function ledgerRow(int $productId, int $userId, string $type, int $qty, int $before, int $after, string $notes, Carbon $at, ?string $refType = null, ?int $refId = null): array
    {
        return [
            'store_id' => $this->store->id, 'product_id' => $productId, 'user_id' => $userId, 'type' => $type,
            'quantity' => $qty, 'quantity_before' => $before, 'quantity_after' => $after, 'reference_type' => $refType,
            'reference_id' => $refId, 'notes' => $notes, 'created_at' => $at, 'updated_at' => $at,
        ];
    }

    /** Pick a key from [key => weight] using the seeded RNG. */
    private function weighted(array $weights): int|string
    {
        $roll = mt_rand(1, (int) array_sum($weights));
        foreach ($weights as $key => $w) {
            $roll -= $w;
            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_first($weights);
    }
}
