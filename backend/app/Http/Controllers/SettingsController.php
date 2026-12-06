<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /**
     * The settings section opens on the store profile (the section nav lives on every page).
     */
    public function index(): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('settings.store');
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
            'currency' => ['nullable', 'string', 'max:3'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'kitchen_display_enabled' => ['nullable', 'boolean'],
            'service_charge_enabled' => ['nullable', 'boolean'],
            'tax_enabled' => ['nullable', 'boolean'],
            'tax_inclusive' => ['nullable', 'boolean'],
            'tax_on_service_charge' => ['nullable', 'boolean'],
            'cash_rounding' => ['nullable', 'integer', 'in:0,100,500'],
            'blind_shift_close' => ['nullable', 'boolean'],
            'kds_sla_minutes' => ['nullable', 'integer', 'min:1', 'max:180'],
            'qris_provider' => ['nullable', 'in:manual,midtrans,xendit,duitku'],
            'qris_webhook_secret' => ['nullable', 'string', 'max:128'],
            'delivery_channels' => ['nullable', 'array'],
            'delivery_channels.*.enabled' => ['nullable', 'boolean'],
            'delivery_channels.*.markup_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'delivery_channels.*.commission_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'loyalty_idr_per_point' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'loyalty_point_value' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'order_prefix' => ['nullable', 'string', 'alpha_num', 'max:6'],
            'service_charge_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $user = $request->user();
        $store = $user->store;

        // Separate settings from main store fields
        $settings = $store->settings ?? [];

        foreach (['loyalty_idr_per_point', 'loyalty_point_value', 'order_prefix'] as $key) {
            if (array_key_exists($key, $validated) && $validated[$key] !== null) {
                $settings[$key] = $validated[$key];
            }
            unset($validated[$key]);
        }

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

        if (array_key_exists('tax_inclusive', $validated)) {
            $settings['tax_inclusive'] = (bool) $validated['tax_inclusive'];
            unset($validated['tax_inclusive']);
        }

        if (array_key_exists('tax_on_service_charge', $validated)) {
            $settings['tax_on_service_charge'] = (bool) $validated['tax_on_service_charge'];
            unset($validated['tax_on_service_charge']);
        }

        if (array_key_exists('cash_rounding', $validated) && $validated['cash_rounding'] !== null) {
            $settings['cash_rounding'] = (int) $validated['cash_rounding'];
            unset($validated['cash_rounding']);
        }

        if (array_key_exists('blind_shift_close', $validated)) {
            $settings['blind_shift_close'] = (bool) $validated['blind_shift_close'];
            unset($validated['blind_shift_close']);
        }

        if (array_key_exists('kds_sla_minutes', $validated) && $validated['kds_sla_minutes'] !== null) {
            $settings['kds_sla_minutes'] = (int) $validated['kds_sla_minutes'];
            unset($validated['kds_sla_minutes']);
        }

        if (array_key_exists('qris_provider', $validated) && $validated['qris_provider'] !== null) {
            $settings['qris_provider'] = (string) $validated['qris_provider'];
            unset($validated['qris_provider']);
        }

        if (array_key_exists('qris_webhook_secret', $validated)) {
            $secret = trim((string) ($validated['qris_webhook_secret'] ?? ''));
            $settings['qris_webhook_secret'] = $secret !== '' ? $secret : null;
            unset($validated['qris_webhook_secret']);
        }

        if (array_key_exists('delivery_channels', $validated) && is_array($validated['delivery_channels'])) {
            $channels = $settings['delivery_channels'] ?? [];
            foreach (['gofood', 'grabfood', 'shopeefood'] as $ch) {
                if (isset($validated['delivery_channels'][$ch]) && is_array($validated['delivery_channels'][$ch])) {
                    $row = $validated['delivery_channels'][$ch];
                    $channels[$ch] = [
                        'enabled' => array_key_exists('enabled', $row) ? (bool) $row['enabled'] : true,
                        'markup_pct' => (float) ($row['markup_pct'] ?? 0),
                        'commission_pct' => (float) ($row['commission_pct'] ?? 0),
                    ];
                }
            }
            $settings['delivery_channels'] = $channels;
            unset($validated['delivery_channels']);
        }

        // The percentage shown in POS comes from `service_charge` (store column); keep both in sync
        if (array_key_exists('service_charge', $validated) && $validated['service_charge'] !== null) {
            $settings['service_charge_percentage'] = (float) $validated['service_charge'];
        }
        unset($validated['service_charge_percentage']);

        $store->settings = $settings;
        $store->fill($validated);
        $store->save();

        // Keep the default tax preset in step with the rate / mode edited here
        if (array_key_exists('tax_rate', $validated) && $validated['tax_rate'] !== null) {
            \App\Models\Tax::where('store_id', $store->id)->where('is_default', true)->update([
                'rate' => $validated['tax_rate'],
                'type' => ($settings['tax_inclusive'] ?? false) ? 'inclusive' : 'exclusive',
            ]);
        }

        ActivityLogger::log('settings', 'updated', 'Memperbarui pengaturan toko', $store, [], $user);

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
            'store' => array_merge($store->toArray(), [
                'show_logo' => (bool) ($store->settings['show_logo'] ?? true),
            ]),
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

        // `show_logo` lives in the settings JSON; the rest are real columns
        $settings = $store->settings ?? [];
        $settings['show_logo'] = (bool) ($validated['show_logo'] ?? true);
        unset($validated['show_logo']);

        $store->settings = $settings;
        $store->fill($validated);
        $store->save();

        ActivityLogger::log('settings', 'updated', 'Memperbarui pengaturan struk', $store, [], $user);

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

        if (!empty($validated['is_default'])) {
            \App\Models\Tax::where('store_id', $user->store_id)->update(['is_default' => false]);
        }

        \App\Models\Tax::create([
            'store_id' => $user->store_id,
            ...$validated,
            'is_active' => true,
        ]);

        $this->syncDefaultTax($user->store);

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

        if (!empty($validated['is_default'])) {
            \App\Models\Tax::where('store_id', $tax->store_id)->where('id', '!=', $tax->id)->update(['is_default' => false]);
        }

        $tax->update($validated);

        $this->syncDefaultTax($user->store);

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

        $this->syncDefaultTax($user->store);

        return back()->with('success', 'Pajak berhasil dihapus.');
    }

    /**
     * The POS prices orders from `stores.tax_rate` (+ the inclusive flag); the default active tax
     * is the single source for both so the tax list is never decorative.
     */
    private function syncDefaultTax(\App\Models\Store $store): void
    {
        $default = \App\Models\Tax::where('store_id', $store->id)->where('is_default', true)->where('is_active', true)->first();
        if (!$default) {
            return;
        }

        $settings = $store->settings ?? [];
        $settings['tax_inclusive'] = $default->type === 'inclusive';
        $store->settings = $settings;
        $store->tax_rate = $default->rate;
        $store->save();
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
            'theme' => ['required', 'string', 'in:dark,light,auto'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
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
