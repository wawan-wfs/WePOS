<?php
namespace App\Services;

/** Partial matched quantities; explicit nonrecoverable tax/freight expense, never inferred inventory cost. */
final class PartialInvoicePolicy
{
    public static function match(array $receipt,array $reserved,array $submitted,int $tax,int $freight,int $total): array
    {
        if(!$submitted||!array_is_list($submitted)||count($submitted)>100||$tax<0||$freight<0||$total<1||$total>FinanceControlPolicy::MAX)throw new \InvalidArgumentException('Invoice bounds');
        $out=[];$goods=0;
        foreach($submitted as $r){
            $id=$r['ledger_id']??null;$q=$r['quantity']??null;$unit=$r['unit_minor']??null;
            if(!is_int($id)||!isset($receipt[$id])||isset($out[$id])||!is_int($q)||$q<1||!is_int($unit)||$unit<0||$unit>intdiv(FinanceControlPolicy::MAX,$q))throw new \InvalidArgumentException('Invalid line');
            $source=$receipt[$id];$used=$reserved[$id]??0;
            if(!is_int($used)||$used<0||$used>$source['quantity']||$q>$source['quantity']-$used||$unit!==$source['unit_minor'])throw new \InvalidArgumentException('Receipt capacity or price variance');
            $v=$q*$unit;if($v>FinanceControlPolicy::MAX-$goods)throw new \InvalidArgumentException('Goods overflow');$goods+=$v;
            $out[$id]=['ledger_id'=>$id,'quantity'=>$q,'unit_minor'=>$unit];
        }
        if($goods<1||$tax>FinanceControlPolicy::MAX-$goods||$freight>FinanceControlPolicy::MAX-$goods-$tax||$goods+$tax+$freight!==$total)throw new \InvalidArgumentException('Invoice total mismatch');
        ksort($out,SORT_NUMERIC);return ['lines'=>array_values($out),'goods_minor'=>$goods,'tax_minor'=>$tax,'freight_minor'=>$freight,'total_minor'=>$total];
    }
    public static function posting(int $goods,int $tax,int $freight,int $total): array
    {
        if($goods<1||$tax<0||$freight<0||$goods>FinanceControlPolicy::MAX||$tax>FinanceControlPolicy::MAX-$goods||$freight>FinanceControlPolicy::MAX-$goods-$tax||$goods+$tax+$freight!==$total)throw new \InvalidArgumentException('Posting total mismatch');
        $out=[['account'=>'goods_received_clearing','debit'=>$goods,'credit'=>0],['account'=>'supplier_payable','debit'=>0,'credit'=>$total]];
        if($tax)$out[]=['account'=>'purchase_tax_expense','debit'=>$tax,'credit'=>0];
        if($freight)$out[]=['account'=>'freight_expense','debit'=>$freight,'credit'=>0];
        usort($out,fn($a,$b)=>strcmp($a['account'],$b['account']));FinanceControlPolicy::trial([$out]);return $out;
    }
}
