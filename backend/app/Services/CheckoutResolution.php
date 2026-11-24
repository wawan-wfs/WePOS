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

    public static function validEpoch(mixed $epoch): bool
    {
        return is_string($epoch) && preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/D', $epoch) === 1;
    }

    public static function matchesEpoch(mixed $configured, mixed $submitted): bool
    {
        return self::validEpoch($configured) && self::validEpoch($submitted)
            && hash_equals($configured, $submitted);
    }

    public static function hash(): string
    {
        return hash('sha256', 'wepos-checkout-terminal-no-sale-v1');
    }
}
