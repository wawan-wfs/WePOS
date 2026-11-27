<?php
namespace App\Services;

use App\Models\{Order,User};
use Illuminate\Support\Facades\DB;

/** Prospective internal journal; noncash tender is clearing, never verified bank settlement. */
final class AccountingJournal
{
    public function sale(Order $order,User $actor): void
    {
        // Serialize opening against the first tender and retain postings once enrolled.
        \App\Models\Store::whereKey($order->store_id)->lockForUpdate()->firstOrFail();
        if(!config('mobile_checkout.accounting_journal_enabled')&&!EntityLedger::opened((int)$order->store_id))return;
        $this->scope($order,$actor);
        $payments=$order->payments()->orderBy('id')->limit(101)->get();
        try{$lines=AccountingPolicy::sale($order->total,$order->tax_amount,$order->service_charge,
            $payments->map(fn($p)=>['method'=>$p->payment_method,'amount'=>$p->amount])->all());}
        catch(\InvalidArgumentException){throw new OrderException('Jurnal penjualan tidak seimbang; pembayaran dibatalkan.',409);}
        $this->append($order,$actor,'sale',$lines,null);
    }

    public function historical(User $actor,object $auth): void
    {
        if($auth->kind!=='historical_tender'||$auth->state!=='approved'||(int)$auth->store_id!==(int)$actor->store_id)throw new OrderException('Otorisasi histori tidak valid.',409);
        $p=app(HistoricalTender::class)->plan($actor,(array)$auth,(int)$auth->id);
        $order=$p['order'];$this->scope($order,$actor);
        $this->append($order,$actor,'sale',$p['sale'],null);
        if($p['reversal']!==null)$this->reversal($order,$actor);
        if(!ActivityLogger::log('finance','historical_tender_posted','Tender historis disetujui',$order,['authorization_id'=>(int)$auth->id,'source_digest'=>$auth->source_digest],$actor))
            throw new OrderException('Audit histori gagal.',503);
    }

    public function reversal(Order $order,User $actor): void
    {
        $this->scope($order,$actor,false);
        $entry=DB::table('accounting_entries')->where('store_id',$order->store_id)->where('order_id',$order->id)->where('kind','sale')->lockForUpdate()->first();
        if(!$entry)return; // Legacy sale: never synthesize historical posting.
        $lines=DB::table('accounting_lines')->where('entry_id',$entry->id)->orderBy('account')->get()
            ->map(fn($l)=>['account'=>$l->account,'debit'=>(int)$l->debit,'credit'=>(int)$l->credit])->all();
        try{
            $lines=AccountingPolicy::balanced($lines);
            if($entry->policy!=='internal-tender-v1'||$entry->currency!=='IDR'||!hash_equals($entry->digest,$this->digest($lines)))throw new \InvalidArgumentException('Evidence changed');
            $reverse=AccountingPolicy::reverse($lines);
        }catch(\InvalidArgumentException){throw new OrderException('Bukti jurnal awal tidak valid.',409);}
        $this->append($order,$actor,'reversal',$reverse,(int)$entry->id);
    }

    private function append(Order $order,User $actor,string $kind,array $lines,?int $original): void
    {
        $id=DB::table('accounting_entries')->insertGetId(['store_id'=>$order->store_id,'order_id'=>$order->id,
            'actor_id'=>$actor->id,'kind'=>$kind,'currency'=>'IDR','policy'=>'internal-tender-v1','reverses_id'=>$original,
            'digest'=>$this->digest($lines),'created_at'=>now()]);
        DB::table('accounting_lines')->insert(array_map(fn($l)=>['entry_id'=>$id]+$l,$lines));
        if(!ActivityLogger::log('order','accounting_'.$kind,'Jurnal internal '.$kind,$order,['entry_id'=>$id],$actor))
            throw new OrderException('Audit jurnal gagal.',503);
    }

    private function scope(Order $order,User $actor,bool $requireCurrency=true): void
    {
        if(DB::transactionLevel()<1||(int)$order->store_id!==(int)$actor->store_id||($requireCurrency&&$order->store->currency!=='IDR'))
            throw new OrderException('Scope jurnal tidak valid.',409);
    }
    private function digest(array $lines): string{return hash('sha256',json_encode($lines,JSON_THROW_ON_ERROR));}
}
