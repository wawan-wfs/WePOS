<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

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
            'service_charge_enabled' => false,
            'service_charge_percentage' => 5,
            'kitchen_display_enabled' => true,
            'receipt_header' => null,
            'receipt_footer' => 'Terima kasih atas kunjungan Anda!',
            'currency_symbol' => 'Rp',
            'currency_position' => 'before',
            'decimal_places' => 0,
            'order_prefix' => 'ORD',
            'auto_print_receipt' => true,
            // Rupiah spent per loyalty point (0 = loyalty earning disabled)
            'loyalty_idr_per_point' => 1000,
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
     * Allocate a global daily sequence inside the caller's order transaction.
     * The displayed prefix/date format remains compatible with existing receipts.
     */
    public function generateOrderNumber(): string
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Order number allocation requires a transaction.');
        }
        $prefix = $this->settings['order_prefix'] ?? 'ORD';
        $date = now()->format('ymd');
        $claimed = DB::table('pos_order_sequences')->insertOrIgnore(['day' => $date, 'last_number' => 0]);
        $row = DB::table('pos_order_sequences')->where('day', $date)->lockForUpdate()->first();
        if (!$row) {
            throw new LogicException('Order sequence could not be allocated.');
        }
        $sequence = (int) $row->last_number;
        if ($claimed) {
            // Existing receipts are not renumbered. Probe collisions including deleted rows.
            $sequence = max($sequence, Order::withTrashed()->whereDate('created_at', today())->count());
        }
        do {
            $number = sprintf('%s-%s-%04d', $prefix, $date, ++$sequence);
        } while (Order::withTrashed()->where('order_number', $number)->lockForUpdate()->first(['id']));
        DB::table('pos_order_sequences')->where('day', $date)->update(['last_number' => $sequence]);

        return $number;
    }
}
