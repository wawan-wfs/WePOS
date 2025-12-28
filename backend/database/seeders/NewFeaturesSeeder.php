<?php

namespace Database\Seeders;

use App\Models\Discount;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\Store;
use Illuminate\Database\Seeder;

class NewFeaturesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $store = Store::first();
        if (!$store)
            return;

        // Seed Tables
        $tables = [
            ['name' => 'Meja 1', 'capacity' => 4, 'zone' => 'Indoor', 'position_x' => 0, 'position_y' => 0],
            ['name' => 'Meja 2', 'capacity' => 4, 'zone' => 'Indoor', 'position_x' => 1, 'position_y' => 0],
            ['name' => 'Meja 3', 'capacity' => 4, 'zone' => 'Indoor', 'position_x' => 2, 'position_y' => 0],
            ['name' => 'Meja 4', 'capacity' => 6, 'zone' => 'Indoor', 'position_x' => 0, 'position_y' => 1],
            ['name' => 'Meja 5', 'capacity' => 6, 'zone' => 'Indoor', 'position_x' => 1, 'position_y' => 1],
            ['name' => 'Meja 6', 'capacity' => 2, 'zone' => 'Indoor', 'position_x' => 2, 'position_y' => 1],
            ['name' => 'Meja 7', 'capacity' => 4, 'zone' => 'Outdoor', 'position_x' => 0, 'position_y' => 2],
            ['name' => 'Meja 8', 'capacity' => 4, 'zone' => 'Outdoor', 'position_x' => 1, 'position_y' => 2],
            ['name' => 'VIP 1', 'capacity' => 8, 'zone' => 'VIP', 'position_x' => 0, 'position_y' => 3],
            ['name' => 'VIP 2', 'capacity' => 10, 'zone' => 'VIP', 'position_x' => 1, 'position_y' => 3],
        ];

        foreach ($tables as $tableData) {
            Table::firstOrCreate(
                ['store_id' => $store->id, 'name' => $tableData['name']],
                $tableData
            );
        }

        // Seed Discounts
        $discounts = [
            [
                'name' => 'Diskon Tahun Baru',
                'code' => 'NEWYEAR2025',
                'type' => 'percentage',
                'value' => 15,
                'min_order' => 100000,
                'max_discount' => 50000,
                'start_date' => '2025-01-01',
                'end_date' => '2025-01-15',
            ],
            [
                'name' => 'Member Discount',
                'code' => 'MEMBER10',
                'type' => 'percentage',
                'value' => 10,
                'min_order' => 50000,
            ],
            [
                'name' => 'Potongan 25rb',
                'code' => 'HEMAT25K',
                'type' => 'fixed',
                'value' => 25000,
                'min_order' => 150000,
            ],
        ];

        foreach ($discounts as $discountData) {
            Discount::firstOrCreate(
                ['store_id' => $store->id, 'code' => $discountData['code']],
                ['store_id' => $store->id, ...$discountData]
            );
        }

        // Seed Suppliers
        $suppliers = [
            [
                'name' => 'PT Sumber Jaya',
                'contact_person' => 'Budi Hartono',
                'phone' => '021-5551234',
                'email' => 'budi@sumberjaya.com',
                'address' => 'Jl. Industri No. 45, Jakarta',
                'category' => 'Bahan Baku',
            ],
            [
                'name' => 'CV Berkah Abadi',
                'contact_person' => 'Siti Aminah',
                'phone' => '031-6789012',
                'email' => 'siti@berkah.co.id',
                'address' => 'Jl. Perdagangan No. 12, Surabaya',
                'category' => 'Packaging',
            ],
            [
                'name' => 'UD Makmur Sentosa',
                'contact_person' => 'Agus Wijaya',
                'phone' => '0812-3456-7890',
                'email' => 'agus@makmur.id',
                'address' => 'Jl. Pasar Baru No. 8, Bandung',
                'category' => 'Peralatan',
            ],
        ];

        foreach ($suppliers as $supplierData) {
            Supplier::firstOrCreate(
                ['store_id' => $store->id, 'name' => $supplierData['name']],
                ['store_id' => $store->id, ...$supplierData]
            );
        }

        $this->command->info('New features seeded successfully!');
    }
}
