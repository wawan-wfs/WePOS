<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'user_id',
        'device_id',
        'opened_at',
        'closed_at',
        'opening_cash',
        'closing_cash',
        'expected_cash',
        'cash_difference',
        'total_sales',
        'total_transactions',
        'notes',
        'status',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'decimal:2',
        'closing_cash' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'cash_difference' => 'decimal:2',
        'total_sales' => 'decimal:2',
    ];

    /**
     * Store relationship
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * User (cashier) relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Orders relationship
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Cash drawer logs relationship
     */
    public function cashLogs(): HasMany
    {
        return $this->hasMany(CashDrawerLog::class);
    }

    /**
     * Check if shift is open
     */
    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Cash taken in orders that still count as revenue (net of change given back).
     */
    public function cashSales(): float
    {
        return (float) Payment::whereIn('order_id', $this->orders()->revenue()->select('id'))
            ->where('payment_method', 'cash')
            ->sum('amount');
    }

    /**
     * Calculate expected cash in the drawer.
     */
    public function calculateExpectedCash(): float
    {
        $cashIn = (float) $this->cashLogs()->where('type', 'cash_in')->sum('amount');
        $cashOut = (float) $this->cashLogs()->where('type', 'cash_out')->sum('amount');

        return (float) $this->opening_cash + $this->cashSales() + $cashIn - $cashOut;
    }

    /**
     * Close shift
     */
    public function close(float $closingCash, ?string $notes = null): void
    {
        $this->total_sales = $this->orders()->revenue()->sum('total');
        $this->total_transactions = $this->orders()->revenue()->count();
        app(\App\Services\CreditCashEvidence::class)->shiftSummary($this);
        $this->expected_cash = $this->calculateExpectedCash();
        $this->closing_cash = $closingCash;
        $this->cash_difference = $closingCash - $this->expected_cash;
        $this->closed_at = now();
        $this->status = 'closed';
        $this->notes = $notes;
        $this->save();
    }

    /**
     * Add cash log
     */
    public function addCashLog(string $type, float $amount, string $reason, ?string $notes = null): CashDrawerLog
    {
        return $this->cashLogs()->create([
            'user_id' => auth()->id(),
            'type' => $type,
            'amount' => $amount,
            'reason' => $reason,
            'notes' => $notes,
        ]);
    }

    /**
     * Scope for open shifts
     */
    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    /**
     * Scope for user's shifts
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Get current open shift for user
     */
    public static function getCurrentShift(int $userId): ?Shift
    {
        return static::where('user_id', $userId)
            ->where('status', 'open')
            ->first();
    }
}
