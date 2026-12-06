<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StoreSwitcherController extends Controller
{
    public function switch(Request $request)
    {
        $validated = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
        ]);

        $user = $request->user();
        $targetId = (int) $validated['store_id'];
        $target = $user->accessibleStores()->firstWhere('id', $targetId);

        if (!$target) {
            abort(403, 'Anda tidak memiliki akses ke outlet tersebut.');
        }

        $user->forceFill(['store_id' => $target->id])->save();

        ActivityLogger::log('store', 'switched', "Pindah outlet aktif ke {$target->name}", $target, [
            'store_id' => $target->id,
        ], $user);

        return redirect()->route('dashboard')->with('success', "Outlet aktif diganti ke {$target->name}.");
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $created = DB::transaction(function () use ($user, $validated) {
            $baseSlug = Str::slug($validated['name']) ?: 'outlet';
            $slug = $baseSlug;
            $n = 2;
            while (Store::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$n}";
                $n++;
            }

            $current = $user->store;
            $store = Store::create([
                'name' => $validated['name'],
                'slug' => $slug,
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'currency' => $current?->currency ?? 'IDR',
                'timezone' => $current?->timezone ?? 'Asia/Jakarta',
                'tax_rate' => $current?->tax_rate ?? 0,
                'service_charge' => $current?->service_charge ?? 0,
                'settings' => $current?->settings ?? Store::defaultSettings(),
                'is_active' => true,
            ]);

            $roleName = $user->roles->first()?->name ?? 'owner';
            if ($current) {
                $user->stores()->syncWithoutDetaching([
                    $current->id => ['role_name' => $roleName, 'is_default' => true],
                ]);
            }
            $user->stores()->syncWithoutDetaching([
                $store->id => ['role_name' => $roleName, 'is_default' => false],
            ]);

            return $store;
        });

        ActivityLogger::log('store', 'created', "Membuat outlet baru {$created->name}", $created, [], $user);

        return back()->with('success', "Outlet {$created->name} berhasil ditambahkan.");
    }
}
