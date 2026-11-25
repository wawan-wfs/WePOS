<?php

namespace App\Http\Controllers\Mobile;

use App\Services\OperationsWorkspace;
use App\Services\OrderException;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceController
{
    public function __construct(private readonly OperationsWorkspace $workspace) {}

    public function modules(Request $request): JsonResponse
    {
        $user = $request->user();
        return $this->json(['modules'=>$this->workspace->modules($user),
            'can_plan'=>$user->checkPermissionTo('access_pos','web') && $user->checkPermissionTo('create_order','web'),
            'can_discount'=>$user->checkPermissionTo('apply_discount','web'),
            'financial_writes'=>false]);
    }

    public function listing(Request $request, string $module): JsonResponse
    {
        $data = $request->validate(['q'=>['sometimes','nullable','string','max:80'],
            'page'=>['sometimes','integer','min:1','max:100000']]);
        return $this->json($this->workspace->listing($request->user(),$module,$data));
    }

    public function order(Request $request, int $id): JsonResponse
    {
        return $this->json($this->workspace->order($request->user(),$id));
    }

    public function receipt(Request $request,int $id): JsonResponse
    {
        $input=$request->validate(['width'=>['sometimes','integer','in:32,48']]);
        $user=$request->user();
        $order=$this->workspace->order($user,$id);
        try{
            return $this->json(['text'=>\App\Services\ReceiptText::render($order,$user->store->name,(int)($input['width']??32)),
                'payment_status'=>$order['payment_status'],'as_of'=>now()->toISOString(),'internal_copy'=>true]);
        }catch(\InvalidArgumentException $e){
            return $this->json(['text'=>null,'internal_copy'=>true,'error'=>'Struk tidak dapat diformat.']);
        }
    }

    public function quote(Request $request, OrderService $orders): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->checkPermissionTo('create_order','web'),403);
        $data = $request->validate([
            'items'=>['required','array','list','min:1','max:100'],
            'items.*'=>['required','array:product_id,variant_id,quantity,modifiers'],
            'items.*.product_id'=>['required','integer','min:1'],
            'items.*.variant_id'=>['nullable','integer','min:1'],
            'items.*.quantity'=>['required','integer','min:1','max:999'],
            'items.*.modifiers'=>['sometimes','array','list','max:30'],
            'items.*.modifiers.*'=>['required','array:modifier_option_id'],
            'items.*.modifiers.*.modifier_option_id'=>['required','integer','min:1'],
            'discount_id'=>['nullable','integer','min:1'],
            'discount_amount'=>['nullable','integer','min:0','max:1000000000'],
        ]);
        $manual = (int) ($data['discount_amount'] ?? 0);
        $voucher = isset($data['discount_id']) ? (int) $data['discount_id'] : null;
        abort_if($voucher !== null && $manual > 0,422,'Pilih voucher atau diskon manual.');
        abort_if(($voucher !== null || $manual > 0) && !$user->checkPermissionTo('apply_discount','web'),403);
        abort_unless($user->store->currency === 'IDR',422,'Pratinjau hanya mendukung IDR.');
        try {
            $priced = $orders->price($user->store,$data['items'],$voucher,$manual);
            $orders->assertStock($priced['lines']);
            return $this->json(['quote'=>[
                'subtotal'=>(int)$priced['subtotal'],'discount_amount'=>(int)$priced['discount_amount'],
                'tax_amount'=>(int)$priced['tax_amount'],'service_charge'=>(int)$priced['service_charge'],
                'total'=>(int)$priced['total'],
                'lines'=>array_map(fn ($i)=>['name'=>$i['name'],'quantity'=>$i['quantity'],'subtotal'=>$i['subtotal']],$priced['lines']),
            ],'preview_only'=>true,'stock_reserved'=>false,'as_of'=>now()->toISOString()]);
        } catch (OrderException $e) {
            return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');
        }
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control','no-store, private');
    }
}
