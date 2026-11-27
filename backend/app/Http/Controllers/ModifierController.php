<?php

namespace App\Http\Controllers;

use App\Models\Modifier;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\PosWriteGuard;
use Inertia\Inertia;
use Inertia\Response;

class ModifierController extends Controller
{
    /**
     * Display a listing of modifiers
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $modifiers = Modifier::where('store_id', $user->store_id)
            ->with(['options'=>fn($q)=>$q->where('is_active',true)])
            ->withCount('products')
            ->orderBy('name')
            ->get();

        return Inertia::render('Modifiers/Index', [
            'modifiers' => $modifiers,
        ]);
    }

    /**
     * Store a newly created modifier
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_required' => ['boolean'],
            'min_selections' => ['integer', 'min:0'],
            'max_selections' => ['integer', 'min:1', 'gte:min_selections'],
            'options' => ['required', 'array', 'min:1'],
            'options.*.name' => ['required', 'string', 'max:100'],
            'options.*.price' => ['required', 'numeric', 'min:0'],
            'options.*.is_default' => ['boolean'],
        ]);

        $user = $request->user();

        $modifier = Modifier::create([
            'store_id' => $user->store_id,
            'name' => $validated['name'],
            'is_required' => $validated['is_required'] ?? false,
            'min_selections' => $validated['min_selections'] ?? 0,
            'max_selections' => $validated['max_selections'] ?? 1,
        ]);

        foreach ($validated['options'] as $option) {
            $modifier->options()->create([
                'name' => $option['name'],
                'price' => $option['price'],
                'is_default' => $option['is_default'] ?? false,
                'is_active' => true,
            ]);
        }

        return back()->with('success', 'Modifier berhasil ditambahkan.');
    }

    /**
     * Update the specified modifier
     */
    public function update(Request $request, Modifier $modifier)
    {
        $user = $request->user();

        if ($modifier->store_id !== $user->store_id) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_required' => ['boolean'],
            'min_selections' => ['integer', 'min:0'],
            'max_selections' => ['integer', 'min:1', 'gte:min_selections'],
            'options' => ['required', 'array', 'min:1'],
            'options.*.id' => ['nullable', 'integer','distinct'],
            'options.*.name' => ['required', 'string', 'max:100'],
            'options.*.price' => ['required', 'numeric', 'min:0'],
            'options.*.is_default' => ['boolean'],
        ]);

        DB::transaction(function()use($user,$modifier,$validated){
            $u=PosWriteGuard::operator($user);
            abort_unless($u->checkPermissionTo('edit_products','web'),403);
            \App\Models\Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
            $locked=Modifier::where('store_id',$u->store_id)->whereKey($modifier->id)->lockForUpdate()->firstOrFail();
            $ids=collect($validated['options'])->pluck('id')->filter()->map(fn($id)=>(int)$id)->values()->all();
            if($locked->options()->whereIn('id',$ids)->count()!==count($ids))
                throw \Illuminate\Validation\ValidationException::withMessages(['options'=>'Opsi bukan milik modifier ini.']);
            $min=max((int)($validated['min_selections']??0),($validated['is_required']??false)?1:0);
            $max=(int)($validated['max_selections']??1);
            if($min>$max||count($validated['options'])<$min)
                throw \Illuminate\Validation\ValidationException::withMessages(['options'=>'Batas pilihan tidak sesuai dengan jumlah opsi.']);
            $locked->update(['name'=>$validated['name'],'is_required'=>$validated['is_required']??false,
                'min_selections'=>$validated['min_selections']??0,'max_selections'=>$max]);
            $locked->options()->whereNotIn('id',$ids)->update(['is_active'=>false]);
            foreach($validated['options'] as $position=>$option){
                $fields=['name'=>$option['name'],'price'=>$option['price'],'is_default'=>$option['is_default']??false,'is_active'=>true,'position'=>$position];
                if(!empty($option['id']))$locked->options()->whereKey($option['id'])->update($fields);
                else $locked->options()->create($fields);
            }
            try{\App\Services\VariantMasterDataGuard::modifier($locked);}
            catch(\App\Services\OrderException $e){throw \Illuminate\Validation\ValidationException::withMessages(['options'=>$e->getMessage()]);}
        },3);

        return back()->with('success', 'Modifier berhasil diperbarui.');
    }

    /**
     * Remove the specified modifier
     */
    public function destroy(Request $request, Modifier $modifier)
    {
        $user = $request->user();

        if ($modifier->store_id !== $user->store_id) {
            abort(403);
        }

        DB::transaction(function()use($user,$modifier){
            $u=PosWriteGuard::operator($user);
            abort_unless($u->checkPermissionTo('edit_products','web'),403);
            \App\Models\Store::whereKey($u->store_id)->lockForUpdate()->firstOrFail();
            $locked=Modifier::where('store_id',$u->store_id)->whereKey($modifier->id)->lockForUpdate()->firstOrFail();
            $locked->update(['is_active'=>false]);
            try{\App\Services\VariantMasterDataGuard::modifier($locked);}
            catch(\App\Services\OrderException $e){throw \Illuminate\Validation\ValidationException::withMessages(['modifier'=>$e->getMessage()]);}
        },3);

        return back()->with('success', 'Modifier diarsipkan; histori opsi dipertahankan.');
    }
}
