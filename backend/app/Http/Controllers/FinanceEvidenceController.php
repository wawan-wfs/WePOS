<?php
namespace App\Http\Controllers;

use App\Services\{FinanceAuthorizations,OrderException};
use Illuminate\Http\Request;
use Inertia\Inertia;

final class FinanceEvidenceController extends Controller
{
    public function index(Request $request,FinanceAuthorizations $service)
    {
        $data=$request->validate(['before'=>['nullable','integer','min:1']]);
        abort_unless(FinanceAuthorizations::canRead($request->user()),403);
        return Inertia::render('Operations/FinanceEvidence',['register'=>$service->listing($request->user(),isset($data['before'])?(int)$data['before']:null)]);
    }
    public function draft(Request $request,FinanceAuthorizations $service)
    {
        abort_unless(FinanceAuthorizations::canDraft($request->user()),403);
        $data=$request->validate(['request_key'=>['required','uuid'],'kind'=>['required','in:standard_cost,supplier_credit,supplier_invoice,supplier_invoice_partial,supplier_payment,inventory_opening,receivable_opening,receivable_collection,entity_opening,ap_bank_match,ar_bank_match,bank_match_reverse,pos_credit_issue,pos_credit_collection,pos_credit_reverse,pos_credit_void,historical_tender,supplier_expense_credit,supplier_expense_reverse,supplier_expense_debit,supplier_expense_debit_rev,warehouse_history_open,warehouse_history_v2,provider_payout,provider_payout_rev'],
            'opening_lines'=>['required_if:kind,entity_opening','array','list','min:2','max:8'],'opening_lines.*'=>['required','array:account,debit,credit'],
            'opening_lines.*.account'=>['required','string','max:40','distinct'],'opening_lines.*.debit'=>['required','integer','min:0','max:999999999999999'],'opening_lines.*.credit'=>['required','integer','min:0','max:999999999999999'],
            'warehouse_mapping'=>['required_if:kind,warehouse_history_open,warehouse_history_v2','array','list','min:1','max:500'],'warehouse_mapping.*'=>['required','array:ledger_id,warehouse_id,document_sha256'],
            'warehouse_mapping.*.ledger_id'=>['required','integer','min:1','distinct'],'warehouse_mapping.*.warehouse_id'=>['required','integer','min:1'],'warehouse_mapping.*.document_sha256'=>['required','regex:/\A[a-f0-9]{64}\z/'],
            'warehouse_physical'=>['required_if:kind,warehouse_history_open,warehouse_history_v2','array','list','min:1','max:100'],'warehouse_physical.*'=>['required','array:warehouse_id,quantity,variant_id'],'warehouse_physical.*.variant_id'=>['sometimes','integer','min:0'],'warehouse_physical.*.warehouse_id'=>['required','integer','min:1'],'warehouse_physical.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'warehouse_default_id'=>['required_if:kind,warehouse_history_open,warehouse_history_v2','integer','min:1'],
            'payout_net_minor'=>['required_if:kind,provider_payout,provider_payout_rev','integer','min:1','max:999999999999999'],'payout_fee_minor'=>['required_if:kind,provider_payout,provider_payout_rev','integer','min:0','max:999999999999999'],
            'provider_order_ref'=>['sometimes','string','max:80','regex:/\A[A-Za-z0-9._-]+\z/'],
            'credit_noncash_tenders'=>['sometimes','array','list','min:1','max:3'],'credit_noncash_tenders.*'=>['required','array:method,amount_minor,reference,document_sha256'],
            'credit_noncash_tenders.*.method'=>['required','in:card,qris,transfer','distinct'],'credit_noncash_tenders.*.amount_minor'=>['required','integer','min:1','max:999999999999999'],
            'credit_noncash_tenders.*.reference'=>['required','regex:/\A[A-Za-z0-9._-]{1,80}\z/'],'credit_noncash_tenders.*.document_sha256'=>['required','regex:/\A[a-f0-9]{64}\z/'],
            'credit_cash_minor'=>['sometimes','integer','min:0','max:999999999999999'],'credit_shift_id'=>['sometimes','integer','min:1'],
            'due_date'=>['required_if:kind,pos_credit_issue','nullable','date_format:Y-m-d'],
            'subject_id'=>['required','integer','min:1'],'variant_key'=>['nullable','integer','min:0'],
            'valuation_method'=>['required_if:kind,inventory_opening','nullable','in:fifo,weighted_average'],'source_digest'=>['required_if:kind,inventory_opening,pos_credit_issue,historical_tender,warehouse_history_open,warehouse_history_v2','nullable','regex:/\A[a-f0-9]{64}\z/'],
            'tax_minor'=>['sometimes','integer','min:0','max:999999999999999'],'freight_minor'=>['sometimes','integer','min:0','max:999999999999999'],
            'credit_allocations'=>['sometimes','array','list','min:1','max:200'],'credit_allocations.*'=>['required','array:invoice_id,return_ledger_id,quantity'],
            'credit_allocations.*.invoice_id'=>['required','integer','min:1'],'credit_allocations.*.return_ledger_id'=>['required','integer','min:1'],'credit_allocations.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'invoice_lines'=>['sometimes','array','list','min:1','max:100'],'invoice_lines.*'=>['required','array:ledger_id,quantity,unit_minor'],
            'invoice_lines.*.ledger_id'=>['required','integer','min:1','distinct'],'invoice_lines.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'invoice_lines.*.unit_minor'=>['required','integer','min:0','max:999999999999999'],
            'amount'=>['required','string','max:16'],'document_ref'=>['required','string','max:80'],
            'document_sha256'=>['required','regex:/\A[a-fA-F0-9]{64}\z/'],'reason'=>['required','string','max:255']]);
        return $this->respond(fn()=>$service->draft($request->user(),$data));
    }
    public function warehouseHistoryPreview(Request $request,int $id,\App\Services\WarehouseHistoricalSales $service)
    {
        $data=$request->validate(['history_version'=>['sometimes','integer','in:1,2'],'warehouse_mapping'=>['required','array','list','min:1','max:500'],'warehouse_mapping.*'=>['required','array:ledger_id,warehouse_id,document_sha256'],
            'warehouse_mapping.*.ledger_id'=>['required','integer','min:1','distinct'],'warehouse_mapping.*.warehouse_id'=>['required','integer','min:1'],'warehouse_mapping.*.document_sha256'=>['required','regex:/\A[a-f0-9]{64}\z/'],
            'warehouse_physical'=>['required','array','list','min:1','max:100'],'warehouse_physical.*'=>['required','array:warehouse_id,quantity,variant_id'],'warehouse_physical.*.variant_id'=>['sometimes','integer','min:0'],'warehouse_physical.*.warehouse_id'=>['required','integer','min:1'],'warehouse_physical.*.quantity'=>['required','integer','min:1','max:2147483647'],
            'warehouse_default_id'=>['required','integer','min:1']]);
        $service=($data['history_version']??1)==2?app(\App\Services\WarehouseHistoricalTransactions::class):$service;
        return $this->respond(fn()=>$service->preview($request->user(),$id,['warehouse_mapping'=>json_encode($data['warehouse_mapping'],JSON_THROW_ON_ERROR),
            'warehouse_physical'=>json_encode($data['warehouse_physical'],JSON_THROW_ON_ERROR),'warehouse_default_id'=>(int)$data['warehouse_default_id']]));
    }
    public function decide(Request $request,int $id,FinanceAuthorizations $service)
    {
        abort_unless(FinanceAuthorizations::canDraft($request->user()),403);
        $data=$request->validate(['decision'=>['required','in:approve,reject,cancel'],'reason'=>['required','string','max:255']]);
        return $this->respond(fn()=>$service->decide($request->user(),$id,$data['decision'],$data['reason']));
    }
    public function credit(Request $request,int $id,\App\Services\ProcurementAccounts $service)
    {
        abort_unless(FinanceAuthorizations::canDraft($request->user())&&$request->user()->hasRole('owner'),403);
        $data=$request->validate(['action'=>['required','in:apply,reverse'],'reason'=>['required','string','max:255'],'confirm'=>['required','accepted']]);
        return $this->respond(fn()=>$service->credit($request->user(),$id,$data['action'],$data['reason']));
    }
    public function receipt(Request $request,int $id,\App\Services\ReceiptEvidence $service)
    {
        abort_unless(FinanceAuthorizations::canDraft($request->user()),403);
        return $this->respond(fn()=>$service->batch((int)$request->user()->store_id,$id));
    }
    public function reversePayment(Request $request,int $id,\App\Services\ProcurementAccounts $service)
    {
        abort_unless(FinanceAuthorizations::canDraft($request->user())&&$request->user()->hasRole('owner'),403);
        $data=$request->validate(['reason'=>['required','string','max:255'],'confirm'=>['required','accepted']]);
        return $this->respond(fn()=>$service->reversePayment($request->user(),$id,$data['reason']));
    }
    public function reverseCollection(Request $request,int $id,\App\Services\ReceivableGl $service)
    {
        abort_unless(FinanceAuthorizations::canDraft($request->user())&&$request->user()->hasRole('owner'),403);
        $data=$request->validate(['reason'=>['required','string','max:255'],'confirm'=>['required','accepted']]);
        return $this->respond(fn()=>$service->reverse($request->user(),$id,$data['reason']));
    }
    private function respond(callable $fn)
    {
        try{return response()->json($fn())->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
}
