<?php

namespace App\Services;

final class CatalogRevision
{
    /** Stable revision of editable catalog fields, not of mutable stock. */
    public static function fingerprint(array $data): string
    {
        return hash('sha256',json_encode([
            'id'=>(int)$data['id'],
            'store_id'=>(int)$data['store_id'],
            'name'=>(string)$data['name'],
            'sku'=>(string)$data['sku'],
            'barcode'=>$data['barcode']??null,
            'category_id'=>isset($data['category_id'])?(int)$data['category_id']:null,
            'price'=>number_format((float)$data['price'],2,'.',''),
            'unit'=>(string)$data['unit'],
            'is_active'=>(bool)$data['is_active'],
            'low_stock_threshold'=>(int)$data['low_stock_threshold'],
        ],JSON_THROW_ON_ERROR));
    }
}
