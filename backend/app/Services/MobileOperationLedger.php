<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MobileOperationLedger
{
    public function execute(User $user,string $key,string $operation,string $epoch,array $input,callable $action): array
    {
        // Caller must have checked epoch and permission. Claim, business writes and receipt share a transaction.
        if (DB::transactionLevel()<1) throw new \LogicException('Operation ledger requires transaction.');
        $scope=$this->scope($user,$key);
        $hash=MobileOperationIntent::hash($operation,$epoch,$input);
        $claimed=DB::table('mobile_operation_receipts')->insertOrIgnore($scope+[
            'operation'=>$operation,'payload_hash'=>$hash,'created_at'=>now(),
        ]);
        $row=DB::table('mobile_operation_receipts')->where($scope)->lockForUpdate()->first();
        if (!$row || $row->operation!==$operation || !hash_equals($row->payload_hash,$hash)) {
            throw new OrderException('Kunci operasi sudah digunakan atau ditutup.',409);
        }
        if (!$claimed) {
            if ($row->receipt===null) throw new OrderException('Hasil belum terkonfirmasi.',409);
            return json_decode($row->receipt,true,512,JSON_THROW_ON_ERROR)+['replayed'=>true];
        }
        $result=$action();
        $receipt=['request_key'=>$scope['request_key'],'store_id'=>(int)$user->store_id,
            'user_id'=>(int)$user->id,'operation'=>$operation,'outcome'=>'recorded','result'=>$result];
        if (DB::table('mobile_operation_receipts')->where('id',$row->id)->whereNull('receipt')
            ->update(['receipt'=>json_encode($receipt,JSON_THROW_ON_ERROR)])!==1) {
            throw new OrderException('Ledger operasi tidak konsisten.',409);
        }
        return $receipt+['replayed'=>false];
    }

    public function lookup(User $user,string $key): array
    {
        $row=DB::table('mobile_operation_receipts')->where($this->scope($user,$key))->first();
        if (!$row || $row->receipt===null) throw new OrderException('Bukti operasi belum ditemukan.',404);
        return json_decode($row->receipt,true,512,JSON_THROW_ON_ERROR)+['replayed'=>true];
    }

    public function abandon(User $user,string $key): array
    {
        return DB::transaction(function()use($user,$key){
            $scope=$this->scope($user,$key);
            $marker=['request_key'=>$scope['request_key'],'store_id'=>(int)$user->store_id,
                'user_id'=>(int)$user->id,'operation'=>'abandoned','outcome'=>'abandoned','result'=>null];
            $claimed=DB::table('mobile_operation_receipts')->insertOrIgnore($scope+[
                'operation'=>'abandoned','payload_hash'=>hash('sha256','wepos-operation-abandoned-v1'),
                'receipt'=>json_encode($marker,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            $row=DB::table('mobile_operation_receipts')->where($scope)->lockForUpdate()->first();
            if (!$row || $row->receipt===null) throw new OrderException('Bukti operasi belum dapat dipastikan.',409);
            return json_decode($row->receipt,true,512,JSON_THROW_ON_ERROR)+['replayed'=>!$claimed];
        },3);
    }

    private function scope(User $user,string $key): array
    {
        $key=strtolower($key);
        if (!CheckoutResolution::validEpoch($key)) throw new OrderException('Kunci operasi tidak valid.');
        return ['store_id'=>$user->store_id,'user_id'=>$user->id,'request_key'=>$key];
    }
}
