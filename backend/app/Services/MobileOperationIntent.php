<?php

namespace App\Services;

final class MobileOperationIntent
{
    public static function hash(string $operation,string $epoch,array $input): string
    {
        return hash('sha256',json_encode([
            'version'=>1,'operation'=>$operation,'epoch'=>$epoch,
            'input'=>self::canonical($input),
        ],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        return array_map(self::canonical(...),$value);
    }
}
