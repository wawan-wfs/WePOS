<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundRequest extends Model
{
    use BelongsToStore;
    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const IN_FLIGHT_SECONDS = 60;

    protected $fillable = [
        'store_id',
        'user_id',
        'order_id',
        'idempotency_key',
        'payload_hash',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->response !== null;
    }

    public function isInFlight(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->updated_at !== null
            && $this->updated_at->gt(now()->subSeconds(self::IN_FLIGHT_SECONDS));
    }
}
