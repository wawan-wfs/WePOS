<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /**
     * Display settings index
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $store = $user->store;

        return Inertia::render('Settings/Index', [
            'store' => $store,
        ]);
    }

    /**
     * Display store settings
     */
    public function store(Request $request): Response
    {
        $user = $request->user();
        $store = $user->store;

        return Inertia::render('Settings/Store', [
            'store' => $store,
        ]);
    }

    /**
     * Update store settings
     */
    public function updateStore(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'service_charge' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'currency' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'kitchen_display_enabled' => ['nullable', 'boolean'],
            'service_charge_enabled' => ['nullable', 'boolean'],
            'tax_enabled' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $store = $user->store;

        // Separate settings from main store fields
        $settings = $store->settings ?? [];

        if (isset($validated['kitchen_display_enabled'])) {
            $settings['kitchen_display_enabled'] = $validated['kitchen_display_enabled'];
            unset($validated['kitchen_display_enabled']);
        }

        if (isset($validated['service_charge_enabled'])) {
            $settings['service_charge_enabled'] = $validated['service_charge_enabled'];
            unset($validated['service_charge_enabled']);
        }

        if (isset($validated['tax_enabled'])) {
            $settings['tax_enabled'] = $validated['tax_enabled'];
            unset($validated['tax_enabled']);
        }

        $store->settings = $settings;
        $store->fill($validated);
        $store->save();

        return back()->with('success', 'Pengaturan toko berhasil diperbarui.');
    }

    /**
     * Display receipt settings
     */
    public function receipt(Request $request): Response
    {
        $user = $request->user();
        $store = $user->store;

        return Inertia::render('Settings/Receipt', [
            'store' => $store,
        ]);
    }

    /**
     * Update receipt settings
     */
    public function updateReceipt(Request $request)
    {
        $validated = $request->validate([
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'string', 'max:500'],
            'show_logo' => ['boolean'],
        ]);

        $user = $request->user();
        $store = $user->store;

        $store->update($validated);

        return back()->with('success', 'Pengaturan struk berhasil diperbarui.');
    }

    /**
     * Display tax settings
     */
    public function tax(Request $request): Response
    {
        $user = $request->user();
        $store = $user->store;
        $taxes = \App\Models\Tax::where('store_id', $store->id)->get();

        return Inertia::render('Settings/Tax', [
            'store' => $store,
            'taxes' => $taxes,
        ]);
    }

    /**
     * Store tax
     */
    public function storeTax(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'type' => ['required', 'in:inclusive,exclusive'],
            'is_default' => ['boolean'],
        ]);

        $user = $request->user();

        \App\Models\Tax::create([
            'store_id' => $user->store_id,
            ...$validated,
            'is_active' => true,
        ]);

        return back()->with('success', 'Pajak berhasil ditambahkan.');
    }

    /**
     * Update tax
     */
    public function updateTax(Request $request, \App\Models\Tax $tax)
    {
        $user = $request->user();
        if ($tax->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'type' => ['required', 'in:inclusive,exclusive'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $tax->update($validated);

        return back()->with('success', 'Pajak berhasil diperbarui.');
    }

    /**
     * Delete tax
     */
    public function destroyTax(Request $request, \App\Models\Tax $tax)
    {
        $user = $request->user();
        if ($tax->store_id !== $user->store_id) {
            abort(403);
        }

        $tax->delete();

        return back()->with('success', 'Pajak berhasil dihapus.');
    }

    /**
     * Display notification settings
     */
    public function notifications(Request $request): Response
    {
        $user = $request->user();
        $store = $user->store;

        return Inertia::render('Settings/Notifications', [
            'store' => $store,
            'settings' => $store->settings ?? [],
        ]);
    }

    /**
     * Update notification settings
     */
    public function updateNotifications(Request $request)
    {
        $validated = $request->validate([
            'email_notifications' => ['boolean'],
            'low_stock_alert' => ['boolean'],
            'daily_report' => ['boolean'],
            'shift_report' => ['boolean'],
        ]);

        $user = $request->user();
        $store = $user->store;

        $settings = $store->settings ?? [];
        $settings['notifications'] = $validated;
        $store->settings = $settings;
        $store->save();

        return back()->with('success', 'Pengaturan notifikasi berhasil diperbarui.');
    }

    /**
     * Display appearance settings
     */
    public function appearance(Request $request): Response
    {
        $user = $request->user();
        $store = $user->store;

        return Inertia::render('Settings/Appearance', [
            'store' => $store,
            'settings' => $store->settings ?? [],
        ]);
    }

    /**
     * Update appearance settings
     */
    public function updateAppearance(Request $request)
    {
        $validated = $request->validate([
            'theme' => ['string', 'in:dark,light,auto'],
            'primary_color' => ['nullable', 'string', 'max:20'],
            'sidebar_compact' => ['boolean'],
        ]);

        $user = $request->user();
        $store = $user->store;

        $settings = $store->settings ?? [];
        $settings['appearance'] = $validated;
        $store->settings = $settings;
        $store->save();

        return back()->with('success', 'Pengaturan tampilan berhasil diperbarui.');
    }
}
