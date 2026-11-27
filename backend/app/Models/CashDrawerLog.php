<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashDrawerLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'shift_id',
        'user_id',
        'type',
        'amount',
        'reason',
        'notes',
    ];

    protected static function booted(): void
    {
        $guard=static function(self $log){
            if(\Illuminate\Support\Facades\DB::table('pos_credit_cash_movements')->where('cash_log_id',$log->id)->exists())
                throw new \App\Services\OrderException('Bukti kas kredit tidak dapat diubah.',409);
        };
        static::updating($guard);static::deleting($guard);
    }

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    /**
     * Shift relationship
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * User relationship
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Type label accessor
     */
    public function getTypeLabelAttribute(): string
    {
        return $this->type === 'cash_in' ? 'Kas Masuk' : 'Kas Keluar';
    }
}
