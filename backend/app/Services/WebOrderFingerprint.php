<?php

namespace App\Services;

use InvalidArgumentException;

/** Versioned fingerprint of validated web order intent, not calculated prices. */
final class WebOrderFingerprint
{
    public static function hash(array $data): string
    {
        $items = [];
        foreach ($data['items'] as $line) {
            $modifiers = array_map(fn ($m) => (int) $m['modifier_option_id'], $line['modifiers'] ?? []);
            sort($modifiers, SORT_NUMERIC);
            $items[] = [
                'product_id' => (int) $line['product_id'],
                'variant_id' => isset($line['variant_id']) ? (int) $line['variant_id'] : null,
                'quantity' => (int) $line['quantity'],
                'discount_amount' => self::amount($line['discount_amount'] ?? 0),
                'notes' => $line['notes'] ?? null,
                'modifiers' => $modifiers,
            ];
        }
        $type = $data['order_type'];
        $intent = [
            'version' => 1,
            'items' => $items,
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'order_type' => $type,
            'table_number' => $type === 'dine_in' ? ($data['table_number'] ?? null) : null,
            'discount_id' => isset($data['discount_id']) ? (int) $data['discount_id'] : null,
            'discount_amount' => self::amount($data['discount_amount'] ?? 0),
            'notes' => $data['notes'] ?? null,
        ];
        $warehouse=isset($data['warehouse_id'])?WarehouseSalePolicy::requested($data['warehouse_id']):null;
        if($warehouse!==null)$intent['warehouse_id']=$warehouse;
        return hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function amount(mixed $value): float
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0) {
            throw new InvalidArgumentException('Invalid discount amount');
        }
        return (float) $value == 0.0 ? 0.0 : (float) $value;
    }
}
