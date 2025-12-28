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
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'service_charge' => 'decimal:2',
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
     * Mark as paid
     */
    public function markAsPaid(float $paidAmount): void
    {
        $this->paid_amount = $paidAmount;
        $this->change_amount = max(0, $paidAmount - $this->total);
        $this->payment_status = 'paid';
        $this->save();
    }

    /**
     * Complete order
     */
    public function complete(): void
    {
        $this->status = 'completed';
        $this->save();

        // Load items with product relationship to ensure they're available
        $this->load('items.product');

        // Deduct stock for each item
        foreach ($this->items as $item) {
            if ($item->product && $item->product->track_stock) {
                $item->product->adjustStock(
                    -$item->quantity,
                    'sale',
                    "Order #{$this->order_number}",
                    $this->user_id
                );
            }
        }

        // Update customer stats if exists
        if ($this->customer) {
            $this->customer->increment('total_transactions');
            $this->customer->increment('total_spent', $this->total);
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
}
