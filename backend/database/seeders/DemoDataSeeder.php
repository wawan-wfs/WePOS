<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::first();
        if (!$store) {
            $this->command->error('Store not found. Please run DatabaseSeeder first.');
            return;
        }

        $this->command->info('Seeding demo data...');

        $this->seedCategories($store);
        $this->seedProducts($store);
        $this->seedCustomers($store);
        $this->seedSuppliers($store);

        // Only seed tables and discounts if they don't exist
        if (Table::where('store_id', $store->id)->count() === 0) {
            $this->seedTables($store);
        } else {
            $this->command->info('  ✓ Tables already exist, skipping');
        }

        if (Discount::where('store_id', $store->id)->count() === 0) {
            $this->seedDiscounts($store);
        } else {
            $this->command->info('  ✓ Discounts already exist, skipping');
        }

        // Skip orders for now - takes too long for demo
        // if (Order::where('store_id', $store->id)->count() === 0) {
        //     $this->seedOrders($store);
        // } else {
        //     $this->command->info('  ✓ Orders already exist, skipping');
        // }
        $this->command->info('  ✓ Orders seeding skipped (use existing orders)');

        $this->command->info('Demo data seeded successfully!');
    }

    private function seedCategories(Store $store): void
    {
        $categories = [
            ['name' => 'Nasi & Rice Bowl', 'slug' => 'nasi', 'position' => 1],
            ['name' => 'Mie & Pasta', 'slug' => 'mie', 'position' => 2],
            ['name' => 'Ayam & Daging', 'slug' => 'ayam', 'position' => 3],
            ['name' => 'Sup & Soto', 'slug' => 'sup', 'position' => 4],
            ['name' => 'Kopi', 'slug' => 'kopi', 'position' => 5],
            ['name' => 'Minuman Segar', 'slug' => 'minuman', 'position' => 6],
            ['name' => 'Snack & Camilan', 'slug' => 'snack', 'position' => 7],
            ['name' => 'Dessert', 'slug' => 'dessert', 'position' => 8],
        ];

        foreach ($categories as $cat) {
            Category::updateOrCreate(
                ['store_id' => $store->id, 'slug' => $cat['slug']],
                ['name' => $cat['name'], 'position' => $cat['position'], 'is_active' => true]
            );
        }

        $this->command->info('  ✓ Categories seeded');
    }

    private function seedProducts(Store $store): void
    {
        $categories = Category::where('store_id', $store->id)->get()->keyBy('slug');

        $products = [
            // Nasi & Rice Bowl
            [
                'category' => 'nasi',
                'name' => 'Nasi Goreng Spesial',
                'description' => 'Nasi goreng dengan telur, ayam suwir, dan acar',
                'price' => 28000,
                'cost_price' => 15000,
                'stock_quantity' => 150,
                'image' => 'products/nasi_goreng_1766886292271.png',
            ],
            [
                'category' => 'nasi',
                'name' => 'Nasi Ayam Bakar',
                'description' => 'Nasi putih dengan ayam bakar kecap, lalapan, dan sambal',
                'price' => 32000,
                'cost_price' => 18000,
                'stock_quantity' => 100,
                'image' => 'products/nasi_ayam_bakar_1766886517321.png',
            ],
            [
                'category' => 'nasi',
                'name' => 'Gado-Gado',
                'description' => 'Sayuran segar dengan bumbu kacang, tahu, tempe, dan telur',
                'price' => 25000,
                'cost_price' => 12000,
                'stock_quantity' => 80,
                'image' => 'products/gado_gado_1766886585868.png',
            ],
            // Mie & Pasta
            [
                'category' => 'mie',
                'name' => 'Mie Ayam Bakso',
                'description' => 'Mie dengan topping ayam cincang dan bakso sapi',
                'price' => 22000,
                'cost_price' => 12000,
                'stock_quantity' => 120,
                'image' => 'products/mie_ayam_1766886311696.png',
            ],
            [
                'category' => 'mie',
                'name' => 'Mie Goreng Seafood',
                'description' => 'Mie goreng dengan udang, cumi, dan sayuran',
                'price' => 30000,
                'cost_price' => 16000,
                'stock_quantity' => 90,
                'image' => null,
            ],
            // Ayam & Daging
            [
                'category' => 'ayam',
                'name' => 'Ayam Geprek Sambal Matah',
                'description' => 'Ayam geprek crispy dengan sambal matah Bali',
                'price' => 28000,
                'cost_price' => 15000,
                'stock_quantity' => 100,
                'image' => 'products/ayam_geprek_1766886366540.png',
            ],
            [
                'category' => 'ayam',
                'name' => 'Sate Ayam Madura',
                'description' => '10 tusuk sate ayam dengan bumbu kacang dan lontong',
                'price' => 30000,
                'cost_price' => 16000,
                'stock_quantity' => 80,
                'image' => 'products/sate_ayam_1766886408617.png',
            ],
            // Sup & Soto
            [
                'category' => 'sup',
                'name' => 'Bakso Urat Spesial',
                'description' => 'Bakso urat, tahu, mie, dengan kuah kaldu sapi',
                'price' => 25000,
                'cost_price' => 13000,
                'stock_quantity' => 100,
                'image' => 'products/bakso_1766886393030.png',
            ],
            [
                'category' => 'sup',
                'name' => 'Soto Ayam Lamongan',
                'description' => 'Soto kuning dengan ayam suwir, soun, dan telur',
                'price' => 22000,
                'cost_price' => 11000,
                'stock_quantity' => 90,
                'image' => 'products/soto_ayam_1766886537027.png',
            ],
            // Kopi
            [
                'category' => 'kopi',
                'name' => 'Es Kopi Susu Gula Aren',
                'description' => 'Espresso, fresh milk, dan gula aren',
                'price' => 22000,
                'cost_price' => 8000,
                'stock_quantity' => 200,
                'image' => 'products/kopi_susu_1766886346563.png',
            ],
            [
                'category' => 'kopi',
                'name' => 'Cappuccino',
                'description' => 'Espresso dengan steam milk dan foam',
                'price' => 25000,
                'cost_price' => 9000,
                'stock_quantity' => 180,
                'image' => 'products/cappuccino_1766886440095.png',
            ],
            [
                'category' => 'kopi',
                'name' => 'Espresso',
                'description' => 'Double shot espresso',
                'price' => 18000,
                'cost_price' => 6000,
                'stock_quantity' => 200,
                'image' => 'products/espresso_1766886604765.png',
            ],
            [
                'category' => 'kopi',
                'name' => 'Matcha Latte',
                'description' => 'Premium matcha dengan steam milk',
                'price' => 28000,
                'cost_price' => 12000,
                'stock_quantity' => 150,
                'image' => 'products/matcha_latte_1766886552817.png',
            ],
            // Minuman Segar
            [
                'category' => 'minuman',
                'name' => 'Es Teh Manis',
                'description' => 'Teh manis segar dengan es',
                'price' => 8000,
                'cost_price' => 2000,
                'stock_quantity' => 300,
                'image' => 'products/es_teh_manis_1766886330446.png',
            ],
            [
                'category' => 'minuman',
                'name' => 'Es Jeruk Segar',
                'description' => 'Jeruk peras segar dengan es',
                'price' => 12000,
                'cost_price' => 4000,
                'stock_quantity' => 250,
                'image' => 'products/es_jeruk_1766886424293.png',
            ],
            [
                'category' => 'minuman',
                'name' => 'Jus Alpukat',
                'description' => 'Alpukat blend dengan susu dan coklat',
                'price' => 20000,
                'cost_price' => 10000,
                'stock_quantity' => 100,
                'image' => null,
            ],
            [
                'category' => 'minuman',
                'name' => 'Lemon Tea',
                'description' => 'Iced lemon tea segar',
                'price' => 12000,
                'cost_price' => 4000,
                'stock_quantity' => 200,
                'image' => null,
            ],
            // Snack & Camilan
            [
                'category' => 'snack',
                'name' => 'Pisang Goreng Coklat',
                'description' => 'Pisang goreng crispy dengan topping coklat',
                'price' => 15000,
                'cost_price' => 6000,
                'stock_quantity' => 120,
                'image' => 'products/pisang_goreng_1766886458721.png',
            ],
            [
                'category' => 'snack',
                'name' => 'Roti Bakar Coklat Keju',
                'description' => 'Roti panggang dengan isian coklat dan keju',
                'price' => 18000,
                'cost_price' => 7000,
                'stock_quantity' => 100,
                'image' => 'products/roti_bakar_1766886484742.png',
            ],
            [
                'category' => 'snack',
                'name' => 'Kentang Goreng',
                'description' => 'French fries dengan saus sambal dan mayo',
                'price' => 18000,
                'cost_price' => 8000,
                'stock_quantity' => 150,
                'image' => null,
            ],
            [
                'category' => 'snack',
                'name' => 'Cireng Bumbu Rujak',
                'description' => 'Cireng goreng dengan bumbu rujak pedas',
                'price' => 12000,
                'cost_price' => 4000,
                'stock_quantity' => 180,
                'image' => null,
            ],
            // Dessert
            [
                'category' => 'dessert',
                'name' => 'Es Campur',
                'description' => 'Es campur dengan cincau, kolang-kaling, dan buah',
                'price' => 18000,
                'cost_price' => 8000,
                'stock_quantity' => 100,
                'image' => 'products/es_campur_1766886501262.png',
            ],
            [
                'category' => 'dessert',
                'name' => 'Es Cendol',
                'description' => 'Cendol dengan gula merah dan santan',
                'price' => 15000,
                'cost_price' => 6000,
                'stock_quantity' => 120,
                'image' => null,
            ],
        ];

        $sku = 1;
        foreach ($products as $prod) {
            $catSlug = $prod['category'];
            unset($prod['category']);

            $skuCode = 'SKU' . str_pad($sku++, 4, '0', STR_PAD_LEFT);

            Product::updateOrCreate(
                ['store_id' => $store->id, 'sku' => $skuCode],
                [
                    'category_id' => $categories[$catSlug]->id ?? null,
                    'is_active' => true,
                    'track_stock' => true,
                    'low_stock_threshold' => 10,
                    ...$prod,
                ]
            );
        }

        $this->command->info('  ✓ Products seeded (' . count($products) . ' items)');
    }

    private function seedCustomers(Store $store): void
    {

        $customers = [
            ['name' => 'Ahmad Rizki', 'phone' => '081234567001', 'email' => 'ahmad.rizki@gmail.com', 'address' => 'Jl. Sudirman No. 12, Jakarta'],
            ['name' => 'Siti Nurhaliza', 'phone' => '081234567002', 'email' => 'siti.nur@yahoo.com', 'address' => 'Jl. Thamrin No. 45, Jakarta'],
            ['name' => 'Budi Santoso', 'phone' => '081234567003', 'email' => 'budi.santoso@gmail.com', 'address' => 'Jl. Gatot Subroto No. 78, Jakarta'],
            ['name' => 'Dewi Lestari', 'phone' => '081234567004', 'email' => 'dewi.lestari@gmail.com', 'address' => 'Jl. Rasuna Said No. 23, Jakarta'],
            ['name' => 'Eko Prasetyo', 'phone' => '081234567005', 'email' => 'eko.pras@hotmail.com', 'address' => 'Jl. HR Rasuna Said, Jakarta'],
            ['name' => 'Fitri Handayani', 'phone' => '081234567006', 'email' => 'fitri.h@gmail.com', 'address' => 'Jl. Kuningan No. 56, Jakarta'],
            ['name' => 'Gunawan Wijaya', 'phone' => '081234567007', 'email' => 'gunawan.w@gmail.com', 'address' => 'Jl. Casablanca No. 88, Jakarta'],
            ['name' => 'Hana Pertiwi', 'phone' => '081234567008', 'email' => 'hana.pertiwi@yahoo.com', 'address' => 'Jl. Kemang Raya No. 12, Jakarta'],
            ['name' => 'Irfan Hakim', 'phone' => '081234567009', 'email' => 'irfan.hakim@gmail.com', 'address' => 'Jl. Ampera Raya No. 34, Jakarta'],
            ['name' => 'Julia Perez', 'phone' => '081234567010', 'email' => 'julia.p@gmail.com', 'address' => 'Jl. Fatmawati No. 67, Jakarta'],
            ['name' => 'Krisna Murti', 'phone' => '081234567011', 'email' => 'krisna.m@gmail.com', 'address' => 'Jl. Cipete Raya No. 89, Jakarta'],
            ['name' => 'Linda Agustina', 'phone' => '081234567012', 'email' => 'linda.agustina@yahoo.com', 'address' => 'Jl. Melawai No. 21, Jakarta'],
            ['name' => 'Muhammad Fadli', 'phone' => '081234567013', 'email' => 'fadli.m@gmail.com', 'address' => 'Jl. Senopati No. 11, Jakarta'],
            ['name' => 'Nina Zatulini', 'phone' => '081234567014', 'email' => 'nina.z@gmail.com', 'address' => 'Jl. Gunawarman No. 45, Jakarta'],
            ['name' => 'Oscar Lawalata', 'phone' => '081234567015', 'email' => 'oscar.l@hotmail.com', 'address' => 'Jl. Wolter Monginsidi No. 23, Jakarta'],
            ['name' => 'Patricia Gunawan', 'phone' => '081234567016', 'email' => 'patricia.g@gmail.com', 'address' => 'Jl. Dharmawangsa No. 56, Jakarta'],
            ['name' => 'Qori Sandioriva', 'phone' => '081234567017', 'email' => 'qori.s@gmail.com', 'address' => 'Jl. Panglima Polim No. 78, Jakarta'],
            ['name' => 'Reza Rahardian', 'phone' => '081234567018', 'email' => 'reza.r@yahoo.com', 'address' => 'Jl. Radio Dalam No. 90, Jakarta'],
            ['name' => 'Sari Yanti', 'phone' => '081234567019', 'email' => 'sari.yanti@gmail.com', 'address' => 'Jl. Benda No. 12, Tangerang'],
            ['name' => 'Tono Sucipto', 'phone' => '081234567020', 'email' => 'tono.s@gmail.com', 'address' => 'Jl. Cilandak No. 34, Jakarta'],
        ];

        foreach ($customers as $i => $cust) {
            Customer::updateOrCreate(
                ['store_id' => $store->id, 'phone' => $cust['phone']],
                [
                    'name' => $cust['name'],
                    'email' => $cust['email'],
                    'address' => $cust['address'],
                    'loyalty_points' => rand(0, 5000),
                    'total_spent' => rand(100000, 5000000),
                    'total_transactions' => rand(1, 50),
                ]
            );
        }

        $this->command->info('  ✓ Customers seeded (' . count($customers) . ' customers)');
    }

    private function seedSuppliers(Store $store): void
    {

        $suppliers = [
            ['name' => 'PT. Sumber Pangan Nusantara', 'contact_person' => 'Budi Hartono', 'phone' => '021-5551234', 'email' => 'budi@sumberpangan.co.id', 'address' => 'Jl. Industri Raya No.45, Tangerang', 'category' => 'Bahan Makanan'],
            ['name' => 'CV. Sayur Segar Indonesia', 'contact_person' => 'Siti Rahayu', 'phone' => '021-5552345', 'email' => 'siti@sayursegar.com', 'address' => 'Pasar Induk Kramat Jati, Jakarta', 'category' => 'Sayuran'],
            ['name' => 'PT. Daging Prima Sejahtera', 'contact_person' => 'Ahmad Fauzi', 'phone' => '021-5553456', 'email' => 'ahmad@dagingprima.co.id', 'address' => 'Jl. Raya Bogor KM.25, Depok', 'category' => 'Daging & Ayam'],
            ['name' => 'Toko Bumbu Lengkap', 'contact_person' => 'Lina Wijaya', 'phone' => '021-5554567', 'email' => 'lina@bumbulengkap.com', 'address' => 'Pasar Senen Blok C No.12, Jakarta', 'category' => 'Bumbu & Rempah'],
            ['name' => 'PT. Kopi Nusantara Abadi', 'contact_person' => 'Rizky Pratama', 'phone' => '021-5555678', 'email' => 'rizky@kopinusantara.id', 'address' => 'Jl. Kopi Raya No.8, Bandung', 'category' => 'Kopi & Teh'],
            ['name' => 'CV. Minuman Segar Jaya', 'contact_person' => 'Diana Putri', 'phone' => '021-5556789', 'email' => 'diana@minumansegar.com', 'address' => 'Jl. Beverages No.56, Bekasi', 'category' => 'Minuman'],
            ['name' => 'PT. Packaging Solutions Indonesia', 'contact_person' => 'Eko Susanto', 'phone' => '021-5557890', 'email' => 'eko@packindo.co.id', 'address' => 'Kawasan MM2100, Cikarang', 'category' => 'Packaging'],
            ['name' => 'Toko Alat Dapur Modern', 'contact_person' => 'Nur Hidayah', 'phone' => '021-5558901', 'email' => 'nur@alatdapur.com', 'address' => 'Jl. Mangga Dua No.123, Jakarta', 'category' => 'Peralatan'],
        ];

        foreach ($suppliers as $supp) {
            Supplier::updateOrCreate(
                ['store_id' => $store->id, 'phone' => $supp['phone']],
                [
                    'name' => $supp['name'],
                    'contact_person' => $supp['contact_person'],
                    'email' => $supp['email'],
                    'address' => $supp['address'],
                    'category' => $supp['category'],
                    'is_active' => true,
                    'total_orders' => rand(5, 50),
                    'total_value' => rand(5000000, 100000000),
                ]
            );
        }

        $this->command->info('  ✓ Suppliers seeded (' . count($suppliers) . ' suppliers)');
    }

    private function seedTables(Store $store): void
    {
        Table::where('store_id', $store->id)->delete();

        for ($i = 1; $i <= 15; $i++) {
            Table::create([
                'store_id' => $store->id,
                'name' => 'Meja ' . $i,
                'capacity' => $i <= 5 ? 2 : ($i <= 10 ? 4 : 6),
                'zone' => $i <= 5 ? 'Indoor' : ($i <= 10 ? 'Outdoor' : 'VIP'),
                'status' => 'available',
                'position_x' => ($i - 1) % 5 * 100,
                'position_y' => floor(($i - 1) / 5) * 100,
                'is_active' => true,
            ]);
        }

        $this->command->info('  ✓ Tables seeded (15 tables)');
    }

    private function seedDiscounts(Store $store): void
    {
        Discount::where('store_id', $store->id)->delete();

        $discounts = [
            ['code' => 'WELCOME10', 'name' => 'Welcome Discount 10%', 'type' => 'percentage', 'value' => 10, 'min_order' => 50000, 'max_discount' => 25000],
            ['code' => 'HEMAT20K', 'name' => 'Potongan Rp 20.000', 'type' => 'fixed', 'value' => 20000, 'min_order' => 100000, 'max_discount' => 20000],
            ['code' => 'WEEKDAY15', 'name' => 'Weekday Special 15%', 'type' => 'percentage', 'value' => 15, 'min_order' => 75000, 'max_discount' => 30000],
            ['code' => 'MEMBER25', 'name' => 'Member Discount 25%', 'type' => 'percentage', 'value' => 25, 'min_order' => 100000, 'max_discount' => 50000],
            ['code' => 'FLASH50K', 'name' => 'Flash Sale Rp 50.000', 'type' => 'fixed', 'value' => 50000, 'min_order' => 200000, 'max_discount' => 50000],
        ];

        foreach ($discounts as $disc) {
            Discount::create([
                'store_id' => $store->id,
                'is_active' => true,
                'start_date' => now()->subDays(30),
                'end_date' => now()->addDays(60),
                'usage_limit' => rand(50, 200),
                'usage_count' => rand(0, 30),
                ...$disc,
            ]);
        }

        $this->command->info('  ✓ Discounts seeded (' . count($discounts) . ' vouchers)');
    }

    private function seedOrders(Store $store): void
    {
        $this->command->info('  ⏳ Seeding orders (this may take a while)...');

        $users = User::where('store_id', $store->id)->get();
        $customers = Customer::where('store_id', $store->id)->get();
        $products = Product::where('store_id', $store->id)->get();

        if ($users->isEmpty() || $products->isEmpty()) {
            $this->command->warn('  ⚠ Skipping orders: No users or products found');
            return;
        }

        // Generate orders for last 30 days
        $orderCount = 0;
        for ($day = 30; $day >= 0; $day--) {
            $date = Carbon::now()->subDays($day);
            $ordersPerDay = rand(15, 40);

            for ($i = 0; $i < $ordersPerDay; $i++) {
                $orderTime = $date->copy()->setTime(rand(8, 21), rand(0, 59));
                $customer = rand(0, 100) > 30 ? $customers->random() : null;

                // Random products for this order
                $orderProducts = $products->random(rand(1, 5));
                $subtotal = 0;
                $items = [];

                foreach ($orderProducts as $product) {
                    $qty = rand(1, 3);
                    $price = $product->price;
                    $itemTotal = $price * $qty;
                    $subtotal += $itemTotal;

                    $items[] = [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'discount_amount' => 0,
                        'tax_amount' => 0,
                        'subtotal' => $itemTotal,
                    ];
                }

                // Apply discount randomly
                $discountAmount = 0;
                if (rand(0, 100) < 20) {
                    $discountAmount = min($subtotal * 0.1, 25000);
                }

                $taxRate = 0.11;
                $taxAmount = ($subtotal - $discountAmount) * $taxRate;
                $total = $subtotal - $discountAmount + $taxAmount;

                $orderTypes = ['dine-in', 'dine-in', 'dine-in', 'takeaway', 'delivery'];
                $orderType = $orderTypes[array_rand($orderTypes)];
                $paidAmount = ceil($total / 10000) * 10000;

                $order = Order::create([
                    'store_id' => $store->id,
                    'user_id' => $users->random()->id,
                    'customer_id' => $customer?->id,
                    'order_number' => 'ORD-' . $orderTime->format('Ymd') . '-' . str_pad($orderCount + 1, 4, '0', STR_PAD_LEFT),
                    'order_type' => $orderType,
                    'status' => 'completed',
                    'payment_status' => 'paid',
                    'subtotal' => $subtotal,
                    'discount_amount' => $discountAmount,
                    'tax_amount' => $taxAmount,
                    'service_charge' => 0,
                    'total' => $total,
                    'paid_amount' => $paidAmount,
                    'change_amount' => $paidAmount - $total,
                    'notes' => null,
                    'created_at' => $orderTime,
                    'updated_at' => $orderTime,
                ]);

                foreach ($items as $item) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        ...$item,
                    ]);
                }

                $orderCount++;
            }
        }

        $this->command->info("  ✓ Orders seeded ($orderCount orders)");
    }
}
