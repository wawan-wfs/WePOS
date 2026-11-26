import React,{useState} from 'react';
import {Head,Link,router} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {Warehouse,Search,ArrowLeft,RefreshCw} from 'lucide-react';
type Row={id:number;product:string;variant:string|null;warehouse:string;quantity:number;revision:number;warehouse_id:number;default_warehouse_id:number};
type Props={rows:Row[];page:number;last_page:number;total:number;q:string;pilot_enabled:boolean;as_of:string};
export default function WarehouseBalances({rows,page,last_page,total,q,pilot_enabled,as_of}:Props){
 const [search,setSearch]=useState(q);
 const visit=(p:number)=>router.get('/warehouse-balances',{q:search,page:p});
 return <AuthenticatedLayout title="Saldo lokasi">
  <Head title="Saldo lokasi"/>
  <div className="space-y-5">
   <section className="rounded-2xl border p-6" style={{borderColor:'var(--border-primary)',background:'var(--bg-secondary)'}}>
    <div className="flex justify-between flex-wrap gap-4"><div><Warehouse size={24}/><h2 className="text-2xl font-bold mt-2">Saldo aktual per lokasi</h2><p className="text-sm text-muted mt-2">Hanya produk yang diaktifkan secara eksplisit. Stok produk lain tidak diatribusikan ke lokasi.</p></div>
    <Link href="/warehouse-control" className="btn btn-secondary"><ArrowLeft size={16}/>Kendali warehouse</Link></div>
    <div className="mt-4 text-sm">{pilot_enabled?'Pilot stok lokasi diizinkan':'Pilot stok lokasi nonaktif'} · {total} catatan saldo · {new Date(as_of).toLocaleString('id-ID')}</div>
    <p className="text-xs text-muted mt-2">Aktivasi dan transfer melalui operasi mobile berizin. Tidak ada koreksi otomatis atau estimasi saldo yang belum dialokasikan.</p>
   </section>
   <section className="rounded-2xl border p-5" style={{borderColor:'var(--border-primary)'}}>
    <form className="flex flex-wrap gap-3 mb-5" onSubmit={e=>{e.preventDefault();visit(1);}}>
     <input aria-label="Cari produk atau lokasi" className="border rounded-xl p-3 bg-transparent flex-1" maxLength={80} value={search} onChange={e=>setSearch(e.target.value)} placeholder="Produk, SKU, lokasi"/>
     <button className="btn btn-primary"><Search size={16}/>Cari</button><button type="button" className="btn btn-secondary" onClick={()=>router.reload()} aria-label="Muat ulang"><RefreshCw size={16}/></button>
    </form>
    {rows.length===0?<p className="text-center text-muted p-8">Belum ada saldo lokasi yang tercatat.</p>:<div className="overflow-x-auto"><table className="text-sm w-full text-left">
     <thead><tr>{['Produk','Varian','Lokasi','Saldo','Revisi'].map(x=><th className="p-3" scope="col" key={x}>{x}</th>)}</tr></thead>
     <tbody>{rows.map(r=><tr key={r.id} className="border-t"><td className="p-3 font-medium">{r.product}</td><td className="p-3">{r.variant??'—'}</td><td className="p-3">{r.warehouse}{Number(r.warehouse_id)===Number(r.default_warehouse_id)?' · Default POS':''}</td><td className="p-3 tabular-nums">{r.quantity}</td><td className="p-3 tabular-nums">{r.revision}</td></tr>)}</tbody>
    </table></div>}
    <div className="flex justify-between items-center mt-4"><button className="btn btn-secondary" disabled={page<=1} onClick={()=>visit(page-1)}>Sebelumnya</button><span>{page} / {last_page}</span><button className="btn btn-secondary" disabled={page>=last_page||page>=1000} onClick={()=>visit(page+1)}>Berikutnya</button></div>
   </section>
  </div>
 </AuthenticatedLayout>;
}
