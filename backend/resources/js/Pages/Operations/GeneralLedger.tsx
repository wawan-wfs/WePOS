import React,{useRef,useState} from 'react';
import {Head,Link} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {apiRequest} from '@/lib/api';

type Aging={as_of:string;buckets:Record<string,number>;total_minor:number;data:{customer_id:number;authorization_id:number;due_date:string|null;outstanding_minor:number;bucket:string}[];scope:string};
type CreditAging={as_of:string;total_minor:number;scope:string;data:{order_id:number;customer_id:number;due_date:string;outstanding_minor:number;collected_minor:number;state:string;bucket:string}[];entries:{id:number;kind:string;amount_minor:number;authorization_id:number}[]};
type Trial={accounts:{account:string;debit:number;credit:number}[];debit:number;credit:number;counts:Record<string,number>;inventory_profiles:number;scope:string;posting_period?:{from:string;to:string;accounts:{account:string;opening_minor:number;debit_minor:number;credit_minor:number;closing_minor:number}[]};source_coverage:Record<string,{count:number|null;sample_ids:number[]}|boolean|string[]>;subledger_reconciliation:Record<string,{journal_minor:number;source_minor:number}>};
const money=(n:number)=>new Intl.NumberFormat('id-ID',{style:'currency',currency:'IDR',minimumFractionDigits:2}).format(n/100);
const names:Record<string,string>={inventory:'Persediaan',opening_equity:'Ekuitas pembukaan persediaan',cost_of_goods_sold:'Harga pokok penjualan',supplier_payable:'Utang supplier',accounts_receivable:'Piutang pelanggan',receivable_opening_equity:'Ekuitas pembukaan piutang',cash:'Kas',sales_revenue:'Pendapatan penjualan',tax_payable:'Utang pajak',goods_received_clearing:'Clearing barang diterima',supplier_return_clearing:'Clearing retur supplier',payment_attestation_clearing:'Clearing bukti pembayaran',collection_attestation_clearing:'Clearing bukti penerimaan'};
export default function GeneralLedger(){
    const [report,setReport]=useState<Trial|null>(null),[busy,setBusy]=useState(false),[error,setError]=useState('');
    const [aging,setAging]=useState<Aging|null>(null);
    const [credit,setCredit]=useState<CreditAging|null>(null);
    const lock=useRef(false);
    const [from,setFrom]=useState(''),[to,setTo]=useState('');
    async function loadCredit(){if(lock.current)return;lock.current=true;setBusy(true);setError('');setCredit(null);try{const r=await apiRequest<CreditAging>('/operations/general-ledger/credit-aging');if(!r.ok||r.data.scope!=='pos_credit_orders_only'){setError(r.error??'Piutang POS belum terverifikasi.');return;}setCredit(r.data);}finally{lock.current=false;setBusy(false);}}
    async function loadAging(){if(lock.current)return;lock.current=true;setBusy(true);setError('');setAging(null);try{const r=await apiRequest<Aging>('/operations/general-ledger/aging');if(!r.ok||r.data.scope!=='approved_external_openings_only'){setError(r.error??'Aging belum terverifikasi.');return;}setAging(r.data);}finally{lock.current=false;setBusy(false);}}
    async function run(){
        if(lock.current)return;lock.current=true;setBusy(true);setReport(null);setError('');
        try{
            const r=await apiRequest<Trial>('/operations/general-ledger/report'+(from&&to?'?'+new URLSearchParams({from,to}).toString():''));
            if(!r.ok||r.data.scope!=='enrolled_pilot_entries_only'||r.data.debit!==r.data.credit){setError(r.error??'Neraca belum terverifikasi.');return;}
            setReport(r.data);
        }finally{lock.current=false;setBusy(false);}
    }
    return <AuthenticatedLayout title="General ledger pilot">
        <Head title="General ledger pilot"/>
        <main className="space-y-6">
            <section className="rounded-3xl border p-6 sm:p-8 space-y-4">
                <div className="flex flex-wrap justify-between items-start gap-4">
                    <div><p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Finance workspace</p><h2 className="text-3xl font-bold mt-2">Neraca saldo pilot</h2></div>
                    <button className="border rounded-xl px-5 py-3 font-semibold" disabled={busy} onClick={run}>{busy?'Memverifikasi…':'Verifikasi dan muat'}</button>
                </div>
                <div className="flex flex-wrap gap-3"><label>Posting mulai<input type="date" value={from} onChange={e=>setFrom(e.target.value)} className="block border rounded-lg p-2 bg-transparent"/></label><label>Sampai<input type="date" value={to} onChange={e=>setTo(e.target.value)} className="block border rounded-lg p-2 bg-transparent"/></label></div>
                <p className="text-sm text-muted">Kumulatif sejak posting pertama: tender, persediaan yang memiliki pembukaan disetujui, utang supplier, dan piutang pembukaan. Bukan laporan keuangan seluruh toko. Clearing bukan verifikasi rekening bank.</p>
                <nav className="flex flex-wrap gap-4 text-sm underline"><Link href="/operations/finance-evidence">Register persetujuan</Link><Link href="/operations/reconciliation">Rekonsiliasi periode</Link></nav>
            </section>
            {error&&<p role="alert" className="border rounded-xl p-4">{error}</p>}
            {!report&&!busy&&!error&&<p className="text-muted text-sm">Jalankan verifikasi untuk menampilkan saldo. Tidak ada posting baru saat membaca laporan.</p>}
            <section className="border rounded-2xl p-5 space-y-3">
                <div className="flex flex-wrap gap-3 justify-between items-center"><h3 className="text-lg font-semibold">Aging piutang eksternal</h3><button className="border rounded-xl px-4 py-2" disabled={busy} onClick={loadAging}>Verifikasi aging</button></div>
                <p className="text-sm text-muted">Saldo awal disetujui dan penerimaan/reversal. Jatuh tempo yang tidak tercatat tetap tidak diketahui.</p>
                {aging&&<><p className="text-sm">Per {aging.as_of} · total {money(aging.total_minor)}</p><div className="grid grid-cols-2 sm:grid-cols-4 gap-2">{Object.entries(aging.buckets).map(([k,v])=><div className="border rounded-xl p-3" key={k}><p>{k}</p><strong>{money(v)}</strong></div>)}</div><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr><th>Pelanggan</th><th>Jatuh tempo</th><th>Bucket</th><th>Saldo</th></tr></thead><tbody>{aging.data.map(r=><tr className="border-t" key={r.authorization_id}><td className="p-2">#{r.customer_id} / #{r.authorization_id}</td><td>{r.due_date??'Tidak diketahui'}</td><td>{r.bucket}</td><td>{money(r.outstanding_minor)}</td></tr>)}</tbody></table></div></>}
            </section>
            <section className="border rounded-2xl p-5 space-y-3"><div className="flex justify-between gap-3 flex-wrap"><h3 className="text-lg font-semibold">Piutang penjualan POS</h3><button disabled={busy} onClick={loadCredit} className="border rounded-xl px-4 py-2">Verifikasi lifecycle</button></div>
                <p className="text-sm text-muted">Kas kredit tercatat terpisah pada shift yang disetujui; collection eksternal bukan kas. Saldo berdasarkan replay jurnal.</p>
                {credit&&<><strong>Total outstanding {money(credit.total_minor)}</strong><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr><th>Order</th><th>Pelanggan</th><th>Jatuh tempo</th><th>Status</th><th>Saldo</th></tr></thead><tbody>{credit.data.map(r=><tr className="border-t" key={r.order_id}><td>#{r.order_id}</td><td>#{r.customer_id}</td><td>{r.due_date}</td><td>{r.state} / {r.bucket}</td><td>{money(r.outstanding_minor)}</td></tr>)}</tbody></table></div><details><summary>Jurnal terbaru</summary>{credit.entries.map(e=><p key={e.id}>#{e.id} · {e.kind} · {money(e.amount_minor)} · otorisasi #{e.authorization_id}</p>)}</details></>}
            </section>
            {report&&<>
                {report.posting_period&&<section className="border rounded-2xl p-5 space-y-3"><h3 className="font-semibold">Mutasi posting {report.posting_period.from} — {report.posting_period.to}</h3><p className="text-sm text-muted">Tanggal posting, bukan tanggal ekonomi historis; saldo awal + mutasi = saldo akhir.</p><div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr><th>Akun</th><th>Awal</th><th>Debit</th><th>Kredit</th><th>Akhir</th></tr></thead><tbody>{report.posting_period.accounts.map(r=><tr key={r.account} className="border-t"><td>{names[r.account]??r.account}</td><td>{money(r.opening_minor)}</td><td>{money(r.debit_minor)}</td><td>{money(r.credit_minor)}</td><td>{money(r.closing_minor)}</td></tr>)}</tbody></table></div></section>}
                <section className="grid sm:grid-cols-3 gap-3" aria-label="Ringkasan neraca">
                    {[['Total debit',money(report.debit)],['Total kredit',money(report.credit)],['Profil persediaan',String(report.inventory_profiles)]].map(([k,v])=><div className="border rounded-2xl p-5" key={k}><p className="text-sm text-muted">{k}</p><strong className="text-xl tabular-nums">{v}</strong></div>)}
                </section>
                <section className="border rounded-2xl p-5 space-y-3">
                    <h3 className="font-semibold">Cakupan jurnal</h3><div className="grid grid-cols-2 sm:grid-cols-4 gap-3">{Object.entries(report.counts).map(([k,v])=><div key={k} className="border rounded-xl p-3"><p className="text-xs uppercase">{k}</p><strong>{v}</strong></div>)}</div>
                    <p className="text-xs text-muted">Termasuk pembukaan entitas tambahan dan matching bank terdokumentasi jika disetujui. Tidak mencakup transaksi lama yang tidak diposting, verifikasi provider, jurnal penyesuaian umum. Jurnal POS credit dicatat terpisah dari tender.</p>
                </section>
                <section className="border rounded-2xl p-5 space-y-4"><h3 className="font-semibold">Rekonsiliasi sumber dan cakupan histori</h3><p className="text-sm text-muted">Neraca seimbang tidak membuktikan kelengkapan seluruh entitas. Jumlah berikut adalah kesenjangan yang dapat diidentifikasi.</p>
                    <div className="grid sm:grid-cols-3 gap-3">{Object.entries(report.subledger_reconciliation).map(([k,v])=><div className="rounded-xl border p-3" key={k}><p>{names[k]??k}</p><strong>{money(v.source_minor)}</strong><p className="text-xs">Jurnal = subledger</p></div>)}</div>
                    {Object.entries(report.source_coverage).filter(([,v])=>typeof v==='object'&&!Array.isArray(v)).map(([k,v])=>{const g=v as {count:number;sample_ids:number[]};return <div key={k} className="border-t pt-2"><strong>{k}: {g.count}</strong><p className="text-xs">Contoh ID: {g.sample_ids.join(', ')||'—'}</p></div>})}
                    <p className="text-xs">Belum mencakup seluruh beban dan saldo eksternal historis, serta kuantitas invoice parsial atau seluruh varian.</p></section>
                <section className="border rounded-2xl p-5 space-y-4"><h3 className="text-lg font-semibold">Mutasi dan saldo akun</h3>
                    <div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="border-b"><th scope="col" className="text-left p-3">Akun</th><th scope="col" className="text-right p-3">Debit</th><th scope="col" className="text-right p-3">Kredit</th><th scope="col" className="text-right p-3">Saldo D/K</th></tr></thead><tbody>
                        {report.accounts.map(a=><tr className="border-b" key={a.account}><th scope="row" className="text-left p-3"><span className="block">{names[a.account]??a.account}</span><span className="text-xs font-normal text-muted">{a.account}</span></th><td className="p-3 text-right tabular-nums">{money(a.debit)}</td><td className="p-3 text-right tabular-nums">{money(a.credit)}</td><td className="p-3 text-right tabular-nums">{money(Math.abs(a.debit-a.credit))} {a.debit>=a.credit?'D':'K'}</td></tr>)}
                    </tbody></table></div>
                    {!report.accounts.length&&<p className="text-sm text-muted">Belum ada jurnal yang diposting.</p>}
                </section>
            </>}
        </main>
    </AuthenticatedLayout>;
}
