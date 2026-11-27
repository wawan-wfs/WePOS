<?php
namespace App\Services;

final class VariantModifierPolicy
{
    /** Null inherits product groups. Empty list explicitly allows no modifier groups. */
    public static function resolve(array $attached,?array $allowlist): array
    {
        $ids=function(array $rows): array{
            if(!array_is_list($rows)||count($rows)>100)throw new \InvalidArgumentException('Invalid groups');
            foreach($rows as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('Invalid group');
            if(count(array_unique($rows))!==count($rows))throw new \InvalidArgumentException('Duplicate group');
            sort($rows,SORT_NUMERIC);return $rows;
        };
        $attached=$ids($attached);
        if($allowlist===null)return $attached;
        $allowed=$ids($allowlist);
        if(array_diff($allowed,$attached))throw new \InvalidArgumentException('Detached modifier group');
        return $allowed;
    }
    public static function revision(?array $policy): string{return hash('sha256',json_encode($policy,JSON_THROW_ON_ERROR));}
}
