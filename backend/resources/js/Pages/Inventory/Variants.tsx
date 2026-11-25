import React,{useState} from 'react';
import {Head,Link,router} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {Boxes,AlertTriangle,Layers,Search,RefreshCw,ArrowLeft} from 'lucide-react';
type Row={id:number;name:string;sku:string|null;stock:number;allocated:number;variants_count:number;active:boolean};
type Variant={id:number;name:string;sku:string|null;stock_quantity:number;stock_revision:number;is_active:boolean;cost_price:string|null};
type Props={valuation:{known_value:string;unknown_units:number};rows:Row[];meta:{current_page:number;last_page:number;total:number};selected:{id:number;name:string}|null;
 variants:{data:Variant[];current_page:number;last_page:number}|null;filters:{q:string;product_id:number|null};as_of:string;enabled:boolean};
export default function Variants({rows,meta,selected,variants,filters,as_of,enabled,valuation}:Props){
 const [q,setQ]=useState(filters.q);
 const visit=(patch:Record<string,string|number|null>)=>router.get('/inventory/variants',{...filters,page:meta.current_page,...patch},{preserveScroll:true});
 const bad=rows.filter(r=>r.stock!==r.allocated).length;
 const units=rows.reduce((s,r)=>s+r.stock,0);
 return <AuthenticatedLayout title="Integritas stok varian">
  <Head title="Integritas stok varian"/>
  <div className="space-y-6">
   <section className="rounded-2xl border p-6" style={{background:'var(--bg-secondary)',borderColor:'var(--border-primary)'}}>
    <div className="flex flex-wrap items-start justify-between gap-4">
     <div><p className="text-xs uppercase tracking-widest text-muted">WePOS · Warehouse control</p>
      <h2 className="text-2xl font-bold mt-1">Alokasi persediaan per varian</h2>
      <p className="text-sm text-muted mt-2">Pantau keseimbangan stok produk dan varian tanpa koreksi otomatis.</p></div>
     <Link href="/inventory" className="inline-flex items-center gap-2 text-sm"><ArrowLeft size={16}/>Inventaris</Link>
    </div>
    <div role="status" className="mt-5 flex items-center gap-2 text-sm"><Layers size={16}/>{enabled?'Pilot varian diizinkan oleh konfigurasi':'Pilot varian nonaktif'} · {new Date(as_of).toLocaleString('id-ID')}</div>
   </section>
   <div className="grid gap-4 sm:grid-cols-3">
    {[{label:'Produk mode varian',value:meta.total,icon:Layers},{label:'Unit pada halaman',value:units,icon:Boxes},{label:'Selisih pada halaman',value:bad,icon:AlertTriangle}].map(({label,value,icon:Icon})=>
      <section key={label} className="rounded-2xl border p-5" style={{borderColor:'var(--border-primary)'}}><Icon size={20}/><p className="text-sm text-muted mt-3">{label}</p><p className="text-3xl font-semibold tabular-nums">{value}</p></section>)}
   </div>
   <section className="rounded-2xl border p-5" style={{borderColor:'var(--border-primary)'}}>
    <div className="flex flex-wrap justify-between items-center gap-4"><div><h3 className="font-semibold">Estimasi nilai persediaan varian</h3><p className="text-2xl font-bold tabular-nums mt-2">{new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR'}).format(Number(valuation.known_value))}</p><p className="text-sm text-muted">{valuation.unknown_units} unit tanpa harga modal; tidak dihitung. Berdasarkan harga pembelian terakhir, bukan HPP historis.</p></div><a href="/inventory/variants/export" className="btn btn-secondary">Ekspor CSV</a></div>
   </section>
   <section className="rounded-2xl border p-5" style={{borderColor:'var(--border-primary)'}}>
    <form className="flex flex-wrap gap-3 mb-5" onSubmit={e=>{e.preventDefault();visit({q,page:1,product_id:null});}}>
      <label className="flex-1 min-w-[160px]"><span className="sr-only">Cari produk</span><input maxLength={80} value={q} onChange={e=>setQ(e.target.value)} placeholder="Nama, SKU, barcode" className="w-full rounded-xl border bg-transparent p-3"/></label>
      <button className="btn btn-primary inline-flex items-center gap-2" type="submit"><Search size={16}/>Cari</button>
      <button className="btn btn-secondary" type="button" aria-label="Muat ulang" onClick={()=>router.reload()}><RefreshCw size={16}/></button>
    </form>
    {rows.length===0?<div className="p-8 text-center text-muted">Belum ada produk mode varian dalam hasil ini. Produk lama tidak dimigrasikan otomatis.</div>:
     <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr>{['Produk','Saldo agregat','Alokasi varian','Selisih','Status','Detail'].map(t=><th key={t} scope="col" className="p-3">{t}</th>)}</tr></thead>
      <tbody>{rows.map(r=><tr key={r.id} className="border-t"><td className="p-3"><Link className="font-semibold underline" href={'/products/'+r.id}>{r.name}</Link><p className="text-xs text-muted">{r.sku??'—'} · {r.variants_count} varian</p></td>
       <td className="p-3 tabular-nums">{r.stock}</td><td className="p-3 tabular-nums">{r.allocated}</td><td className="p-3 tabular-nums">{r.stock-r.allocated}</td>
       <td className="p-3">{r.stock===r.allocated?'Seimbang':'Perlu rekonsiliasi'}{!r.active?' · Arsip':''}</td>
       <td className="p-3"><button className="underline" onClick={()=>visit({product_id:r.id})}>Lihat varian</button></td></tr>)}</tbody></table></div>}
    <div className="flex items-center justify-between mt-4"><button disabled={meta.current_page<=1} onClick={()=>visit({page:meta.current_page-1})}>Sebelumnya</button><span>{meta.current_page} / {meta.last_page}</span><button disabled={meta.current_page>=meta.last_page} onClick={()=>visit({page:meta.current_page+1})}>Berikutnya</button></div>
   </section>
   {selected&&variants&&<section className="rounded-2xl border p-5" style={{borderColor:'var(--border-primary)'}}>
     <div className="flex justify-between gap-4"><h3 className="text-lg font-bold">{selected.name}</h3><button className="underline" onClick={()=>visit({product_id:null})}>Tutup detail</button></div>
     <p className="text-sm text-muted">Revisi bertambah pada setiap mutasi. Data hanya-baca; mutasi dilakukan melalui operasi berizin.</p>
     <div className="overflow-x-auto mt-4"><table className="w-full text-sm text-left"><thead><tr>{['Varian','SKU','Saldo','Revisi','Modal terakhir','Status'].map(t=><th className="p-3" scope="col" key={t}>{t}</th>)}</tr></thead>
     <tbody>{variants.data.map(v=><tr className="border-t" key={v.id}><td className="p-3">{v.name}</td><td className="p-3">{v.sku??'—'}</td><td className="p-3">{v.stock_quantity}</td><td className="p-3">{v.stock_revision}</td><td className="p-3">{v.cost_price===null?'Belum diketahui':new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR'}).format(Number(v.cost_price))}</td><td className="p-3">{v.is_active?'Aktif':'Arsip'}</td></tr>)}</tbody></table></div>
     <div className="flex justify-between mt-4"><button disabled={variants.current_page<=1} onClick={()=>visit({variant_page:variants.current_page-1})}>Sebelumnya</button><span>{variants.current_page} / {variants.last_page}</span><button disabled={variants.current_page>=variants.last_page} onClick={()=>visit({variant_page:variants.current_page+1})}>Berikutnya</button></div>
   </section>}
   <p className="text-xs text-muted">Snapshot tampilan bukan audit konsisten lintas seluruh database. Jumlah selisih di atas hanya untuk halaman yang sedang dibuka.</p>
  </div>
 </AuthenticatedLayout>
}
