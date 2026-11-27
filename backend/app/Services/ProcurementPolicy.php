<?php
namespace App\Services;

/** Pure authorization-independent transition and routing invariants. */
final class ProcurementPolicy
{
    public static function terminal(string $state,int $requester,int $actor,string $decision,bool $approver): string
    {
        if($state!=='pending'||$requester<1||$actor<1)throw new \InvalidArgumentException('Invalid pending return');
        if($decision==='cancel'&&$requester===$actor)return 'cancelled';
        if($decision==='reject'&&$requester!==$actor&&$approver)return 'rejected';
        if($decision==='approve'&&$requester!==$actor&&$approver)return 'approved';
        throw new \InvalidArgumentException('Invalid return decision');
    }

    public static function location(bool $tracked,bool $routingEnabled,?int $explicit,?int $original,string $reference,string $type,int $delta): ?int
    {
        if($explicit===null)return null;
        if(!$tracked||$explicit<1||$delta===0)throw new \InvalidArgumentException('Invalid routed stock');
        if($reference==='purchase_receipt_batch'&&$type==='in'&&$delta>0&&$routingEnabled&&$original===null)return $explicit;
        if($reference==='supplier_return_batch'&&$type==='out'&&$delta<0&&$original===$explicit)return $explicit;
        throw new \InvalidArgumentException('Invalid routing evidence');
    }
}
