<?php

namespace App\Services;

use RuntimeException;

/**
 * A business-rule violation while creating/paying/cancelling an order.
 * The message is user-facing (Bahasa Indonesia) and safe to return as JSON.
 */
class OrderException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
