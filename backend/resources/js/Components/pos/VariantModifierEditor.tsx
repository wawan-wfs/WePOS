import React,{useState} from 'react';
import {router} from '@inertiajs/react';
import type {Product} from '@/types';
import {apiRequest} from '@/lib/api';

export function VariantModifierEditor({product,revisions}:{product:Product;revisions:Record<number,string>}){
    const [selected,setSelected]=useState<number|null>(null);
    const [inherit,setInherit]=useState(true);
    const [groups,setGroups]=useState<number[]>([]);
    const [inheritOptions,setInheritOptions]=useState(true);
    const [options,setOptions]=useState<number[]>([]);
    const [busy,setBusy]=useState(false);
    const [message,setMessage]=useState('');
    const variants=(product.variants??[]).filter(v=>v.is_active);
    if(!variants.length)return null;
    function pick(id:number){
        const v=variants.find(x=>x.id===id);
        setSelected(v?.id??null);setInherit(v?.modifier_group_ids==null);setGroups(v?.modifier_group_ids??[]);setInheritOptions(v?.modifier_option_ids==null);setOptions(v?.modifier_option_ids??[]);setMessage('');
    }
    async function save(){
        if(!selected||busy||!revisions[selected])return;
        setBusy(true);setMessage('');
        try{
            const r=await apiRequest('/products/'+product.id+'/variants/'+selected+'/modifier-policy','PUT',{inherit,group_ids:inherit?[]:groups,revision:revisions[selected],inherit_options:inheritOptions,option_ids:inheritOptions?[]:options.filter(id=>(product.modifiers??[]).some(m=>(inherit||groups.includes(m.id))&&(m.options??[]).some(o=>o.id===id&&o.is_active)))});
            if(!r.ok){setMessage(r.error??'Kebijakan belum tersimpan.');return;}
            setMessage('Kebijakan tersimpan.');router.reload({only:['product','variantModifierRevisions']});
        }finally{setBusy(false);}
    }
    return <section className="border rounded-2xl p-5 space-y-3 mb-5">
        <h3 className="text-lg font-semibold">Modifier per varian</h3>
        <p className="text-sm text-muted">Pilih grup modifier yang sudah terpasang pada produk. Inherit mengikuti aturan produk; pilihan kosong eksplisit berarti tanpa modifier.</p>
        <label>Varian<select className="block border rounded-lg p-2 bg-transparent w-full" value={selected??0} disabled={busy} onChange={e=>pick(Number(e.target.value))}><option value={0}>Pilih varian</option>{variants.map(v=><option key={v.id} value={v.id}>{v.name}</option>)}</select></label>
        {selected!==null&&<>
            <label className="flex gap-2"><input type="checkbox" checked={inherit} disabled={busy} onChange={e=>setInherit(e.target.checked)}/>Ikuti grup produk</label>
            {!inherit&&<div className="grid sm:grid-cols-2 gap-2">{(product.modifiers??[]).map(m=><label className="border rounded-lg p-2 flex gap-2" key={m.id}><input type="checkbox" checked={groups.includes(m.id)} disabled={busy} onChange={e=>setGroups(g=>e.target.checked?[...g,m.id]:g.filter(id=>id!==m.id))}/>{m.name}</label>)}</div>}
            <label className="flex gap-2"><input type="checkbox" checked={inheritOptions} disabled={busy} onChange={e=>setInheritOptions(e.target.checked)}/>Ikuti seluruh opsi aktif dalam grup terpilih</label>
            {!inheritOptions&&<div className="space-y-2">{(product.modifiers??[]).filter(m=>inherit||groups.includes(m.id)).map(m=><fieldset className="border rounded-xl p-3" key={m.id}><legend>{m.name} · min {Math.max(m.min_selections,m.is_required?1:0)}</legend><div className="grid sm:grid-cols-2 gap-2">{(m.options??[]).filter(o=>o.is_active).map(o=><label key={o.id} className="flex gap-2"><input type="checkbox" checked={options.includes(o.id)} disabled={busy} onChange={e=>setOptions(a=>e.target.checked?[...a,o.id]:a.filter(id=>id!==o.id))}/>{o.name}</label>)}</div></fieldset>)}</div>}
            <button className="border rounded-lg px-4 py-2" disabled={busy} onClick={save}>Simpan kebijakan</button>
        </>}
        {message&&<p role="status">{message}</p>}
    </section>;
}
