<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Modifier;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\Store;
use App\Models\Tax;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Create permissions
        $this->createPermissions();

        // Create roles
        $this->createRoles();

        // Create store
        $store = Store::create([
            'name' => 'WePOS Demo Store',
            'slug' => 'wepos-demo-store',
            'address' => 'Jl. Contoh No. 123, Jakarta',
            'phone' => '021-12345678',
            'email' => 'store@wepos.test',
            'currency' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'settings' => Store::defaultSettings(),
        ]);

        // Create users
        $this->createUsers($store);

        // Create taxes
        $this->createTaxes($store);

        // Create categories and products
        $this->createCatalog($store);

        // Create modifiers
        $this->createModifiers($store);

        // Create sample customers
        $this->createCustomers($store);
    }

    private function createPermissions(): void
    {
        $permissions = [
            // Dashboard
            'view_dashboard',

            // POS
            'access_pos',
            'create_order',
            'void_order',
            'apply_discount',
            'manage_discounts',

            // Products
            'view_products',
            'create_products',
            'edit_products',
            'delete_products',

            // Categories
            'view_categories',
            'manage_categories',

            // Inventory
            'view_inventory',
            'manage_inventory',
            'stock_adjustment',
            'stock_opname',

            // Orders
            'view_orders',
            'manage_orders',
            'refund_orders',

            // Shifts
            'manage_shifts',
            'view_all_shifts',

            // Customers
            'view_customers',
            'manage_customers',

            // Reports
            'view_reports',
            'export_reports',

            // Settings
            'manage_settings',
            'manage_store',

            // Users
            'view_users',
            'manage_users',
            'manage_roles',

            // Finance
            'view_finance',
            'manage_expenses',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    private function createRoles(): void
    {
        // Owner - full access
        $owner = Role::firstOrCreate(['name' => 'owner', 'guard_name' => 'web']);
        $owner->givePermissionTo(Permission::all());

        // Manager
        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $manager->givePermissionTo([
            'view_dashboard',
            'access_pos',
            'create_order',
            'void_order',
            'apply_discount',
            'manage_discounts',
            'view_products',
            'create_products',
            'edit_products',
            'view_categories',
            'manage_categories',
            'view_inventory',
            'manage_inventory',
            'stock_adjustment',
            'view_orders',
            'manage_orders',
            'refund_orders',
            'manage_shifts',
            'view_all_shifts',
            'view_customers',
            'manage_customers',
            'view_reports',
            'export_reports',
        ]);

        // Cashier
        $cashier = Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        $cashier->givePermissionTo([
            'view_dashboard',
            'access_pos',
            'create_order',
            'apply_discount',
            'view_products',
            'view_orders',
            'manage_shifts',
            'view_customers',
        ]);

        // Inventory
        $inventory = Role::firstOrCreate(['name' => 'inventory', 'guard_name' => 'web']);
        $inventory->givePermissionTo([
            'view_dashboard',
            'view_products',
            'create_products',
            'edit_products',
            'view_categories',
            'manage_categories',
            'view_inventory',
            'manage_inventory',
            'stock_adjustment',
            'stock_opname',
        ]);

        // Finance
        $finance = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $finance->givePermissionTo([
            'view_dashboard',
            'view_orders',
            'view_all_shifts',
            'view_reports',
            'export_reports',
            'view_finance',
            'manage_expenses',
        ]);

        // Viewer
        $viewer = Role::firstOrCreate(['name' => 'viewer', 'guard_name' => 'web']);
        $viewer->givePermissionTo([
            'view_dashboard',
            'view_products',
            'view_orders',
            'view_customers',
        ]);
    }

    private function createUsers(Store $store): void
    {
        // Owner
        $owner = User::create([
            'store_id' => $store->id,
            'name' => 'Owner Demo',
            'email' => 'owner@wepos.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $owner->assignRole('owner');

        // Manager
        $manager = User::create([
            'store_id' => $store->id,
            'name' => 'Manager Demo',
            'email' => 'manager@wepos.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $manager->assignRole('manager');

        // Cashier
        $cashier = User::create([
            'store_id' => $store->id,
            'name' => 'Kasir Demo',
            'email' => 'cashier@wepos.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $cashier->assignRole('cashier');
    }

    private function createTaxes(Store $store): void
    {
        Tax::create([
            'store_id' => $store->id,
            'name' => 'PPN 11%',
            'rate' => 11.00,
            'type' => 'exclusive',
            'is_default' => true,
            'is_active' => true,
        ]);

        Tax::create([
            'store_id' => $store->id,
            'name' => 'Service 5%',
            'rate' => 5.00,
            'type' => 'exclusive',
            'is_default' => false,
            'is_active' => true,
        ]);
    }

    private function createCatalog(Store $store): void
    {
        // Categories
        $makanan = Category::create([
            'store_id' => $store->id,
            'name' => 'Makanan',
            'slug' => 'makanan',
            'position' => 1,
        ]);

        $minuman = Category::create([
            'store_id' => $store->id,
            'name' => 'Minuman',
            'slug' => 'minuman',
            'position' => 2,
        ]);

        $snack = Category::create([
            'store_id' => $store->id,
            'name' => 'Snack',
            'slug' => 'snack',
            'position' => 3,
        ]);

        // Products - Makanan
        $products = [
            [
                'category_id' => $makanan->id,
                'name' => 'Nasi Goreng Special',
                'image' => 'products/nasi-goreng-special.jpg',
                'price' => 25000,
                'cost_price' => 15000,
                'stock_quantity' => 100,
            ],
            [
                'category_id' => $makanan->id,
                'name' => 'Mie Goreng',
                'image' => 'products/mie-goreng.jpg',
                'price' => 20000,
                'cost_price' => 12000,
                'stock_quantity' => 100,
            ],
            [
                'category_id' => $makanan->id,
                'name' => 'Ayam Geprek',
                'image' => 'products/ayam-geprek.jpg',
                'price' => 22000,
                'cost_price' => 14000,
                'stock_quantity' => 80,
            ],
            [
                'category_id' => $makanan->id,
                'name' => 'Ayam Bakar',
                'image' => 'products/ayam-bakar.jpg',
                'price' => 28000,
                'cost_price' => 18000,
                'stock_quantity' => 50,
            ],
            [
                'category_id' => $makanan->id,
                'name' => 'Sate Ayam (10 tusuk)',
                'image' => 'products/sate-ayam.jpg',
                'price' => 25000,
                'cost_price' => 15000,
                'stock_quantity' => 60,
            ],
            // Minuman
            [
                'category_id' => $minuman->id,
                'name' => 'Es Teh Manis',
                'image' => 'products/es-teh-manis.jpg',
                'price' => 5000,
                'cost_price' => 2000,
                'stock_quantity' => 200,
            ],
            [
                'category_id' => $minuman->id,
                'name' => 'Es Jeruk',
                'image' => 'products/es-jeruk.jpg',
                'price' => 8000,
                'cost_price' => 4000,
                'stock_quantity' => 150,
            ],
            [
                'category_id' => $minuman->id,
                'name' => 'Kopi Susu',
                'image' => 'products/kopi-susu.jpg',
                'price' => 15000,
                'cost_price' => 7000,
                'stock_quantity' => 100,
            ],
            [
                'category_id' => $minuman->id,
                'name' => 'Jus Alpukat',
                'image' => 'products/jus-alpukat.jpg',
                'price' => 18000,
                'cost_price' => 10000,
                'stock_quantity' => 80,
            ],
            [
                'category_id' => $minuman->id,
                'name' => 'Air Mineral',
                'image' => 'products/air-mineral.jpg',
                'price' => 5000,
                'cost_price' => 2500,
                'stock_quantity' => 300,
            ],
            // Snack
            [
                'category_id' => $snack->id,
                'name' => 'Kentang Goreng',
                'image' => 'products/kentang-goreng.jpg',
                'price' => 15000,
                'cost_price' => 8000,
                'stock_quantity' => 100,
            ],
            [
                'category_id' => $snack->id,
                'name' => 'Tahu Crispy',
                'image' => 'products/tahu-crispy.jpg',
                'price' => 12000,
                'cost_price' => 5000,
                'stock_quantity' => 120,
            ],
            [
                'category_id' => $snack->id,
                'name' => 'Pisang Goreng',
                'image' => 'products/pisang-goreng.svg',
                'price' => 10000,
                'cost_price' => 4000,
                'stock_quantity' => 100,
            ],
        ];

        foreach ($products as $productData) {
            if (! app()->runningUnitTests() && ! empty($productData['image'])) {
                $asset = database_path('seeders/assets/'.$productData['image']);
                if (is_file($asset) && ! Storage::disk('public')->exists($productData['image'])) {
                    Storage::disk('public')->put($productData['image'], (string) file_get_contents($asset));
                }
            }

            Product::create([
                'store_id' => $store->id,
                ...$productData,
            ]);
        }
    }

    private function createModifiers(Store $store): void
    {
        // Level Pedas
        $pedas = Modifier::create([
            'store_id' => $store->id,
            'name' => 'Level Pedas',
            'is_required' => false,
            'min_selections' => 0,
            'max_selections' => 1,
        ]);

        ModifierOption::create(['modifier_id' => $pedas->id, 'name' => 'Tidak Pedas', 'price' => 0, 'position' => 1]);
        ModifierOption::create(['modifier_id' => $pedas->id, 'name' => 'Pedas Sedikit', 'price' => 0, 'position' => 2]);
        ModifierOption::create(['modifier_id' => $pedas->id, 'name' => 'Pedas Sedang', 'price' => 0, 'position' => 3]);
        ModifierOption::create(['modifier_id' => $pedas->id, 'name' => 'Pedas Banget', 'price' => 0, 'position' => 4]);

        // Extra Topping
        $topping = Modifier::create([
            'store_id' => $store->id,
            'name' => 'Extra Topping',
            'is_required' => false,
            'min_selections' => 0,
            'max_selections' => 5,
        ]);

        ModifierOption::create(['modifier_id' => $topping->id, 'name' => 'Extra Telur', 'price' => 5000, 'position' => 1]);
        ModifierOption::create(['modifier_id' => $topping->id, 'name' => 'Extra Ayam', 'price' => 8000, 'position' => 2]);
        ModifierOption::create(['modifier_id' => $topping->id, 'name' => 'Extra Keju', 'price' => 5000, 'position' => 3]);
        ModifierOption::create(['modifier_id' => $topping->id, 'name' => 'Extra Sayur', 'price' => 3000, 'position' => 4]);

        // Ice Level
        $ice = Modifier::create([
            'store_id' => $store->id,
            'name' => 'Level Es',
            'is_required' => false,
            'min_selections' => 0,
            'max_selections' => 1,
        ]);

        ModifierOption::create(['modifier_id' => $ice->id, 'name' => 'Normal', 'price' => 0, 'is_default' => true, 'position' => 1]);
        ModifierOption::create(['modifier_id' => $ice->id, 'name' => 'Less Ice', 'price' => 0, 'position' => 2]);
        ModifierOption::create(['modifier_id' => $ice->id, 'name' => 'No Ice', 'price' => 0, 'position' => 3]);

        // Sugar Level
        $sugar = Modifier::create([
            'store_id' => $store->id,
            'name' => 'Level Gula',
            'is_required' => false,
            'min_selections' => 0,
            'max_selections' => 1,
        ]);

        ModifierOption::create(['modifier_id' => $sugar->id, 'name' => 'Normal', 'price' => 0, 'is_default' => true, 'position' => 1]);
        ModifierOption::create(['modifier_id' => $sugar->id, 'name' => 'Less Sugar', 'price' => 0, 'position' => 2]);
        ModifierOption::create(['modifier_id' => $sugar->id, 'name' => 'No Sugar', 'price' => 0, 'position' => 3]);
    }

    private function createCustomers(Store $store): void
    {
        $customers = [
            ['name' => 'John Doe', 'phone' => '081234567890', 'email' => 'john@example.com'],
            ['name' => 'Jane Smith', 'phone' => '081234567891', 'email' => 'jane@example.com'],
            ['name' => 'Bob Wilson', 'phone' => '081234567892', 'email' => 'bob@example.com'],
            ['name' => 'Alice Brown', 'phone' => '081234567893', 'email' => 'alice@example.com'],
            ['name' => 'Charlie Davis', 'phone' => '081234567894', 'email' => 'charlie@example.com'],
        ];

        foreach ($customers as $customer) {
            Customer::create([
                'store_id' => $store->id,
                ...$customer,
            ]);
        }
    }
}
