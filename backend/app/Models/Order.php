<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'store_id',
        'warehouse_id',
        'shift_id',
        'user_id',
        'customer_id',
        'discount_id',
        'order_number',
        'order_type',
        'table_number',
        'status',
        'payment_status',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'service_charge',
        'total',
        'paid_amount',
        'change_amount',
        'notes',
        'idempotency_key',
        'cancelled_at',
        'cancel_reason',
        'completed_at',
    ];

    protected $casts = [
        'warehouse_id' => 'integer',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'service_charge' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'change_amount' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::deleting(function(self $order){
            if(self::withTrashed()->whereKey($order->id)->whereNotNull('credit_state')->exists())
                throw new \App\Services\OrderException('Histori order kredit harus dipertahankan.',409);
        });
        static::updating(function(self $order){
            if($order->isDirty('credit_state')||($order->isDirty(['status','payment_status','total','customer_id','paid_amount','change_amount'])&&self::withTrashed()->whereKey($order->id)->whereNotNull('credit_state')->exists()))throw new \App\Services\OrderException('Gunakan lifecycle kredit POS.',409);
            if($order->isDirty('warehouse_id'))throw new \App\Services\OrderException('Lokasi order tidak dapat diubah.',409);
        });
    }

    protected $appends = ['formatted_total', 'status_label', 'payment_status_label'];

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Shift relationship
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * User (cashier) relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Customer relationship
     */
    public function customer(): BelongsTo
    {
        // Historical sales retain their customer even after soft archival.
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * Discount relationship
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * Order items relationship
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Payments relationship
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Refunds relationship
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * Formatted total accessor
     */
    public function getFormattedTotalAttribute(): string
    {
        return 'Rp ' . number_format($this->total, 0, ',', '.');
    }

    /**
     * Status label accessor
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending' => 'Pending',
            'processing' => 'Diproses',
            'ready' => 'Siap',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => $this->status,
        };
    }

    /**
     * Payment status label accessor
     */
    public function getPaymentStatusLabelAttribute(): string
    {
        if($this->credit_state!==null)return match($this->credit_state){'open'=>'Piutang terbuka','partial'=>'Piutang sebagian','settled'=>'Piutang dilunasi (bukti eksternal)','void'=>'Kredit dibatalkan',default=>'Kredit perlu rekonsiliasi'};
        return match ($this->payment_status) {
            'unpaid' => 'Belum Bayar',
            'partial' => 'Bayar Sebagian',
            'paid' => 'Lunas',
            'refunded' => 'Dikembalikan',
            null => 'Belum Bayar',
            default => $this->payment_status ?? 'Belum Bayar',
        };
    }

    /**
     * Calculate totals from items
     */
    public function calculateTotals(): void
    {
        $this->subtotal = $this->items->sum('subtotal');
        $this->tax_amount = $this->items->sum('tax_amount');
        $this->total = $this->subtotal - $this->discount_amount + $this->tax_amount + $this->service_charge;
        $this->save();
    }

    /**
     * Mark as paid. `$paidAmount` is what the customer handed over (tendered);
     * change is whatever exceeds the bill.
     */
    public function markAsPaid(float $paidAmount): void
    {
        $this->paid_amount = $paidAmount;
        $this->change_amount = max(0, round($paidAmount - (float) $this->total, 2));
        $this->payment_status = 'paid';
        $this->save();
    }

    /**
     * Complete order (served/handed over).
     *
     * Stock is NOT touched here — it is deducted when the order is paid
     * (see App\Services\OrderService::pay) so a kitchen delay can't cause overselling.
     * This only finalises the order and credits the customer (stats + loyalty points).
     */
    public function complete(): void
    {
        if ($this->status === 'completed') {
            return; // idempotent
        }

        $this->status = 'completed';
        $this->completed_at = now();
        $this->save();

        if ($this->customer) {
            $this->customer->recordPurchase((float) $this->total, $this->store);
        }
    }

    /**
     * Scope by status
     */
    public function scopeStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for today's orders
     */
    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    /**
     * Scope for completed orders
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Orders that count as revenue: paid and not voided/refunded.
     * (Kitchen orders that are paid but still being prepared are included.)
     */
    public function scopeRevenue($query)
    {
        return $query->where('payment_status', 'paid')->where('status', '!=', 'cancelled');
    }

    /**
     * Orders still being worked on (kitchen / table occupied).
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['pending', 'processing', 'ready']);
    }
}
