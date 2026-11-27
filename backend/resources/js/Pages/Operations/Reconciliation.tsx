import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';

type Daily = {day:string;transactions:number;billed:number;posted:number};
type Mismatch = {id:number;order_number:string;billed:number|string;posted:number|string};
type FinanceEvidence = {receivable?:{complete:boolean;opening_minor:number|null;collection_minor:number|null;reversal_minor:number|null;movement_minor:number|null};payable?:{complete:boolean;invoice_minor:number|null;credit_minor:number|null;reversal_minor:number|null;payment_minor:number|null;payment_reversal_minor:number|null;movement_minor:number|null};actual_cost?:{complete:boolean;methods:string[];count:number|null;sale_minor:number|null;reversal_minor:number|null;gl_posted:boolean};journal_complete:boolean;limit_exceeded:boolean;invalid_entries:number|null;entries:number|null;accounts:{account:string;debit:number;credit:number}[];references_complete:boolean;cost_sale_minor:number|null;cost_reversal_minor:number|null;approved_credit_minor:number|null};
type Report = {period:string;from:string;to:string;timezone:string;currency:string;as_of:string;
    summary:{transactions:number;billed:number;posted:number;difference:number;mismatches:number;refund_count:number;refund_amount:number};
    daily:Daily[];mismatches:Mismatch[];finance_evidence?:FinanceEvidence|null;procurement_reference?:{complete:boolean;limit_exceeded:boolean;invalid_rows:number|null;receipt_value:string|null;return_value:string|null;receipt_rows:number|null;return_rows:number|null}|null};
export default function Reconciliation({report}:{report:Report}) {
    const s=report.summary;
    const procurement=report.procurement_reference;
    const finance=report.finance_evidence;
    const money=(value:number|string)=>new Intl.NumberFormat('id-ID',{style:'currency',currency:report.currency}).format(Number(value));
    const peak=Math.max(1,...report.daily.map(d=>Math.max(d.billed,d.posted)));
    return <AuthenticatedLayout title="Rekonsiliasi">
        <Head title="Rekonsiliasi pembayaran"/>
        <div className="space-y-6">
            <section className="rounded-2xl p-6 border" style={{background:'var(--bg-secondary)',borderColor:'var(--border-primary)'}}>
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div><p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Kontrol keuangan</p>
                        <h2 className="text-2xl font-bold">Rekonsiliasi pembayaran</h2>
                        <p className="text-sm text-muted mt-2">{report.from} — {report.to} · {report.timezone}</p></div>
                    <select aria-label="Periode" value={report.period} className="rounded-xl border p-3 bg-transparent"
                        onChange={e=>router.get('/operations/reconciliation',{period:e.target.value},{preserveScroll:true})}>
                        {Object.entries({today:'Hari ini',yesterday:'Kemarin','7days':'7 hari','30days':'30 hari'}).map(([k,v])=><option key={k} value={k}>{v}</option>)}
                    </select>
                </div>
                <p className="text-sm mt-4">Order yang saat ini lunas menurut tanggal dibuat. Refund menurut tanggal persetujuan. Bukan settlement bank atau laporan arus kas.</p>
            </section>
            {finance&&<section className="border rounded-2xl p-5 space-y-3">
                <div className="flex flex-wrap justify-between gap-2"><h3 className="text-lg font-semibold">Mutasi jurnal internal</h3><div className="flex flex-wrap gap-3"><Link className="underline text-sm" href="/operations/finance-evidence">Register persetujuan</Link><Link className="underline text-sm" href="/operations/general-ledger">Neraca saldo pilot</Link></div></div>
                <p className="text-sm text-muted">Hanya periode terpilih dan transaksi yang diposting sejak pilot aktif. Bukan neraca saldo penuh; non-tunai memakai akun clearing.</p>
                {!finance.journal_complete&&<p role="status">{finance.limit_exceeded?'Batas jurnal terlampaui.':'Jurnal tidak valid: '+finance.invalid_entries+'. Hanya subset valid.'}</p>}
                {!finance.limit_exceeded&&<div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr><th scope="col">Akun</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead><tbody>{finance.accounts.map(a=><tr key={a.account} className="border-t"><td className="p-2">{a.account}</td><td className="p-2 text-right">{money(a.debit/100)}</td><td className="p-2 text-right">{money(a.credit/100)}</td></tr>)}</tbody></table></div>}
                {finance.payable&&<section className="border rounded-xl p-4 space-y-2"><h4 className="font-semibold">Mutasi payable pilot</h4><p className="text-sm text-muted">Invoice yang dicocokkan, aplikasi kredit dan reversal; bukan saldo utang lengkap atau settlement.</p>
                    {finance.payable.complete?<div className="grid sm:grid-cols-2 gap-2">{[['Invoice',finance.payable.invoice_minor],['Kredit',finance.payable.credit_minor],['Reversal kredit',finance.payable.reversal_minor],['Pembayaran berbukti',finance.payable.payment_minor],['Reversal pembayaran',finance.payable.payment_reversal_minor],['Mutasi neto',finance.payable.movement_minor]].map(([k,v])=><div key={String(k)}>{k}: <strong>{money(Number(v)/100)}</strong></div>)}</div>:<p role="status">Bukti tidak lengkap.</p>}
                </section>}
                {finance.receivable&&<section className="border rounded-xl p-4 space-y-2"><h4 className="font-semibold">Mutasi piutang pembukaan</h4><p className="text-sm text-muted">Penerimaan berbukti dan reversal, bukan penjualan kredit POS.</p>
                    {finance.receivable.complete?<div className="grid sm:grid-cols-2 gap-2">{[['Pembukaan',finance.receivable.opening_minor],['Penerimaan',finance.receivable.collection_minor],['Reversal',finance.receivable.reversal_minor],['Mutasi neto',finance.receivable.movement_minor]].map(([k,v])=><div key={String(k)}>{k}: <strong>{money(Number(v)/100)}</strong></div>)}</div>:<p role="status">Bukti piutang tidak lengkap.</p>}
                </section>}
                {finance.actual_cost&&<section className="border rounded-xl p-4 space-y-2">
                    <h4 className="font-semibold">COGS berdasarkan replay biaya akuisisi</h4>
                    <p className="text-sm text-muted">Store-wide per produk/varian, hanya snapshot biaya. Lihat jurnal inventory GL terpisah untuk posting yang memiliki pembukaan disetujui.</p>
                    {finance.actual_cost.complete?<><p className="text-sm">{finance.actual_cost.count} mutasi · {finance.actual_cost.methods.join(', ')||'belum ada metode'}</p>
                    <div className="grid sm:grid-cols-2 gap-2"><div>Biaya penjualan: <strong>{money(Number(finance.actual_cost.sale_minor)/100)}</strong></div><div>Reversal: <strong>{money(Number(finance.actual_cost.reversal_minor)/100)}</strong></div></div></>:<p role="status">Bukti tidak lengkap atau melebihi batas.</p>}
                </section>}
                <h4 className="font-medium">Referensi non-posting</h4>
                {finance.references_complete?<div className="grid sm:grid-cols-3 gap-2">{[['Standar biaya penjualan',finance.cost_sale_minor],['Standar biaya reversal',finance.cost_reversal_minor],['Dokumen kredit supplier',finance.approved_credit_minor]].map(([label,value])=><div key={String(label)} className="border rounded-xl p-3"><p className="text-sm">{label}</p><strong>{money(Number(value)/100)}</strong></div>)}</div>:<p role="status">Referensi tidak lengkap atau melampaui batas.</p>}
            </section>}
            {procurement&&<section className="border rounded-2xl p-5 space-y-3" style={{borderColor:'var(--border-primary)'}}>
                <h3 className="text-lg font-semibold">Bukti nilai procurement</h3>
                <p className="text-sm text-muted">Nilai referensi penerimaan parsial dan retur fisik yang tercatat. Bukan saldo utang, kredit supplier, settlement, atau COGS.</p>
                {!procurement.complete&&<p role="status" className="text-sm font-medium">{procurement.limit_exceeded?'Batas 10.000 mutasi terlampaui; nilai tidak dihitung.':'Ada '+procurement.invalid_rows+' mutasi tidak valid; angka berikut hanya subset valid.'}</p>}
                {!procurement.limit_exceeded&&<div className="grid sm:grid-cols-2 gap-3">
                    <div className="rounded-xl border p-4"><p className="text-sm text-muted">Penerimaan teramati ({procurement.receipt_rows} mutasi)</p><p className="font-semibold tabular-nums">{procurement.receipt_value} {report.currency}</p></div>
                    <div className="rounded-xl border p-4"><p className="text-sm text-muted">Retur fisik teramati ({procurement.return_rows} mutasi)</p><p className="font-semibold tabular-nums">{procurement.return_value} {report.currency}</p></div>
                </div>}
            </section>}
            <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                {[['Tagihan lunas',money(s.billed)],['Payment ledger',money(s.posted)],['Selisih tagihan',money(s.difference)],['Order berselisih',String(s.mismatches)],['Transaksi',String(s.transactions)],['Refund disetujui',money(s.refund_amount)],['Jumlah refund',String(s.refund_count)]].map(([label,value])=>
                    <section key={label} className="border rounded-2xl p-5" style={{borderColor:'var(--border-primary)'}}>
                        <p className="text-sm text-muted">{label}</p><p className="text-xl font-bold tabular-nums mt-2">{value}</p>
                    </section>)}
            </div>
            <section className="border rounded-2xl p-5" style={{borderColor:'var(--border-primary)'}}>
                <h3 className="text-lg font-semibold mb-4">Tren harian</h3>
                <div className="space-y-4">
                    {report.daily.map(d=><div key={d.day} className="grid gap-2 sm:grid-cols-[100px_1fr_160px] items-center">
                        <span className="text-sm">{d.day}</span>
                        <div aria-label={'Tagihan '+money(d.billed)+', ledger '+money(d.posted)} className="space-y-1">
                            <div className="h-2 rounded-full bg-indigo-600" style={{width:Math.max(0,Math.min(100,d.billed/peak*100))+'%'}}/>
                            <div className="h-2 rounded-full bg-teal-600" style={{width:Math.max(0,Math.min(100,d.posted/peak*100))+'%'}}/>
                        </div>
                        <span className="text-sm tabular-nums text-right">{money(d.billed)}</span>
                    </div>)}
                </div>
                <p className="text-xs text-muted mt-4">Indigo = tagihan · Hijau kebiruan = ledger. Hari tanpa transaksi tetap ditampilkan.</p>
            </section>
            <section className="border rounded-2xl p-5" style={{borderColor:'var(--border-primary)'}}>
                <h3 className="text-lg font-semibold">Order yang perlu diperiksa</h3>
                <p className="text-sm text-muted mb-3">Maksimum 30 catatan terbaru, tanpa koreksi otomatis.</p>
                {report.mismatches.length===0?<p>Tidak ada selisih pada kriteria laporan ini.</p>:
                    <div className="overflow-x-auto"><table className="w-full text-sm text-left"><thead><tr>
                        {['Order','Tagihan','Ledger','Selisih'].map(x=><th scope="col" key={x} className="p-3">{x}</th>)}
                    </tr></thead><tbody>{report.mismatches.map(m=><tr className="border-t" key={m.id}>
                        <td className="p-3"><Link className="underline" href={'/orders/'+m.id}>{m.order_number}</Link></td>
                        <td className="p-3">{money(m.billed)}</td><td className="p-3">{money(m.posted)}</td>
                        <td className="p-3">{money(Number(m.billed)-Number(m.posted))}</td>
                    </tr>)}</tbody></table></div>}
                <p className="text-xs text-muted mt-4">Diperbarui {new Date(report.as_of).toLocaleString('id-ID')}</p>
            </section>
        </div>
    </AuthenticatedLayout>;
}
