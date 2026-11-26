<?php
namespace App\Services;

/** AP pilot: invoice/credit recognition, not payment or bank settlement. */
final class ProcurementPostingPolicy
{
    public static function invoice(int $receipt,int $invoice): array
    {
        if($receipt<1||$invoice!==$receipt||$receipt>AccountingPolicy::MAX)throw new \InvalidArgumentException('Invoice must exactly match receipt');
        return self::pair('goods_received_clearing','supplier_payable',$invoice);
    }
    public static function credit(int $invoice,int $applied,int $credit): array
    {
        if($invoice<1||$invoice>AccountingPolicy::MAX||$applied<0||$applied>$invoice||$credit<1||$credit>$invoice-$applied)throw new \InvalidArgumentException('Credit exceeds outstanding matched invoice');
        return self::pair('supplier_payable','supplier_return_clearing',$credit);
    }
    public static function reverseCredit(array $original,int $amount): array
    {
        if($original!==self::pair('supplier_payable','supplier_return_clearing',$amount))throw new \InvalidArgumentException('Original credit journal mismatch');
        return self::pair('supplier_return_clearing','supplier_payable',$amount);
    }
    private static function pair(string $debit,string $credit,int $amount): array
    {
        if($amount<1||$amount>AccountingPolicy::MAX)throw new \InvalidArgumentException('Invalid amount');
        $rows=[['account'=>$debit,'debit'=>$amount,'credit'=>0],['account'=>$credit,'debit'=>0,'credit'=>$amount]];
        usort($rows,fn($a,$b)=>strcmp($a['account'],$b['account']));return $rows;
    }
}
