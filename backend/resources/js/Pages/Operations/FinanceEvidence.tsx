import React,{useState,useRef} from 'react';
import {Head,Link,router} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {apiRequest} from '@/lib/api';

type Row={id:number;kind:string;subject_id:number;variant_key:number;supplier_id:number|null;document_ref:string;document_sha256:string;amount_minor:number;requested_by:number;decided_by:number|null;state:string;reason:string;decision_reason:string|null;decided_at:string|null};
type Payable={id:number;kind:string;supplier_id:number;authorization_id:number;invoice_authorization_id:number;amount_minor:number;reverses_id:number|null;reason:string;created_at:string};
type Register={data:Row[];next_before:number|null;actor_id:number;can_draft:boolean;can_approve:boolean;standard_cost_enabled:boolean;supplier_credit_enabled:boolean;supplier_payable_enabled:boolean;payable:{data:Payable[];truncated:boolean}};
const path='/operations/finance-evidence';
const initial={kind:'standard_cost',subject_id:'',variant_key:'0',amount:'',document_ref:'',document_sha256:'',reason:''};
const format=(v:number)=>new Intl.NumberFormat('id-ID',{minimumFractionDigits:2,maximumFractionDigits:2}).format(v/100);

export default function FinanceEvidence({register}:{register:Register}){
    const [form,setForm]=useState(initial);
    const [busy,setBusy]=useState(false);
    const [message,setMessage]=useState('');
    const [selected,setSelected]=useState<Row|null>(null);
    const [reason,setReason]=useState('');
    const key=useRef<string|null>(null);
    const locked=useRef(false);
    const enabled=form.kind==='standard_cost'?register.standard_cost_enabled:form.kind==='supplier_invoice'?register.supplier_payable_enabled:register.supplier_credit_enabled;
    const [creditAction,setCreditAction]=useState<'apply'|'reverse'>('apply');
    const [creditId,setCreditId]=useState('');
    const [creditReason,setCreditReason]=useState('');
    const update=(k:keyof typeof initial,v:string)=>setForm(f=>({...f,[k]:v}));
    async function draft(e:React.FormEvent){
        e.preventDefault();if(locked.current||!enabled||!register.can_draft)return;
        locked.current=true;setBusy(true);setMessage('');
        try{
            key.current??=crypto.randomUUID();
            const result=await apiRequest(path,'POST',{...form,subject_id:Number(form.subject_id),variant_key:form.kind==='standard_cost'?Number(form.variant_key):0,request_key:key.current});
            if(!result.ok){setMessage(result.error??'Dokumen belum terkonfirmasi. Jangan ganti data sebelum rekonsiliasi.');return;}
            key.current=null;setForm(initial);setMessage('Dokumen tersimpan. Persetujuan operator lain diperlukan; invoice yang cocok akan diposting ke subledger payable.');router.reload({only:['register']});
        }catch{setMessage('Respons tidak pasti. Ulangi dengan data dan kunci yang sama.');}
        finally{locked.current=false;setBusy(false);}
    }
    async function decide(decision:string){
        if(!selected||!reason.trim()||locked.current)return;
        locked.current=true;setBusy(true);setMessage('');
        try{
            const res=await apiRequest(path+'/'+selected.id+'/decision','POST',{decision,reason});
            if(!res.ok){setMessage(res.error??'Keputusan belum terkonfirmasi.');return;}
            setSelected(null);setReason('');setMessage('Keputusan tersimpan.');router.reload({only:['register']});
        }catch{setMessage('Periksa histori sebelum mengulang keputusan.');}
        finally{locked.current=false;setBusy(false);}
    }
    async function postCredit(e:React.FormEvent){
        e.preventDefault();if(locked.current||!register.can_approve||!creditReason.trim()||!creditId)return;
        locked.current=true;setBusy(true);setMessage('');
        try{
            const res=await apiRequest(path+'/'+Number(creditId)+'/credit','POST',{action:creditAction,reason:creditReason,confirm:true});
            if(!res.ok){setMessage(res.error??'Periksa histori sebelum mengulang.');return;}
            setMessage('Jurnal kredit tersimpan. Tidak ada pembayaran bank.');setCreditReason('');setCreditId('');router.reload({only:['register']});
        }finally{locked.current=false;setBusy(false);}
    }
    return <AuthenticatedLayout title="Bukti finansial">
        <Head title="Bukti finansial"/>
        <div className="space-y-5">
            <section className="rounded-2xl border p-6 space-y-2">
                <p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Finance controls</p>
                <h2 className="text-2xl font-bold">Register persetujuan finansial</h2>
                <p className="text-sm">Standar biaya berlaku untuk penjualan setelah persetujuan. Kredit supplier adalah bukti dokumen yang ditinjau operator, bukan pembayaran, saldo utang atau settlement bank.</p>
                <Link className="underline text-sm" href="/operations/reconciliation">Buka mutasi jurnal dan rekonsiliasi</Link>
                <div className="grid sm:grid-cols-2 gap-3 pt-2">
                    <div className="rounded-xl border p-3">Standar biaya: {register.standard_cost_enabled?'Pilot aktif':'Nonaktif'}</div>
                    <div className="rounded-xl border p-3">Kredit supplier: {register.supplier_credit_enabled?'Pilot aktif':'Nonaktif'}</div>
                </div>
            </section>
            {message&&<p role="status" className="border rounded-xl p-4">{message}</p>}
            {register.can_draft&&(register.standard_cost_enabled||register.supplier_credit_enabled||register.supplier_payable_enabled)&&
            <form onSubmit={draft} className="border rounded-2xl p-5 space-y-4">
                <h3 className="text-lg font-semibold">Ajukan bukti baru</h3>
                <div className="grid sm:grid-cols-2 gap-3">
                    <label>Jenis<select className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.kind} onChange={e=>update('kind',e.target.value)}>
                        <option value="standard_cost">Standar biaya prospektif</option><option value="supplier_credit">Dokumen kredit supplier</option><option value="supplier_invoice">Invoice batch penerimaan</option>
                    </select></label>
                    <label>{form.kind==='standard_cost'?'ID produk':form.kind==='supplier_invoice'?'ID batch penerimaan':'ID retur disetujui'}<input required type="number" min="1" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.subject_id} onChange={e=>update('subject_id',e.target.value)}/></label>
                    {form.kind==='standard_cost'&&<label>ID varian (0 untuk produk biasa)<input required type="number" min="0" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.variant_key} onChange={e=>update('variant_key',e.target.value)}/></label>}
                    <label>{form.kind==='standard_cost'?'Biaya per unit (Rp)':'Nilai dokumen (Rp)'}<input required inputMode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.amount} onChange={e=>update('amount',e.target.value)}/></label>
                    <label>Nomor dokumen asli<input required maxLength={80} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.document_ref} onChange={e=>update('document_ref',e.target.value)}/></label>
                    <label>SHA-256 dokumen asli<input required pattern="[a-fA-F0-9]{64}" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.document_sha256} onChange={e=>update('document_sha256',e.target.value)}/></label>
                </div>
                <label>Dasar kebijakan / alasan<textarea required maxLength={255} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.reason} onChange={e=>update('reason',e.target.value)}/></label>
                <button disabled={busy||!enabled} className="border rounded-lg px-4 py-2 font-semibold disabled:opacity-50">Ajukan untuk persetujuan</button>
                {key.current&&<p className="text-xs break-all">Kunci pengajuan {key.current}. Jika respons tidak pasti, periksa histori dan gunakan data yang sama.</p>}
            </form>}
            <section className="border rounded-2xl p-5 space-y-3">
                <h3 className="text-lg font-semibold">Histori dokumen</h3>
                {!register.data.length&&<p>Tidak ada dokumen pada halaman ini.</p>}
                {register.data.map(r=><article key={r.id} className="border rounded-xl p-4 space-y-2">
                    <div className="flex flex-wrap justify-between gap-2"><strong>#{r.id} · {r.kind==='standard_cost'?'Standar biaya':r.kind==='supplier_invoice'?'Invoice':'Kredit supplier'} · {format(r.amount_minor)} IDR</strong><span>{r.state}</span></div>
                    <p className="text-sm">Subjek #{r.subject_id} {r.variant_key>0?' / varian #'+r.variant_key:''} · {r.document_ref} · pengaju #{r.requested_by}</p>
                    <p className="text-sm">{r.reason}</p><details><summary>Detail bukti</summary><p className="break-all text-xs">{r.document_sha256}</p><p>{r.decided_at??'Belum diputuskan'} · {r.decision_reason??'—'}</p></details>
                    {register.can_draft&&r.state==='pending'&&(r.requested_by===register.actor_id||register.can_approve)&&<button disabled={busy} className="border rounded-lg p-2" onClick={()=>{setSelected(r);setReason('');}}>Tinjau keputusan</button>}
                </article>)}
                {register.next_before!==null&&<Link href={path+'?before='+register.next_before} className="underline">Halaman berikutnya</Link>}
                <Link href={path} className="underline ml-3">Kembali ke terbaru</Link>
            </section>
            <section className="border rounded-2xl p-5 space-y-4">
                <h3 className="text-lg font-semibold">Subledger payable · {register.supplier_payable_enabled?'Pilot aktif':'Nonaktif'}</h3>
                <p className="text-sm text-muted">Invoice harus cocok dengan total satu batch receipt; approval memposting debit clearing dan kredit payable. Kredit hanya untuk invoice terkait. Tidak ada pembayaran, pajak/freight atau saldo AP lengkap.</p>
                {register.can_approve&&<form className="grid gap-3 sm:grid-cols-2" onSubmit={postCredit}>
                    <label>Aksi<select className="block w-full border rounded-lg p-2 bg-transparent" value={creditAction} onChange={e=>setCreditAction(e.target.value as 'apply'|'reverse')} disabled={busy}><option value="apply">Aplikasikan kredit</option><option value="reverse">Reverse kredit</option></select></label>
                    <label>ID otorisasi kredit<input className="block w-full border rounded-lg p-2 bg-transparent" required type="number" min="1" value={creditId} onChange={e=>setCreditId(e.target.value)} disabled={busy}/></label>
                    <label className="sm:col-span-2">Alasan<textarea className="block w-full border rounded-lg p-2 bg-transparent" required maxLength={255} value={creditReason} onChange={e=>setCreditReason(e.target.value)} disabled={busy}/></label>
                    <button disabled={busy||(creditAction==='apply'&&!register.supplier_payable_enabled)} className="border rounded-lg p-2">Konfirmasi posting {creditAction==='apply'?'kredit':'reversal'}</button>
                </form>}
                {register.payable.truncated&&<p>100 posting terbaru saja; bukan saldo penuh.</p>}
                {!register.payable.data.length&&<p>Belum ada posting payable.</p>}
                {register.payable.data.map(p=><article className="border rounded-xl p-3" key={p.id}><div className="flex justify-between gap-2"><strong>#{p.id} · {p.kind}</strong><strong>{format(p.amount_minor)} IDR</strong></div><p className="text-sm">Supplier #{p.supplier_id} · invoice #{p.invoice_authorization_id} · dokumen #{p.authorization_id}{p.reverses_id?' · reversal #'+p.reverses_id:''}</p><p className="text-xs text-muted">{p.reason} · {p.created_at}</p></article>)}
            </section>
            {selected&&<section className="border rounded-2xl p-5 space-y-3" aria-label="Keputusan dokumen">
                <h3 className="font-semibold">Tinjau #{selected.id} · {selected.document_ref}</h3>
                <p className="text-sm">Bandingkan dokumen asli dengan hash dan nilai. Persetujuan bukan verifikasi eksternal otomatis.</p>
                <label>Alasan keputusan<textarea required maxLength={255} className="block w-full border rounded-lg p-2 bg-transparent" value={reason} disabled={busy} onChange={e=>setReason(e.target.value)}/></label>
                <div className="flex flex-wrap gap-2">
                    {selected.requested_by===register.actor_id?<button disabled={busy||!reason.trim()} className="border rounded-lg p-2" onClick={()=>decide('cancel')}>Batalkan</button>:<>
                        <button disabled={busy||!reason.trim()||!register.can_approve} className="border rounded-lg p-2" onClick={()=>decide('approve')}>Setujui bukti</button>
                        <button disabled={busy||!reason.trim()||!register.can_approve} className="border rounded-lg p-2" onClick={()=>decide('reject')}>Tolak</button>
                    </>}
                    <button disabled={busy} onClick={()=>setSelected(null)} className="border rounded-lg p-2">Tutup</button>
                </div>
            </section>}
        </div>
    </AuthenticatedLayout>;
}
