<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One client checkout attempt, scoped to the store and account that sent it.
 *
 * The row is committed before the order is written, so a dropped connection after
 * commit can be replayed with the same idempotency key instead of charging twice.
 */
class CheckoutRequest extends Model
{
    use BelongsToStore;

    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    /** How long a pending attempt without an order is treated as still running. */
    public const IN_FLIGHT_SECONDS = 60;

    protected $fillable = [
        'store_id',
        'user_id',
        'idempotency_key',
        'payload_hash',
        'order_id',
        'status',
        'http_status',
        'response',
        'error_message',
        'attempts',
    ];

    protected $casts = [
        'response' => 'array',
        'attempts' => 'integer',
        'http_status' => 'integer',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->response !== null;
    }

    public function isInFlight(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->order_id === null
            && $this->updated_at !== null
            && $this->updated_at->gt(now()->subSeconds(self::IN_FLIGHT_SECONDS));
    }
}
