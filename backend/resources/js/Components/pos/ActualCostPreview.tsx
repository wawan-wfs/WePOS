import React,{useState,useRef} from 'react';
import type {Product} from '@/types';
import {apiRequest} from '@/lib/api';

type Result={method:string;stock:number;value_minor:number;event_count:number;history_digest:string;preview_only:boolean;gl_posted:boolean};
export function ActualCostPreview({product}:{product:Product&{stock_mode?:'product'|'variant'}}){
    const [method,setMethod]=useState('fifo'),[variant,setVariant]=useState(0);
    const [busy,setBusy]=useState(false),[error,setError]=useState(''),[result,setResult]=useState<Result|null>(null);
    const locked=useRef(false);
    const variantMode=product.stock_mode==='variant';
    const money=(n:number)=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR'}).format(n/100);
    async function run(e:React.FormEvent){
        e.preventDefault();if(locked.current||(variantMode&&!variant))return;
        locked.current=true;setBusy(true);setError('');setResult(null);
        try{
            const query=new URLSearchParams({method,...(variantMode?{variant_id:String(variant)}:{})});
            const r=await apiRequest<Result>('/products/'+product.id+'/actual-cost-preview?'+query.toString());
            if(!r.ok||r.data.preview_only!==true){setError(r.error??'Bukti valuasi belum dapat diverifikasi.');return;}
            setResult(r.data);
        }catch{setError('Valuasi belum dapat diverifikasi.');}
        finally{locked.current=false;setBusy(false);}
    }
    return <section className="border rounded-2xl p-5 space-y-3 mb-5">
        <p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Inventory evidence</p>
        <h3 className="text-lg font-semibold">Pratinjau valuasi histori</h3>
        <p className="text-sm text-muted">Replay bukti biaya akuisisi dari saldo nol. Tidak mengubah stok, mengaktifkan pilot atau membuat jurnal. Histori tidak lengkap akan ditolak.</p>
        <form onSubmit={run} className="flex flex-wrap gap-3 items-end">
            <label className="flex-1 min-w-40">Metode<select className="block w-full border rounded-lg p-2 bg-transparent" value={method} disabled={busy} onChange={e=>{setMethod(e.target.value);setResult(null);}}><option value="fifo">FIFO</option><option value="weighted_average">Weighted average</option></select></label>
            {variantMode&&<label className="flex-1 min-w-40">Varian<select className="block w-full border rounded-lg p-2 bg-transparent" value={variant} disabled={busy} onChange={e=>{setVariant(Number(e.target.value));setResult(null);}}><option value={0}>Pilih varian</option>{(product.variants??[]).map(v=><option key={v.id} value={v.id}>{v.name}</option>)}</select></label>}
            <button className="border rounded-lg px-4 py-2 font-semibold" disabled={busy||(variantMode&&!variant)}>{busy?'Memeriksa…':'Verifikasi histori'}</button>
        </form>
        {error&&<p role="alert" className="border rounded-xl p-3">{error}</p>}
        {result&&<div className="grid sm:grid-cols-3 gap-2" role="status">
            <div className="border rounded-xl p-3">Saldo<br/><strong>{result.stock}</strong></div>
            <div className="border rounded-xl p-3">Nilai persediaan<br/><strong>{money(result.value_minor)}</strong></div>
            <div className="border rounded-xl p-3">Mutasi terverifikasi<br/><strong>{result.event_count}</strong></div>
            <details className="sm:col-span-3"><summary>Digest histori</summary><p className="text-xs break-all">{result.history_digest}</p></details>
        </div>}
    </section>;
}
