<?php
namespace App\Services;

/** Restrict active option IDs without changing group rules or pricing. */
final class VariantOptionPolicy
{
    public static function resolve(array $groups,?array $allowed): array
    {
        if(count($groups)>100||($allowed!==null&&(!array_is_list($allowed)||count($allowed)>1000)))throw new \InvalidArgumentException('Policy limit');
        $seen=[];$requested=[];
        foreach($allowed??[] as $id){if(!is_int($id)||$id<1||isset($requested[$id]))throw new \InvalidArgumentException('Invalid option ID');$requested[$id]=true;}
        $out=[];$selected=[];
        foreach($groups as $group){
            $id=$group['id'];$min=$group['min'];$max=$group['max'];$options=$group['options'];
            if(!is_int($id)||$id<1||isset($out[$id])||!is_int($min)||!is_int($max)||$min<0||$max<0||($max>0&&$min>$max)||count($options)>500)throw new \InvalidArgumentException('Invalid group');
            $list=[];
            foreach($options as $option){
                if(!is_int($option)||$option<1||isset($seen[$option]))throw new \InvalidArgumentException('Invalid active options');
                $seen[$option]=true;
                if($allowed===null||isset($requested[$option])){$list[]=$option;$selected[$option]=true;}
            }
            if(count($list)<$min)throw new \InvalidArgumentException('Required group cannot be satisfied');
            sort($list,SORT_NUMERIC);$out[$id]=$list;
        }
        if($allowed!==null&&array_diff_key($requested,$selected))throw new \InvalidArgumentException('Detached or inactive option');
        ksort($out,SORT_NUMERIC);return $out;
    }
    public static function revision(?array $groups,?array $options): string
    {
        return $options===null?VariantModifierPolicy::revision($groups):hash('sha256',json_encode(['groups'=>$groups,'options'=>$options],JSON_THROW_ON_ERROR));
    }
}
