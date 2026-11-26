<?php
namespace App\Services;

/** Pure rules for explicit order routing and reversal of original stock evidence. */
final class WarehouseSalePolicy
{
    public static function requested(mixed $value): ?int
    {
        if($value===null)return null;
        if((!is_int($value)&&!is_string($value))||!preg_match('/\A[1-9][0-9]*\z/',(string)$value)||filter_var($value,FILTER_VALIDATE_INT)===false)
            throw new \InvalidArgumentException('Invalid warehouse ID');
        return (int)$value;
    }

    public static function sale(?int $requested,bool $enabled,bool $tracked,bool $warehouseTracked): ?int
    {
        if($requested===null)return null;
        if($requested<1||!$enabled||($tracked&&!$warehouseTracked))throw new \InvalidArgumentException('Invalid order route');
        return $requested;
    }

    public static function reversal(array $rows,int $quantity,?int $route): int
    {
        // Each aggregate/variant sale has exactly one linked location movement.
        if(count($rows)!==1||$quantity<1)throw new \InvalidArgumentException('Missing or duplicate sale evidence');
        $row=$rows[0];$source=self::requested($row['source_id']??null);
        if($source===null||($row['destination_id']??null)!==null||($row['kind']??null)!=='aggregate'||
            (int)($row['sale_quantity']??0)!==-$quantity||(int)($row['quantity']??0)!==$quantity||
            ($route!==null&&$source!==$route))throw new \InvalidArgumentException('Invalid reversal evidence');
        return $source;
    }
}
