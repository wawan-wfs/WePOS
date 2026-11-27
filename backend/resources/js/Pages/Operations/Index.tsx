import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';

const titles: Record<string,string> = {orders:'Order', refunds:'Refund', shifts:'Shift', inventory:'Persediaan',
    movements:'Mutasi stok', suppliers:'Supplier', purchases:'Pembelian', tables:'Meja', vouchers:'Voucher', customers:'Pelanggan'};
const links: Record<string,string> = {orders:'/orders',refunds:'/orders',shifts:'/shifts',inventory:'/inventory',
    movements:'/inventory',suppliers:'/suppliers',purchases:'/purchase-orders',tables:'/tables',vouchers:'/discounts',customers:'/customers'};
type Row = {id:number;title:string;subtitle:string|null;status:string;value:string|number|null;detail:string|null};
type Result = {module:string;data:Row[];meta:{current_page:number;last_page:number;total:number};currency:string;as_of:string};
export default function Operations({modules,result,query}: {modules:string[];result:Result|null;query:string}) {
    const [search,setSearch]=useState(query);
    const [busy,setBusy]=useState(false);
    const visit=(module:string,page=1,q=search)=>router.get('/operations',{module,page,q},{
        preserveState:true, preserveScroll:true,onStart:()=>setBusy(true),onFinish:()=>setBusy(false)
    });
    const value=(row:Row)=>row.value==null?'—':['orders','refunds','shifts','purchases'].includes(result?.module??'')
        ?new Intl.NumberFormat('id-ID',{style:'currency',currency:result?.currency??'IDR'}).format(Number(row.value)):String(row.value);
    return <AuthenticatedLayout title="Workspace Operasional">
        <Head title="Workspace Operasional"/>
        <div className="space-y-5" aria-busy={busy}>
            <section className="rounded-2xl border p-6" style={{background:'var(--bg-secondary)',borderColor:'var(--border-primary)'}}>
                <p className="text-xs font-semibold uppercase tracking-widest text-muted">WePOS / Operations</p>
                <h2 className="text-2xl font-bold mt-2">Pusat kendali toko</h2>
                <p className="text-sm text-muted mt-1">Data aktual berdasarkan izin akun. Perubahan transaksi dilakukan melalui modul asli.</p>
                <div className="mt-5 flex flex-wrap gap-2">
                    {modules.map(m=><button key={m} type="button" disabled={busy} aria-pressed={result?.module===m}
                        className={'px-4 py-2 rounded-xl border text-sm font-medium '+(result?.module===m?'bg-indigo-600 text-white':'')}
                        onClick={()=>{setSearch('');visit(m,1,'')}}>{titles[m]??m}</button>)}
                </div>
            </section>
            {result ? <section className="rounded-2xl border overflow-hidden" style={{borderColor:'var(--border-primary)'}}>
                <div className="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div><h3 className="text-lg font-semibold">{titles[result.module]}</h3>
                    <p className="text-sm text-muted">{result.meta.total} catatan • {new Date(result.as_of).toLocaleString('id-ID')}</p></div>
                    <div className="flex flex-wrap gap-3"><a className="text-sm underline" href={'/operations/export?'+new URLSearchParams({module:result.module,page:String(result.meta.current_page),q:query}).toString()}>CSV halaman ini</a><Link href={links[result.module]} className="text-sm underline">Buka modul asli</Link></div>
                </div>
                <form className="flex gap-2 px-5 pb-4" onSubmit={e=>{e.preventDefault();visit(result.module,1)}}>
                    <input className="min-w-0 flex-1 rounded-lg border px-3 py-2 bg-transparent" aria-label="Cari catatan"
                        placeholder={result.module==='shifts'?'open / closed':'Cari catatan'} value={search} maxLength={80} onChange={e=>setSearch(e.target.value)}/>
                    <button disabled={busy} className="rounded-lg bg-indigo-600 text-white px-4">Cari</button>
                </form>
                <div className="overflow-x-auto"><table className="w-full text-sm text-left">
                    <thead className="text-muted border-y"><tr>{['Referensi','Status','Nilai','Keterangan'].map(h=><th key={h} scope="col" className="p-4">{h}</th>)}</tr></thead>
                    <tbody>{result.data.map(row=><tr key={row.id} className="border-b">
                        <td className="p-4 font-medium">{row.title}<div className="text-xs text-muted">{row.subtitle}</div></td>
                        <td className="p-4"><span className="rounded-full border px-2 py-1 text-xs">{row.status}</span></td>
                        <td className="p-4 tabular-nums">{value(row)}</td><td className="p-4">{row.detail??'—'}</td>
                    </tr>)}</tbody>
                </table></div>
                {!result.data.length && <p className="p-8 text-center text-muted">Tidak ada catatan yang sesuai.</p>}
                <div className="flex justify-between items-center p-4"><button disabled={busy||result.meta.current_page<=1}
                    onClick={()=>visit(result.module,result.meta.current_page-1)} className="border rounded-lg px-3 py-2 disabled:opacity-40">Sebelumnya</button>
                    <span className="text-sm">{result.meta.current_page} / {result.meta.last_page}</span>
                    <button disabled={busy||result.meta.current_page>=result.meta.last_page}
                    onClick={()=>visit(result.module,result.meta.current_page+1)} className="border rounded-lg px-3 py-2 disabled:opacity-40">Berikutnya</button></div>
            </section>:<p>Tidak ada modul yang diizinkan untuk akun ini.</p>}
        </div>
    </AuthenticatedLayout>;
}
