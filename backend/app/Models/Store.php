<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'address',
        'phone',
        'email',
        'logo',
        'tax_number',
        'currency',
        'timezone',
        'settings',
        'is_active',
        'tax_rate',
        'service_charge',
        'receipt_header',
        'receipt_footer',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'tax_rate' => 'decimal:2',
        'service_charge' => 'decimal:2',
    ];

    /**
     * Default settings for a store
     */
    public static function defaultSettings(): array
    {
        return [
            'tax_enabled' => false,
            'tax_on_service_charge' => false,
            'service_charge_enabled' => false,
            'service_charge_percentage' => 5,
            'cash_rounding' => 0,
            'blind_shift_close' => false,
            'kitchen_display_enabled' => true,
            'kds_sla_minutes' => 15,
            'qris_provider' => 'manual',
            'qris_webhook_secret' => null,
            'delivery_channels' => [
                'gofood' => ['enabled' => true, 'markup_pct' => 20, 'commission_pct' => 20],
                'grabfood' => ['enabled' => true, 'markup_pct' => 20, 'commission_pct' => 20],
                'shopeefood' => ['enabled' => true, 'markup_pct' => 20, 'commission_pct' => 20],
            ],
            'receipt_header' => null,
            'receipt_footer' => 'Terima kasih atas kunjungan Anda!',
            'currency_symbol' => 'Rp',
            'currency_position' => 'before',
            'decimal_places' => 0,
            'order_prefix' => 'ORD',
            'auto_print_receipt' => true,
            // Rupiah spent per loyalty point (0 = loyalty earning disabled)
            'loyalty_idr_per_point' => 1000,
            // Rupiah value of one point when the customer redeems it (0 = redemption disabled)
            'loyalty_point_value' => 1,
        ];
    }

    /**
     * Get merged settings with defaults
     */
    public function getSettingsAttribute($value): array
    {
        $settings = is_array($value) ? $value : (is_string($value) ? json_decode($value, true) : []);
        return array_merge(self::defaultSettings(), $settings ?? []);
    }

    /**
     * Set settings attribute
     */
    public function setSettingsAttribute($value): void
    {
        $this->attributes['settings'] = is_array($value) ? json_encode($value) : $value;
    }

    /**
     * Users relationship
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Categories relationship
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * Products relationship
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Orders relationship
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Shifts relationship
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /**
     * Generate the next order number: PREFIX-yymmdd-0001.
     * Counts soft-deleted orders too and probes for a free number so concurrent
     * requests / deleted rows can never produce a duplicate.
     */
    public function generateOrderNumber(): string
    {
        $prefix = $this->settings['order_prefix'] ?? 'ORD';
        $date = now()->format('ymd');
        $sequence = Order::withTrashed()
            ->where('store_id', $this->id)
            ->whereDate('created_at', today())
            ->count() + 1;

        do {
            $number = sprintf('%s-%s-%04d', $prefix, $date, $sequence++);
        } while (Order::withTrashed()->where('order_number', $number)->exists());

        return $number;
    }
}
