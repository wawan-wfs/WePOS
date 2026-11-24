<?php

namespace App\Services;

/**
 * A terminal no-sale marker shares the checkout key's unique database index.
 * It is not a refund, and must never replace a successful receipt.
 */
final class CheckoutResolution
{
    public const ABANDONED = 'abandoned';

    public static function marker(int $store, int $user, string $key): array
    {
        return [
            'request_key' => strtolower($key),
            'store_id' => $store,
            'user_id' => $user,
            'outcome' => self::ABANDONED,
        ];
    }

    public static function isAbandoned(array $receipt): bool
    {
        return ($receipt['outcome'] ?? null) === self::ABANDONED;
    }

    public static function hash(): string
    {
        return hash('sha256', 'wepos-checkout-terminal-no-sale-v1');
    }
}
