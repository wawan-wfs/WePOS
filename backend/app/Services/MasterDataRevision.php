<?php

namespace App\Services;

final class MasterDataRevision
{
    public static function hash(string $kind,int $store,int $id,array $fields): string
    {
        ksort($fields,SORT_STRING);
        return hash('sha256',json_encode([$kind,$store,$id,$fields],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    }
}
