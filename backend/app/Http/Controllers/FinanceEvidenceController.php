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
        $data=$request->validate(['request_key'=>['required','uuid'],'kind'=>['required','in:standard_cost,supplier_credit,supplier_invoice'],
            'subject_id'=>['required','integer','min:1'],'variant_key'=>['nullable','integer','min:0'],
            'amount'=>['required','string','max:16'],'document_ref'=>['required','string','max:80'],
            'document_sha256'=>['required','regex:/\A[a-fA-F0-9]{64}\z/'],'reason'=>['required','string','max:255']]);
        return $this->respond(fn()=>$service->draft($request->user(),$data));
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
    private function respond(callable $fn)
    {
        try{return response()->json($fn())->header('Cache-Control','no-store, private');}
        catch(OrderException $e){return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');}
    }
}
