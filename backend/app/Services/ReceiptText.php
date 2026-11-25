<?php

namespace App\Services;

use InvalidArgumentException;

final class ReceiptText
{
    public static function clean(mixed $value): string
    {
        // No raw ESC/POS bytes, bidi controls, or embedded newlines from stored fields.
        return trim(preg_replace('/[^\x20-\x7e]/','?',(string)$value)??'');
    }

    public static function render(array $order,string $store,int $width=32): string
    {
        if (!in_array($width,[32,48],true)) throw new InvalidArgumentException('Invalid printer width');
        $money=static function(mixed $value)use($order): string {
            if (!is_numeric($value)||!is_finite((float)$value)) throw new InvalidArgumentException('Invalid receipt amount');
            $currency=self::clean($order['currency']);
            return $currency.' '.number_format((float)$value,2,'.',',');
        };
        $lines=[];
        $line=static function(mixed $text)use(&$lines,$width): void {
            $safe=self::clean($text);
            foreach (str_split($safe,$width) as $part) $lines[]=$part;
        };
        $rule=static function()use(&$lines,$width): void {$lines[]=str_repeat('-',$width);};
        $line($store);
        $line('SALINAN CATATAN INTERNAL');
        $line('Order: '.$order['number']);
        $line('Status: '.$order['status'].' / '.$order['payment_status']);
        $line('Tanggal: '.$order['created_at']);
        $rule();
        foreach ($order['items'] as $item) {
            $line($item['quantity'].' x '.$item['name']);
            $line($money($item['subtotal']));
            foreach ($item['modifiers'] as $option) $line('+ '.$option['name'].' '.$money($option['price']));
        }
        $rule();
        foreach (['subtotal'=>'Subtotal','discount'=>'Diskon','tax'=>'Pajak','service'=>'Layanan','total'=>'TOTAL'] as $k=>$label) {
            $line($label.': '.$money($order[$k]));
        }
        $rule();
        foreach ($order['payments'] as $payment) $line('Tercatat '.$payment['method'].': '.$money($payment['amount']));
        foreach ($order['refunds'] as $refund) $line('Refund '.$refund['status'].': '.$money($refund['amount']));
        $line('Tunai/kembalian lihat ledger.');
        $line('Bukan bukti settlement bank.');
        $line('WePOS');
        $result=implode("\n",$lines)."\n";
        if (strlen($result)>64000) throw new InvalidArgumentException('Receipt too large');
        return $result;
    }
}
