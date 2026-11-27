<?php

namespace App\Http\Controllers;

use App\Services\{OrderException,WarehouseRegistry};
use Illuminate\Http\Request;
use Inertia\Inertia;

final class WarehouseRegistryController extends Controller
{
    public function index(Request $request,WarehouseRegistry $registry)
    {
        $input=$request->validate(['q'=>['nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:1000']]);
        $data=$registry->index($request->user(),$input);
        if($request->expectsJson())return response()->json($data)->header('Cache-Control','no-store, private');
        return Inertia::render('Inventory/WarehouseRegistry',$data)->toResponse($request)->header('Cache-Control','no-store, private');
    }

    public function store(Request $request,WarehouseRegistry $registry)
    {
        return $this->save($request,$registry,null);
    }

    public function update(Request $request,WarehouseRegistry $registry,int $id)
    {
        return $this->save($request,$registry,$id);
    }

    private function save(Request $request,WarehouseRegistry $registry,?int $id)
    {
        $rules=['name'=>['required','string','max:150'],'code'=>['required','string','max:32','regex:/\A[A-Za-z0-9_-]+\z/'],
            'address'=>['nullable','string','max:500']];
        if($id!==null)$rules['revision']=['required','regex:/\A[a-f0-9]{64}\z/'];
        $data=$request->validate($rules);
        return $this->respond($request,fn()=>$registry->save($request->user(),$id,$data),$id===null?201:200);
    }

    public function state(Request $request,WarehouseRegistry $registry,int $id)
    {
        $data=$request->validate(['active'=>['required','boolean'],'revision'=>['required','regex:/\A[a-f0-9]{64}\z/']]);
        return $this->respond($request,fn()=>$registry->state($request->user(),$id,$data));
    }

    private function respond(Request $request,callable $fn,int $status=200)
    {
        try{
            $row=$fn();
            if($request->expectsJson())return response()->json(['record'=>$row],$status)->header('Cache-Control','no-store, private');
            return back()->with('success','Metadata lokasi tersimpan.');
        }catch(OrderException $e){
            if($request->expectsJson())return response()->json(['message'=>$e->getMessage()],$e->status)->header('Cache-Control','no-store, private');
            return back()->withErrors(['warehouse'=>$e->getMessage()]);
        }
    }
}
