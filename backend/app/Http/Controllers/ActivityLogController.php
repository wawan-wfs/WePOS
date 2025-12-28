<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    /**
     * Display activity logs
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $filter = $request->get('type', '');

        // Sample activity logs (would come from DB using spatie/laravel-activitylog)
        $activities = [
            [
                'id' => 1,
                'type' => 'order',
                'description' => 'Membuat order baru',
                'subject_type' => 'Order',
                'subject_id' => 1,
                'subject_name' => '#ORD-2024001',
                'causer_name' => 'Admin User',
                'causer_id' => 1,
                'properties' => ['total' => 125000],
                'created_at' => now()->subMinutes(10)->toISOString(),
            ],
            [
                'id' => 2,
                'type' => 'product',
                'description' => 'Memperbarui produk',
                'subject_type' => 'Product',
                'subject_id' => 5,
                'subject_name' => 'Nasi Goreng Spesial',
                'causer_name' => 'Admin User',
                'causer_id' => 1,
                'properties' => ['old_price' => 25000, 'new_price' => 28000],
                'created_at' => now()->subMinutes(45)->toISOString(),
            ],
            [
                'id' => 3,
                'type' => 'stock',
                'description' => 'Menyesuaikan stok',
                'subject_type' => 'Product',
                'subject_id' => 3,
                'subject_name' => 'Kopi Arabica',
                'causer_name' => 'Admin User',
                'causer_id' => 1,
                'properties' => ['adjustment' => -10, 'reason' => 'Expired'],
                'created_at' => now()->subHours(2)->toISOString(),
            ],
            [
                'id' => 4,
                'type' => 'shift',
                'description' => 'Membuka shift',
                'subject_type' => 'Shift',
                'subject_id' => 12,
                'subject_name' => 'Shift #12',
                'causer_name' => 'Cashier User',
                'causer_id' => 2,
                'properties' => ['opening_cash' => 500000],
                'created_at' => now()->subHours(4)->toISOString(),
            ],
            [
                'id' => 5,
                'type' => 'employee',
                'description' => 'Menambah karyawan baru',
                'subject_type' => 'User',
                'subject_id' => 5,
                'subject_name' => 'John Doe',
                'causer_name' => 'Admin User',
                'causer_id' => 1,
                'properties' => ['role' => 'cashier'],
                'created_at' => now()->subDays(1)->toISOString(),
            ],
            [
                'id' => 6,
                'type' => 'customer',
                'description' => 'Menambah poin loyalitas',
                'subject_type' => 'Customer',
                'subject_id' => 10,
                'subject_name' => 'Budi Santoso',
                'causer_name' => 'Admin User',
                'causer_id' => 1,
                'properties' => ['points' => 500],
                'created_at' => now()->subDays(2)->toISOString(),
            ],
        ];

        // Filter by type
        if ($filter) {
            $activities = array_filter($activities, fn($a) => $a['type'] === $filter);
        }

        $activityTypes = ['order', 'product', 'stock', 'shift', 'employee', 'customer'];

        return Inertia::render('ActivityLog/Index', [
            'activities' => array_values($activities),
            'activityTypes' => $activityTypes,
            'currentFilter' => $filter,
        ]);
    }
}
