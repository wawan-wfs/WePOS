<?php
namespace App\Http\Controllers\Mobile;

use App\Services\{CheckoutResolution,MobileCheckout,MobileOperationLedger,OrderException};
use Illuminate\Http\Request;

/** Scoped read-only receipt batch, not a financial write or a new idempotency claim. */
final class JournalRecoveryController
{
    public function reconcileArchive(Request $r)
    {
        $u=$r->user();abort_unless($u->is_active&&$u->store?->is_active,403);
        $in=$r->validate(['records'=>['required','array','list','min:1','max:100'],
            'records.*'=>['required','array:table,request_key'],'records.*.table'=>['required','in:checkout_outbox,operations'],
            'records.*.request_key'=>['required','uuid']]);
        $keys=['checkout_outbox'=>[],'operations'=>[]];$seen=[];
        foreach($in['records'] as $row){
            $table=$row['table'];$key=$row['request_key'];$identity=$table.':'.$key;
            abort_unless(CheckoutResolution::validEpoch($key)&&!isset($seen[$identity]),422);
            if($table==='checkout_outbox')abort_unless($u->checkPermissionTo('access_pos','web'),403);
            $seen[$identity]=true;$keys[$table][]=$key;
        }
        $found=[];
        foreach(['checkout_outbox'=>'mobile_checkout_receipts','operations'=>'mobile_operation_receipts'] as $table=>$db){
            if(!$keys[$table])continue;
            $rows=\Illuminate\Support\Facades\DB::table($db)->where('store_id',$u->store_id)->where('user_id',$u->id)
                ->whereIn('request_key',$keys[$table])->get(['request_key','receipt']);
            foreach($rows as $row){
                // A claimed key without a terminal receipt is ambiguous, never treated as absent.
                if($row->receipt===null)abort(409,'Receipt belum terminal.');
                $receipt=json_decode($row->receipt,true,512,JSON_THROW_ON_ERROR);unset($receipt['replayed']);
                abort_unless(($receipt['request_key']??null)===$row->request_key&&(int)($receipt['store_id']??0)===(int)$u->store_id&&
                    (int)($receipt['user_id']??0)===(int)$u->id,409,'Scope receipt tidak cocok.');
                $found[$table.':'.$row->request_key]=$receipt;
            }
        }
        $out=[];foreach($in['records'] as $row)$out[]=$row+['receipt'=>$found[$row['table'].':'.$row['request_key']]??null];
        $result=['records'=>$out,'store_id'=>(int)$u->store_id,'user_id'=>(int)$u->id,'read_only'=>true];
        abort_if(strlen(json_encode($result,JSON_THROW_ON_ERROR))>4194304,413);
        return response()->json($result)->header('Cache-Control','no-store, private');
    }
    public function reconcile(Request $r,MobileCheckout $checkout,MobileOperationLedger $operations)
    {
        $u=$r->user();
        abort_unless($u->is_active&&$u->store?->is_active,403);
        $in=$r->validate(['records'=>['required','array','list','min:1','max:20'],
            'records.*'=>['required','array:table,request_key'],'records.*.table'=>['required','in:checkout_outbox,operations'],
            'records.*.request_key'=>['required','uuid']]);
        $seen=[];$out=[];
        foreach($in['records'] as $row){
            $table=$row['table'];$key=$row['request_key'];$identity=$table.':'.$key;
            abort_unless(CheckoutResolution::validEpoch($key)&&!isset($seen[$identity]),422);
            $seen[$identity]=true;
            if($table==='checkout_outbox')abort_unless($u->checkPermissionTo('access_pos','web'),403);
            try{
                $receipt=$table==='checkout_outbox'?$checkout->receipt($u,$key)['receipt']:$operations->lookup($u,$key);
                unset($receipt['replayed']);
                if(($receipt['request_key']??null)!==$key||(int)($receipt['store_id']??0)!==(int)$u->store_id||(int)($receipt['user_id']??0)!==(int)$u->id)
                    throw new OrderException('Scope receipt tidak cocok.',409);
            }catch(OrderException $e){
                if($e->status!==404)return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');
                $receipt=null;
            }
            $out[]=['table'=>$table,'request_key'=>$key,'receipt'=>$receipt];
        }
        $result=['records'=>$out,'store_id'=>(int)$u->store_id,'user_id'=>(int)$u->id,'read_only'=>true];
        abort_if(strlen(json_encode($result,JSON_THROW_ON_ERROR))>1048576,413);
        return response()->json($result)->header('Cache-Control','no-store, private');
    }
}
