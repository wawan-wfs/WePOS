<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use BelongsToStore;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'store_id',
        'shift_id',
        'parent_order_id',
        'user_id',
        'customer_id',
        'discount_id',
        'order_number',
        'order_type',
        'sales_channel',
        'table_number',
        'table_id',
        'status',
        'payment_status',
        'subtotal',
        'discount_amount',
        'loyalty_points_used',
        'loyalty_discount',
        'tax_amount',
        'service_charge',
        'channel_commission',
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
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'loyalty_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'service_charge' => 'decimal:2',
        'channel_commission' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'change_amount' => 'decimal:2',
    ];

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
     * Parent order when this order was created by splitting a bill.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_order_id');
    }

    /**
     * Child orders created from splitting this order.
     */
    public function splits(): HasMany
    {
        return $this->hasMany(self::class, 'parent_order_id');
    }

    /**
     * Linked restaurant table (for dine-in orders).
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class, 'table_id');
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
        return $this->belongsTo(Customer::class);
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
     * Dynamic QRIS gateway payment transactions linked to this order.
     */
    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /**
     * Formatted total accessor
     */
    public function getFormattedTotalAttribute(): string
    {
        return 'Rp ' . number_format((float) $this->total, 0, ',', '.');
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
        $subtotal = (float) $this->items->sum('subtotal');
        $taxAmount = (float) $this->items->sum('tax_amount');
        $total = $subtotal - (float) $this->discount_amount + $taxAmount + (float) $this->service_charge;
        $this->fill([
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => $total,
        ])->save();
    }

    /**
     * Mark as paid. `$paidAmount` is what the customer handed over (tendered);
     * change is whatever exceeds the bill.
     */
    public function markAsPaid(float $paidAmount): void
    {
        $this->fill([
            'paid_amount' => $paidAmount,
            'change_amount' => max(0, round($paidAmount - (float) $this->total, 2)),
            'payment_status' => 'paid',
        ])->save();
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

        $this->fill([
            'status' => 'completed',
            'completed_at' => now(),
        ])->save();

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
