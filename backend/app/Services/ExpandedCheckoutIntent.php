<?php

namespace App\Services;

use InvalidArgumentException;

/** Canonical v2 intent. V1 hashes must remain byte-for-byte compatible. */
final class ExpandedCheckoutIntent
{
    public static function normalize(array $data): array
    {
        if ((int) ($data['contract_version'] ?? 0) !== 2) {
            throw new InvalidArgumentException('Invalid checkout contract');
        }
        $items = [];
        foreach ($data['items'] as $line) {
            $ids = array_map(fn ($m) => (int) $m['modifier_option_id'], $line['modifiers'] ?? []);
            sort($ids, SORT_NUMERIC);
            if (count($ids) !== count(array_unique($ids))) {
                throw new InvalidArgumentException('Duplicate modifier');
            }
            $items[] = [
                'product_id' => (int) $line['product_id'],
                'variant_id' => isset($line['variant_id']) ? (int) $line['variant_id'] : null,
                'quantity' => (int) $line['quantity'],
                'modifiers' => array_map(fn ($id) => ['modifier_option_id'=>$id], $ids),
                'notes' => $line['notes'] ?? null,
            ];
        }
        $type = $data['order_type'];
        if (!in_array($type, ['takeaway','dine_in','delivery'], true)) {
            throw new InvalidArgumentException('Invalid order type');
        }
        $table = $data['table_number'] ?? null;
        if (($type === 'dine_in' && (!is_string($table) || trim($table) === '')) ||
            ($type !== 'dine_in' && $table !== null)) {
            throw new InvalidArgumentException('Invalid table');
        }
        $voucher = isset($data['discount_id']) ? (int) $data['discount_id'] : null;
        $discount = (int) ($data['discount_amount'] ?? 0);
        if ($discount < 0 || ($voucher !== null && $discount > 0)) {
            throw new InvalidArgumentException('Conflicting discount');
        }
        $intent=[
            'contract_version'=>2,
            'epoch'=>$data['epoch'],
            'request_key'=>strtolower($data['request_key']),
            'shift_id'=>(int)$data['shift_id'],
            'items'=>$items,
            'customer_id'=>isset($data['customer_id']) ? (int)$data['customer_id'] : null,
            'order_type'=>$type,
            'table_number'=>$table,
            'discount_id'=>$voucher,
            'discount_amount'=>$discount,
            'notes'=>$data['notes'] ?? null,
            'expected_total'=>(int)$data['expected_total'],
            'cash_tendered'=>(int)$data['cash_tendered'],
        ];
        $warehouse=isset($data['warehouse_id'])?WarehouseSalePolicy::requested($data['warehouse_id']):null;
        if($warehouse!==null)$intent['warehouse_id']=$warehouse;
        return $intent;
    }
}
