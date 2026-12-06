<?php

namespace App\Http\Controllers\Mobile;

use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerController
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $store = $request->user()->store;
        $search = trim((string) ($validated['search'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 30);

        $customers = Customer::where('store_id', $store->id)
            ->when($search !== '', fn ($query) => $query->search($search))
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Customer $customer) => $this->serialize($customer))
            ->values();

        return response()->json([
            'data' => $customers,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $store = $request->user()->store;
        $phone = isset($validated['phone']) ? trim($validated['phone']) : null;
        $phone = $phone === '' ? null : $phone;
        $email = isset($validated['email']) ? trim($validated['email']) : null;
        $email = $email === '' ? null : $email;

        if ($phone !== null && Customer::where('store_id', $store->id)->where('phone', $phone)->exists()) {
            throw ValidationException::withMessages([
                'phone' => ['Nomor HP sudah terdaftar untuk pelanggan lain di toko ini.'],
            ]);
        }

        $customer = Customer::create([
            'store_id' => $store->id,
            'name' => trim($validated['name']),
            'phone' => $phone,
            'email' => $email,
            'notes' => isset($validated['notes']) ? trim($validated['notes']) : null,
            'total_transactions' => 0,
            'total_spent' => 0,
            'loyalty_points' => 0,
        ]);

        return response()->json([
            'data' => $this->serialize($customer),
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'email' => $customer->email,
            'loyalty_points' => (int) $customer->loyalty_points,
            'tier' => $customer->tier,
            'total_transactions' => (int) $customer->total_transactions,
            'total_spent' => (float) $customer->total_spent,
        ];
    }
}
