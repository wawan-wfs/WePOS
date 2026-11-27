import React,{useState,useRef} from 'react';
import {Head,Link,router} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {apiRequest} from '@/lib/api';

type ReceiptLine={ledger_id:number;item_id:number;product_id:number;variant_key:number;quantity:number;unit_minor:number;value_minor:number};
type MatchLine={ledger_id:number;quantity:string;unit_minor:string};
type Receivable={id:number;kind:string;customer_id:number;authorization_id:number;opening_authorization_id:number;amount_minor:number;reverses_id:number|null;reason:string};
type Row={id:number;kind:string;subject_id:number;variant_key:number;supplier_id:number|null;document_ref:string;document_sha256:string;amount_minor:number;requested_by:number;decided_by:number|null;state:string;reason:string;decision_reason:string|null;decided_at:string|null;invoice_lines?:string|null;valuation_method?:string|null;source_digest?:string|null;opening_lines?:string|null;due_date?:string|null;tax_minor?:number|null;freight_minor?:number|null;credit_allocations?:string|null;warehouse_mapping?:string|null;warehouse_physical?:string|null;warehouse_default_id?:number|null;credit_cash_minor?:number|null;credit_shift_id?:number|null;credit_noncash_tenders?:string|null};
type Payable={id:number;kind:string;supplier_id:number;authorization_id:number;invoice_authorization_id:number;amount_minor:number;reverses_id:number|null;reason:string;created_at:string};
type EntityRow={id:number;kind:string;source_id:number;authorization_id:number;amount_minor:number;lines:{account:string;debit:number;credit:number}[];created_at:string};
type ProviderEvidence={id:number;collection_entry_id:number;provider_order_id:string;environment:string;amount_minor:number;observed_at:string};
type Register={store_id:number;warehouse_historical_transactions_enabled:boolean;warehouse_historical_sales_enabled:boolean;historical_tender_enabled:boolean;pos_credit_noncash_enabled:boolean;pos_credit_cash_enabled:boolean;pos_credit_enabled:boolean;provider_payout_enabled:boolean;midtrans_status_enabled:boolean;midtrans_environment:string;provider_evidence:{data:ProviderEvidence[];truncated:boolean};invoice_debit_adjustment_enabled:boolean;invoice_expense_credit_enabled:boolean;partial_credit_enabled:boolean;partial_invoice_enabled:boolean;entity_gl_enabled:boolean;bank_document_matching_enabled:boolean;entity:{data:EntityRow[];truncated:boolean};data:Row[];next_before:number|null;actor_id:number;can_draft:boolean;can_approve:boolean;standard_cost_enabled:boolean;supplier_credit_enabled:boolean;supplier_payable_enabled:boolean;supplier_payment_enabled:boolean;line_matching_enabled:boolean;inventory_gl_enabled:boolean;receivable_gl_enabled:boolean;receivable:{data:Receivable[];truncated:boolean};payable:{data:Payable[];truncated:boolean}};
const path='/operations/finance-evidence';
const initial={kind:'standard_cost',subject_id:'',variant_key:'0',amount:'',document_ref:'',document_sha256:'',reason:'',valuation_method:'fifo',source_digest:'',due_date:'',tax_minor:'0',freight_minor:'0',credit_cash_minor:'0',credit_shift_id:'',provider_order_ref:'',noncash_json:'',payout_net_minor:'',payout_fee_minor:'0'};
const format=(v:number)=>new Intl.NumberFormat('id-ID',{minimumFractionDigits:2,maximumFractionDigits:2}).format(v/100);

export default function FinanceEvidence({register}:{register:Register}){
    const [form,setForm]=useState(initial);
    const [busy,setBusy]=useState(false);
    const [message,setMessage]=useState('');
    const [selected,setSelected]=useState<Row|null>(null);
    const [reason,setReason]=useState('');
    const key=useRef<string|null>(null);
    const locked=useRef(false);
    const enabled=({'standard_cost':register.standard_cost_enabled,'supplier_invoice':register.supplier_payable_enabled,'supplier_invoice_partial':register.partial_invoice_enabled,'supplier_payment':register.supplier_payment_enabled,
        'supplier_credit':register.supplier_credit_enabled,'inventory_opening':register.inventory_gl_enabled,'receivable_opening':register.receivable_gl_enabled,'receivable_collection':register.receivable_gl_enabled,'entity_opening':register.entity_gl_enabled,'ap_bank_match':register.bank_document_matching_enabled,'ar_bank_match':register.bank_document_matching_enabled,'bank_match_reverse':true,'pos_credit_issue':register.pos_credit_enabled,'pos_credit_collection':register.pos_credit_enabled,'pos_credit_reverse':true,'pos_credit_void':true,'historical_tender':register.historical_tender_enabled,'supplier_expense_credit':register.invoice_expense_credit_enabled,'supplier_expense_reverse':true,'supplier_expense_debit':register.invoice_debit_adjustment_enabled,'supplier_expense_debit_rev':true,'warehouse_history_open':register.warehouse_historical_sales_enabled,'warehouse_history_v2':register.warehouse_historical_transactions_enabled,'provider_payout':register.provider_payout_enabled,'provider_payout_rev':true} as Record<string,boolean>)[form.kind];
    const [receipt,setReceipt]=useState<ReceiptLine[]>([]),[match,setMatch]=useState<MatchLine[]>([]);
    const [loadedBatch,setLoadedBatch]=useState('');
    const [reverseKind,setReverseKind]=useState('payment-reversal'),[reverseId,setReverseId]=useState(''),[reverseReason,setReverseReason]=useState('');
    const [creditLines,setCreditLines]=useState<{invoice_id:string;return_ledger_id:string;quantity:string}[]>([]);
    const [opening,setOpening]=useState<Record<string,string>>({});
    const openingAccounts=['cash','bank','fixed_assets','prepaid_expenses','accumulated_depreciation','other_liabilities','capital','retained_earnings'];
    const invoiceKind=['supplier_invoice','supplier_invoice_partial'].includes(form.kind);
    const partial=form.kind==='supplier_invoice_partial';
    const expenseCorrection=['supplier_expense_credit','supplier_expense_reverse','supplier_expense_debit','supplier_expense_debit_rev'].includes(form.kind);
    const stockKind=['standard_cost','inventory_opening'].includes(form.kind);
    const labels:Record<string,string>={standard_cost:'Standar biaya',supplier_invoice:'Invoice supplier',supplier_invoice_partial:'Invoice parsial + biaya',supplier_payment:'Bukti pembayaran supplier',supplier_credit:'Kredit supplier',inventory_opening:'Pembukaan inventory GL',receivable_opening:'Saldo awal piutang',receivable_collection:'Penerimaan piutang',entity_opening:'Pembukaan entitas',ap_bank_match:'Matching pembayaran bank AP',ar_bank_match:'Matching penerimaan bank AR',bank_match_reverse:'Reversal matching bank',pos_credit_issue:'Terbitkan penjualan kredit POS',pos_credit_collection:'Collection kredit POS',pos_credit_reverse:'Reversal collection POS',pos_credit_void:'Void penjualan kredit POS',historical_tender:'Tender historis',supplier_expense_credit:'Koreksi pajak/freight invoice',supplier_expense_reverse:'Reversal koreksi biaya',supplier_expense_debit:'Tambahan biaya invoice',supplier_expense_debit_rev:'Reversal tambahan biaya',warehouse_history_open:'Migrasi lokasi penjualan historis',warehouse_history_v2:'Migrasi histori penjualan/procurement varian',provider_payout:'Matching payout terdokumentasi',provider_payout_rev:'Reversal matching payout'};
    const subjectLabels:Record<string,string>={standard_cost:'ID produk',inventory_opening:'ID produk',supplier_invoice:'ID batch penerimaan',supplier_invoice_partial:'ID batch penerimaan',supplier_payment:'ID otorisasi invoice',supplier_credit:'ID retur disetujui',receivable_opening:'ID pelanggan',receivable_collection:'ID otorisasi saldo awal',entity_opening:'ID toko',ap_bank_match:'ID jurnal pembayaran AP',ar_bank_match:'ID jurnal penerimaan AR',bank_match_reverse:'ID jurnal matching bank',pos_credit_issue:'ID order pending',pos_credit_collection:'ID order kredit',pos_credit_reverse:'ID jurnal collection',pos_credit_void:'ID order kredit',historical_tender:'ID order historis',supplier_expense_credit:'ID otorisasi invoice parsial',supplier_expense_reverse:'ID jurnal expense_credit',supplier_expense_debit:'ID otorisasi invoice',supplier_expense_debit_rev:'ID jurnal expense_debit',warehouse_history_open:'ID produk nonvarian',warehouse_history_v2:'ID produk',provider_payout:'ID bukti status produksi',provider_payout_rev:'ID jurnal payout'};
    const [historyMap,setHistoryMap]=useState(''),[historyPhysical,setHistoryPhysical]=useState(''),[historyDefault,setHistoryDefault]=useState('');
    function historyData(){return {warehouse_mapping:JSON.parse(historyMap),warehouse_physical:JSON.parse(historyPhysical),warehouse_default_id:Number(historyDefault)};}
    async function previewHistory(){
        if(locked.current||!form.subject_id)return;locked.current=true;setBusy(true);setMessage('');
        try{const r=await apiRequest<{source_digest:string;stock:number}>(path+'/warehouse-history-preview/'+Number(form.subject_id),'POST',{...historyData(),history_version:form.kind==='warehouse_history_v2'?2:1});if(!r.ok){setMessage(r.error??'Histori belum terbukti.');return;}setForm(f=>({...f,source_digest:r.data.source_digest,amount:'0'}));setMessage('Rantai histori cocok dengan hitungan fisik '+r.data.stock+' unit.');}
        catch{setMessage('JSON pemetaan atau respons tidak valid.');}finally{locked.current=false;setBusy(false);}
    }
    const [providerEntry,setProviderEntry]=useState(''),[providerOrder,setProviderOrder]=useState('');
    async function loadCredit(){
        if(locked.current||!form.subject_id)return;locked.current=true;setBusy(true);setMessage('');
        try{const r=await apiRequest<{source_digest:string;amount:string}>('/operations/general-ledger/'+(form.kind==='historical_tender'?'historical-preview/':'credit-preview/')+Number(form.subject_id));
            if(!r.ok){setMessage(r.error??'Order tidak memenuhi syarat.');return;}
            setForm(f=>({...f,source_digest:r.data.source_digest,amount:r.data.amount}));
        }finally{locked.current=false;setBusy(false);}
    }
    async function verifyProvider(e:React.FormEvent){
        e.preventDefault();if(locked.current||!register.can_approve||!register.midtrans_status_enabled)return;
        locked.current=true;setBusy(true);setMessage('');
        try{const r=await apiRequest('/operations/general-ledger/provider-status','POST',{collection_entry_id:Number(providerEntry),provider_order_id:providerOrder});
            if(!r.ok){setMessage(r.error??'Status belum terverifikasi.');return;}
            setMessage('Status transaksi provider diamati; bukan bukti payout bank.');router.reload({only:['register']});
        }finally{locked.current=false;setBusy(false);}
    }
    async function loadReceipt(){
        if(locked.current||!form.subject_id)return;locked.current=true;setBusy(true);setMessage('');setReceipt([]);setMatch([]);setLoadedBatch('');
        try{
            const r=await apiRequest<{batch_id:number;lines:Record<string,ReceiptLine>}>('/operations/finance-evidence/receipt/'+Number(form.subject_id));
            if(!r.ok){setMessage(r.error??'Bukti penerimaan belum tersedia.');return;}
            const lines=Object.values(r.data.lines);setReceipt(lines);setMatch(lines.map(l=>({ledger_id:l.ledger_id,quantity:'',unit_minor:''})));setLoadedBatch(String(r.data.batch_id));
        }finally{locked.current=false;setBusy(false);}
    }
    const [creditAction,setCreditAction]=useState<'apply'|'reverse'>('apply');
    const [creditId,setCreditId]=useState('');
    const [creditReason,setCreditReason]=useState('');
    const update=(k:keyof typeof initial,v:string)=>{setForm(f=>({...f,[k]:v}));if(k==='kind'||k==='subject_id'){setReceipt([]);setMatch([]);setLoadedBatch('');}};
    async function draft(e:React.FormEvent){
        e.preventDefault();if(locked.current||!enabled||!register.can_draft)return;
        locked.current=true;setBusy(true);setMessage('');
        try{
            if(invoiceKind&&(partial||register.line_matching_enabled||match.length>0)&&
                (loadedBatch!==form.subject_id||!match.length||(partial?!match.some(l=>Number(l.quantity)>0)||match.some(l=>Number(l.quantity)>0&&!l.unit_minor):match.some(l=>!l.quantity||!l.unit_minor)))){setMessage('Muat penerimaan dan salin setiap nilai dari invoice asli.');return;}
            key.current??=crypto.randomUUID();
            const {valuation_method,source_digest,due_date,tax_minor,freight_minor,credit_cash_minor,credit_shift_id,provider_order_ref,noncash_json,payout_net_minor,payout_fee_minor,...base}=form;
            const opening_lines=openingAccounts.filter(a=>Number(opening[a]??0)>0).map((account)=>({account,debit:openingAccounts.indexOf(account)<4?Number(opening[account]):0,credit:openingAccounts.indexOf(account)>=4?Number(opening[account]):0}));
            const result=await apiRequest(path,'POST',{...base,subject_id:form.kind==='entity_opening'?register.store_id:Number(form.subject_id),variant_key:stockKind?Number(form.variant_key):0,request_key:key.current,
                ...(form.kind==='inventory_opening'?{valuation_method,source_digest}:{}),
                ...(form.kind==='receivable_opening'&&due_date?{due_date}:{}),
                ...(form.kind==='pos_credit_issue'?{due_date,source_digest,...(Number(credit_cash_minor)>0?{credit_cash_minor:Number(credit_cash_minor)}:{})}:{}),
                ...(form.kind.startsWith('pos_credit_')&&credit_shift_id?{credit_shift_id:Number(credit_shift_id)}:{}),
                ...(form.kind==='pos_credit_collection'&&provider_order_ref?{provider_order_ref}:{}),
                ...(form.kind.startsWith('provider_payout')?{payout_net_minor:Number(payout_net_minor),payout_fee_minor:Number(payout_fee_minor)}:{}),
                ...(['pos_credit_issue','pos_credit_void'].includes(form.kind)&&noncash_json.trim()?{credit_noncash_tenders:JSON.parse(noncash_json)}:{}),
                ...(form.kind==='historical_tender'?{source_digest}:{}),
                ...(['warehouse_history_open','warehouse_history_v2'].includes(form.kind)?{...historyData(),source_digest}:{}),
                ...(form.kind==='entity_opening'?{opening_lines}:{}),
                ...((partial||expenseCorrection)?{tax_minor:Number(tax_minor),freight_minor:Number(freight_minor)}:{}),
                ...(form.kind==='supplier_credit'&&creditLines.length?{credit_allocations:creditLines.map(l=>({invoice_id:Number(l.invoice_id),return_ledger_id:Number(l.return_ledger_id),quantity:Number(l.quantity)}))}:{}),
                ...(invoiceKind&&match.length?{invoice_lines:match.filter(l=>!partial||Number(l.quantity)>0).map(l=>({ledger_id:l.ledger_id,quantity:Number(l.quantity),unit_minor:Number(l.unit_minor)}))}:{})});
            if(!result.ok){setMessage(result.error??'Dokumen belum terkonfirmasi. Jangan ganti data sebelum rekonsiliasi.');return;}
            key.current=null;setForm(initial);setCreditLines([]);setOpening({});setReceipt([]);setMatch([]);setLoadedBatch('');setMessage('Dokumen tersimpan. Persetujuan operator lain diperlukan; invoice yang cocok akan diposting ke subledger payable.');router.reload({only:['register']});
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
    async function reverseDocument(e:React.FormEvent){
        e.preventDefault();if(locked.current||!register.can_approve||!reverseId||!reverseReason.trim())return;
        locked.current=true;setBusy(true);setMessage('');
        try{
            const r=await apiRequest(path+'/'+Number(reverseId)+'/'+reverseKind,'POST',{reason:reverseReason,confirm:true});
            if(!r.ok){setMessage(r.error??'Reversal belum terkonfirmasi.');return;}
            setMessage('Reversal bukti tercatat. Tidak ada perpindahan dana otomatis.');setReverseId('');setReverseReason('');router.reload({only:['register']});
        }finally{locked.current=false;setBusy(false);}
    }
    return <AuthenticatedLayout title="Bukti finansial">
        <Head title="Bukti finansial"/>
        <div className="space-y-5">
            <section className="rounded-2xl border p-6 space-y-2">
                <p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Finance controls</p>
                <h2 className="text-2xl font-bold">Register persetujuan finansial</h2>
                <p className="text-sm">Standar biaya berlaku untuk penjualan setelah persetujuan. Kredit supplier adalah bukti dokumen yang ditinjau operator, bukan pembayaran, saldo utang atau settlement bank.</p>
                <div className="flex flex-wrap gap-4"><Link className="underline text-sm" href="/operations/reconciliation">Buka mutasi jurnal dan rekonsiliasi</Link><Link className="underline text-sm" href="/operations/general-ledger">Neraca saldo pilot</Link></div>
                <div className="grid sm:grid-cols-2 gap-3 pt-2">
                    <div className="rounded-xl border p-3">Standar biaya: {register.standard_cost_enabled?'Pilot aktif':'Nonaktif'}</div>
                    <div className="rounded-xl border p-3">Kredit supplier: {register.supplier_credit_enabled?'Pilot aktif':'Nonaktif'}</div>
                </div>
            </section>
            {message&&<p role="status" className="border rounded-xl p-4">{message}</p>}
            {register.can_draft&&(register.standard_cost_enabled||register.supplier_credit_enabled||register.supplier_payable_enabled||register.supplier_payment_enabled||register.inventory_gl_enabled||register.receivable_gl_enabled||register.entity_gl_enabled||register.bank_document_matching_enabled||register.entity.data.some(r=>r.kind==='ap_bank_match'||r.kind==='ar_bank_match')||register.warehouse_historical_sales_enabled||register.invoice_expense_credit_enabled||register.historical_tender_enabled||register.pos_credit_enabled||register.data.some(r=>r.kind==='pos_credit_issue'))&&
            <form onSubmit={draft} className="border rounded-2xl p-5 space-y-4">
                <h3 className="text-lg font-semibold">Ajukan bukti baru</h3>
                <div className="grid sm:grid-cols-2 gap-3">
                    <label>Jenis<select className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.kind} onChange={e=>update('kind',e.target.value)}>
                        {Object.entries(labels).map(([k,v])=><option value={k} key={k}>{v}</option>)}
                    </select></label>
                    <label>{subjectLabels[form.kind]}<input required type="number" min="1" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.kind==='entity_opening'?register.store_id:form.subject_id} readOnly={form.kind==='entity_opening'} onChange={e=>update('subject_id',e.target.value)}/></label>
                    {stockKind&&<label>ID varian (0 untuk produk biasa)<input required type="number" min="0" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.variant_key} onChange={e=>update('variant_key',e.target.value)}/></label>}
                    <label>{form.kind==='standard_cost'?'Biaya per unit (Rp)':'Nilai dokumen (Rp)'}<input required inputMode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.amount} onChange={e=>update('amount',e.target.value)}/></label>
                    <label>Nomor dokumen asli<input required maxLength={80} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.document_ref} onChange={e=>update('document_ref',e.target.value)}/></label>
                    <label>SHA-256 dokumen asli<input required pattern="[a-fA-F0-9]{64}" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.document_sha256} onChange={e=>update('document_sha256',e.target.value)}/></label>
                </div>
                {['warehouse_history_open','warehouse_history_v2'].includes(form.kind)&&<section className="rounded-2xl border p-4 space-y-3"><strong>Pemetaan lokasi berdasarkan dokumen asli</strong><p className="text-sm">V1: produk nonvarian tanpa histori PO. V2: produk/varian, receipt batch dan retur yang memiliki bukti asli. Maksimal 500 mutasi. Cantumkan SHA-256 dokumen asli untuk setiap ledger; lokasi refund harus cocok dengan penjualan awal. Hitungan fisik harus sama dengan replay. Nilai finansial dokumen 0.</p><label>Gudang default baru<input type="number" min="1" required value={historyDefault} onChange={e=>{setHistoryDefault(e.target.value);update('source_digest','');}} className="block w-full border rounded-lg p-2 bg-transparent"/></label><label>JSON pemetaan (ledger_id, warehouse_id, document_sha256)<textarea required rows={5} value={historyMap} onChange={e=>{setHistoryMap(e.target.value);update('source_digest','');}} className="block w-full border rounded-lg p-2 bg-transparent font-mono text-xs"/></label><label>JSON hitungan fisik (warehouse_id, quantity, variant_id untuk V2 varian)<textarea required rows={4} value={historyPhysical} onChange={e=>{setHistoryPhysical(e.target.value);update('source_digest','');}} className="block w-full border rounded-lg p-2 bg-transparent font-mono text-xs"/></label><button type="button" onClick={previewHistory} disabled={busy} className="rounded-xl border p-2">Verifikasi replay lokasi</button><label>Digest<input required readOnly value={form.source_digest} className="block w-full border rounded-lg p-2 bg-transparent"/></label></section>}
                {form.kind==='historical_tender'&&<section className="border rounded-2xl p-4 space-y-3"><strong>Import tender historis</strong><p className="text-sm">Order terminal tanpa jurnal, sebelum pembukaan entitas. Hanya bukti pembayaran/refund yang tersimpan, tanpa mutasi kas atau stok baru. Posting pada tanggal persetujuan.</p><button type="button" disabled={busy||!form.subject_id} onClick={loadCredit} className="border rounded-xl p-2">Muat bukti dan digest</button><label>Digest sumber<input readOnly required value={form.source_digest} className="block w-full border rounded-lg p-2 bg-transparent"/></label></section>}
                {form.kind==='pos_credit_issue'&&<section className="border rounded-2xl p-4 space-y-3"><strong>Order kredit / uang muka tunai</strong><p className="text-sm">Order pending, pelanggan terdaftar, shift aktif, limit kredit dan approval operator berbeda. Stok dikurangi saat terbit; uang muka tunai masuk log kas terikat shift, tanpa Payment atau poin loyalitas.</p><button type="button" disabled={busy||!form.subject_id} onClick={loadCredit} className="border rounded-xl p-2">Muat digest order</button><label>Digest order<input required readOnly value={form.source_digest} className="block w-full border rounded-lg p-2 bg-transparent"/></label><label>Jatuh tempo<input required type="date" className="block border rounded-lg p-2 bg-transparent" disabled={busy} value={form.due_date} onChange={e=>update('due_date',e.target.value)}/></label></section>}
                {form.kind.startsWith('pos_credit_')&&(register.pos_credit_cash_enabled||['pos_credit_reverse','pos_credit_void'].includes(form.kind))&&<section className="rounded-2xl border p-4 space-y-3"><strong>Kas shift (opsional)</strong><p className="text-sm">Jika benar-benar menerima/mengembalikan tunai, gunakan shift aktif milik pemohon. Untuk uang muka gunakan shift asal order. Reversal tunai wajib memakai shift aktif, void uang muka memerlukan pengembalian kas. Nilai void adalah pokok piutang, bukan total bruto.</p>{form.kind==='pos_credit_issue'&&<label>Uang muka (minor units)<input type="number" min="0" max="999999999999999" value={form.credit_cash_minor} disabled={busy} onChange={e=>update('credit_cash_minor',e.target.value)} className="block w-full border rounded-lg p-2 bg-transparent"/></label>}<label>ID shift kas<input type="number" min="1" value={form.credit_shift_id} disabled={busy} onChange={e=>update('credit_shift_id',e.target.value)} className="block w-full border rounded-lg p-2 bg-transparent"/></label></section>}
                {((form.kind==='pos_credit_issue'&&register.pos_credit_noncash_enabled)||form.kind==='pos_credit_void')&&<section className="rounded-2xl border p-4 space-y-3"><strong>Bukti uang muka / refund nonkas</strong><p className="text-sm">Metode card, qris, transfer. Satu baris per metode, nominal minor units, reference asli dan SHA-256 dokumen. Void memerlukan bukti refund baru dengan metode dan nominal yang sama. Tidak ada pembayaran otomatis.</p><label>JSON tender (method, amount_minor, reference, document_sha256)<textarea rows={5} value={form.noncash_json} disabled={busy} onChange={e=>update('noncash_json',e.target.value)} className="block w-full border rounded-lg p-2 bg-transparent font-mono text-xs"/></label></section>}
                {form.kind.startsWith('provider_payout')&&<section className="border rounded-2xl p-4 space-y-3"><strong>Gross = net bank + fee</strong><p className="text-sm">Status produksi harus sudah diverifikasi; dokumen bank asli ditinjau operator lain. Tidak membuktikan payout otomatis dan tidak memindahkan dana.</p><label>Net bank (minor units)<input type="number" required min="1" value={form.payout_net_minor} onChange={e=>update('payout_net_minor',e.target.value)} className="block border rounded-lg p-2 bg-transparent"/></label><label>Fee (minor units)<input type="number" required min="0" value={form.payout_fee_minor} onChange={e=>update('payout_fee_minor',e.target.value)} className="block border rounded-lg p-2 bg-transparent"/></label></section>}
                {form.kind==='pos_credit_collection'&&<label>Order ID provider (opsional, case-sensitive, non-tunai saja)<input maxLength={80} value={form.provider_order_ref} disabled={busy} onChange={e=>update('provider_order_ref',e.target.value)} className="block w-full border rounded-lg p-2 bg-transparent"/></label>}
                {form.kind==='receivable_opening'&&<label>Jatuh tempo (opsional)<input type="date" className="block border rounded-lg p-2 bg-transparent" disabled={busy} value={form.due_date} onChange={e=>update('due_date',e.target.value)}/></label>}
                {form.kind==='entity_opening'&&<section className="border rounded-2xl p-4 space-y-3">
                    <strong>Saldo pembukaan tambahan</strong><p className="text-sm">Gunakan minor units (Rp100,00 = 10000). Tidak boleh memasukkan persediaan, piutang atau utang supplier. Nilai dokumen harus sama dengan jumlah debit dan kredit. Hanya sebelum jurnal tender/bank pertama.</p>
                    <div className="grid sm:grid-cols-2 gap-3">{openingAccounts.map((a,i)=><label key={a}>{a} · {i<4?'Debit':'Kredit'}<input type="number" min="0" max="999999999999999" step="1" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={opening[a]??''} onChange={e=>setOpening(prev=>({...prev,[a]:e.target.value}))}/></label>)}</div>
                    <p>Debit: {format(openingAccounts.slice(0,4).reduce((n,a)=>n+Number(opening[a]??0),0))} · Kredit: {format(openingAccounts.slice(4).reduce((n,a)=>n+Number(opening[a]??0),0))}</p>
                </section>}
                {['ap_bank_match','ar_bank_match','bank_match_reverse'].includes(form.kind)&&<p className="text-sm border rounded-lg p-3">Cocokkan bukti baris rekening koran asli, arah dan nilai dengan jurnal sumber. Tidak mengirim dana atau memverifikasi rekening secara otomatis.</p>}
                {form.kind==='inventory_opening'&&<div className="grid sm:grid-cols-2 gap-3"><label>Metode<select className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.valuation_method} onChange={e=>update('valuation_method',e.target.value)}><option value="fifo">FIFO</option><option value="weighted_average">Weighted average</option></select></label><label>Digest pratinjau valuasi<input required pattern="[a-f0-9]{64}" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.source_digest} onChange={e=>update('source_digest',e.target.value)}/></label><p className="sm:col-span-2 text-sm">Gunakan pratinjau valuasi pada detail produk. Nilai pembukaan dan digest harus sama persis saat persetujuan. Mutasi tanpa bukti biaya akan diblokir untuk profil aktif.</p></div>}
                {invoiceKind&&<section className="border rounded-xl p-4 space-y-3">
                    <div className="flex justify-between gap-2 flex-wrap"><strong>Pencocokan baris invoice {partial||register.line_matching_enabled?'· wajib':'· opsional'}</strong><button type="button" disabled={busy||!form.subject_id} onClick={loadReceipt} className="border rounded-lg p-2">Muat bukti penerimaan</button></div>
                    <p className="text-sm text-muted">Isi kuantitas dan harga per unit dari dokumen invoice asli (harga dalam minor units: Rp100,00 = 10000). Jangan menyalin angka tanpa memeriksa dokumen.</p>
                    {receipt.map((r,i)=><div key={r.ledger_id} className="grid sm:grid-cols-3 gap-2 border rounded-lg p-3"><div className="text-sm">Ledger #{r.ledger_id}<br/>Produk #{r.product_id} / varian {r.variant_key}<br/>Diterima {r.quantity} × {format(r.unit_minor)}</div>
                        <label>Kuantitas invoice<input type="number" min={partial?'0':'1'} max="2147483647" required={!partial} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={match[i]?.quantity??''} onChange={e=>setMatch(a=>a.map((x,j)=>j===i?{...x,quantity:e.target.value}:x))}/></label>
                        <label>Harga minor/unit<input type="number" min="0" max="999999999999999" required={!partial||Number(match[i]?.quantity)>0} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={match[i]?.unit_minor??''} onChange={e=>setMatch(a=>a.map((x,j)=>j===i?{...x,unit_minor:e.target.value}:x))}/></label></div>)}
                </section>}
                {form.kind==='supplier_credit'&&register.partial_credit_enabled&&<section className="border rounded-xl p-4 space-y-3">
                    <strong>Alokasi retur lintas invoice parsial</strong><p className="text-sm">Masukkan ID otorisasi invoice, ID ledger retur asli, dan kuantitas. Seluruh kuantitas retur harus dialokasikan; pajak/freight tidak ikut otomatis.</p>
                    {creditLines.map((l,i)=><div className="grid sm:grid-cols-4 gap-2" key={i}>{(['invoice_id','return_ledger_id','quantity'] as const).map(k=><label key={k}>{k}<input required min="1" type="number" className="block w-full rounded-lg border p-2 bg-transparent" disabled={busy} value={l[k]} onChange={e=>setCreditLines(prev=>prev.map((x,j)=>i===j?{...x,[k]:e.target.value}:x))}/></label>)}<button type="button" disabled={busy} onClick={()=>setCreditLines(prev=>prev.filter((_,j)=>i!==j))}>Hapus</button></div>)}
                    <button type="button" className="border rounded-lg p-2" disabled={busy||creditLines.length>=200} onClick={()=>setCreditLines(prev=>[...prev,{invoice_id:'',return_ledger_id:'',quantity:''}])}>Tambah alokasi</button>
                </section>}
                {(partial||expenseCorrection)&&<section className="border rounded-xl p-4 space-y-3"><strong>Biaya tambahan eksplisit</strong><p className="text-sm">Pajak tidak dapat dikreditkan dan freight dibukukan sebagai beban, bukan biaya inventory. Hanya gunakan jika sesuai kebijakan akuntansi yang disetujui. Kuantitas kosong/0 tidak ditagih.</p><div className="grid sm:grid-cols-2 gap-3">{(['tax_minor','freight_minor'] as const).map(k=><label key={k}>{k==='tax_minor'?'Pajak nonrecoverable':'Freight'} (minor units)<input type="number" required min="0" max="999999999999999" className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form[k]} onChange={e=>update(k,e.target.value)}/></label>)}</div></section>}
                <label>Dasar kebijakan / alasan<textarea required maxLength={255} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={form.reason} onChange={e=>update('reason',e.target.value)}/></label>
                <button disabled={busy||!enabled} className="border rounded-lg px-4 py-2 font-semibold disabled:opacity-50">Ajukan untuk persetujuan</button>
                {key.current&&<p className="text-xs break-all">Kunci pengajuan {key.current}. Jika respons tidak pasti, periksa histori dan gunakan data yang sama.</p>}
            </form>}
            <section className="border rounded-2xl p-5 space-y-3">
                <h3 className="text-lg font-semibold">Histori dokumen</h3>
                {!register.data.length&&<p>Tidak ada dokumen pada halaman ini.</p>}
                {register.data.map(r=><article key={r.id} className="border rounded-xl p-4 space-y-2">
                    <div className="flex flex-wrap justify-between gap-2"><strong>#{r.id} · {labels[r.kind]??r.kind} · {format(r.amount_minor)} IDR</strong><span>{r.state}</span></div>
                    <p className="text-sm">Subjek #{r.subject_id} {r.variant_key>0?' / varian #'+r.variant_key:''} · {r.document_ref} · pengaju #{r.requested_by}</p>
                    <p className="text-sm">{r.reason}</p><details><summary>Detail bukti</summary><p className="break-all text-xs">{r.document_sha256}</p>{r.invoice_lines&&<pre className="text-xs whitespace-pre-wrap break-all">{r.invoice_lines}</pre>}{r.source_digest&&<p className="text-xs break-all">{r.valuation_method} · {r.source_digest}</p>}<p>{r.decided_at??'Belum diputuskan'} · {r.decision_reason??'—'}</p></details>
                    {register.can_draft&&r.state==='pending'&&(r.requested_by===register.actor_id||register.can_approve)&&<button disabled={busy} className="border rounded-lg p-2" onClick={()=>{setSelected(r);setReason('');}}>Tinjau keputusan</button>}
                </article>)}
                {register.next_before!==null&&<Link href={path+'?before='+register.next_before} className="underline">Halaman berikutnya</Link>}
                <Link href={path} className="underline ml-3">Kembali ke terbaru</Link>
            </section>
            <section className="border rounded-2xl p-5 space-y-4">
                <h3 className="text-lg font-semibold">Subledger payable · {register.supplier_payable_enabled?'Pilot aktif':'Nonaktif'}</h3>
                <p className="text-sm text-muted">Invoice harus cocok dengan total satu batch receipt; approval memposting debit clearing dan kredit payable. Kredit hanya untuk invoice terkait. Pembayaran berbukti dicatat di akun clearing, bukan settlement bank. Pajak/freight dan saldo AP historis belum termasuk.</p>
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
            <section className="border rounded-2xl p-5 space-y-3">
                <h3 className="text-lg font-semibold">Piutang pembukaan dan penerimaan</h3><p className="text-sm text-muted">Dokumen eksternal yang disetujui; tidak mengubah penjualan POS, kas fisik atau loyalty.</p>
                {register.receivable.truncated&&<p>100 posting terbaru saja.</p>}
                {register.receivable.data.map(r=><article className="border rounded-xl p-3" key={r.id}><strong>#{r.id} · {r.kind} · {format(r.amount_minor)} IDR</strong><p className="text-sm">Pelanggan #{r.customer_id} · pembukaan #{r.opening_authorization_id} · otorisasi #{r.authorization_id}{r.reverses_id?' · reversal #'+r.reverses_id:''}</p><p className="text-xs">{r.reason}</p></article>)}
                {!register.receivable.data.length&&<p>Belum ada jurnal piutang.</p>}
                {register.can_approve&&<form onSubmit={reverseDocument} className="grid sm:grid-cols-2 gap-3">
                    <label>Jenis reversal<select className="block w-full border rounded-lg p-2 bg-transparent" value={reverseKind} disabled={busy} onChange={e=>setReverseKind(e.target.value)}><option value="payment-reversal">Pembayaran supplier</option><option value="collection-reversal">Penerimaan piutang</option></select></label>
                    <label>ID otorisasi asli<input type="number" min="1" required className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={reverseId} onChange={e=>setReverseId(e.target.value)}/></label>
                    <label className="sm:col-span-2">Alasan reversal<textarea required maxLength={255} className="block w-full border rounded-lg p-2 bg-transparent" disabled={busy} value={reverseReason} onChange={e=>setReverseReason(e.target.value)}/></label>
                    <button disabled={busy} className="border rounded-xl p-2">Konfirmasi reversal bukti</button>
                </form>}
            </section>
            <section className="border rounded-2xl p-5 space-y-3">
                <h3 className="text-lg font-semibold">Pembukaan entitas dan matching bank</h3>
                <p className="text-sm text-muted">Bukti eksternal diperiksa dua operator. Clearing yang cocok dipindahkan ke akun bank tanpa klaim verifikasi provider. Reversal matching harus mendahului reversal sumber.</p>
                {register.entity.truncated&&<p>100 jurnal terbaru.</p>}
                {register.entity.data.map(r=><article key={r.id} className="border rounded-xl p-3"><strong>#{r.id} · {labels[r.kind]??r.kind} · {format(r.amount_minor)} IDR</strong><p className="text-sm">Sumber #{r.source_id} · otorisasi #{r.authorization_id} · {r.created_at}</p>{r.lines.map(l=><p className="text-sm" key={l.account}>{l.account}: D {format(l.debit)} / K {format(l.credit)}</p>)}</article>)}
                {!register.entity.data.length&&<p>Belum ada posting entitas.</p>}
            </section>
            <section className="border rounded-2xl p-5 space-y-3"><h3 className="font-semibold">Bukti status Midtrans · {register.midtrans_environment}</h3><p className="text-sm text-muted">GET Status dari merchant yang dikonfigurasi di server. Tidak memindahkan dana, bukan payout bank. Referensi collection harus cocok persis dengan order provider. Observasi berlaku pada waktu pemeriksaan.</p>
                {register.can_approve&&register.midtrans_status_enabled&&<form onSubmit={verifyProvider} className="grid sm:grid-cols-3 gap-2"><label>ID jurnal collection<input required min="1" type="number" value={providerEntry} onChange={e=>setProviderEntry(e.target.value)} className="block w-full border rounded-lg p-2 bg-transparent"/></label><label>Order ID provider<input required maxLength={80} value={providerOrder} onChange={e=>setProviderOrder(e.target.value)} className="block w-full border rounded-lg p-2 bg-transparent"/></label><button disabled={busy} className="border rounded-xl p-2">Periksa status</button></form>}
                {register.provider_evidence.data.map(r=><p key={r.id} className="border rounded-lg p-3">#{r.id} · {r.provider_order_id} · {format(r.amount_minor)} IDR · {r.environment} · {r.observed_at}</p>)}
            </section>
            {selected&&<section className="border rounded-2xl p-5 space-y-3" aria-label="Keputusan dokumen">
                <h3 className="font-semibold">Tinjau #{selected.id} · {selected.document_ref}</h3>
                <p className="text-sm">Bandingkan dokumen asli dengan hash dan nilai. Persetujuan bukan verifikasi eksternal otomatis.</p>{selected.opening_lines&&<pre className="text-xs whitespace-pre-wrap break-all">{selected.opening_lines}</pre>}{selected.due_date&&<p>Jatuh tempo: {selected.due_date}</p>}{selected.kind==='supplier_invoice_partial'&&<p>Pajak nonrecoverable: {format(Number(selected.tax_minor??0))} · Freight: {format(Number(selected.freight_minor??0))}</p>}{selected.warehouse_mapping&&<details><summary>Pemetaan lokasi asli</summary><pre className="text-xs whitespace-pre-wrap break-all">{selected.warehouse_mapping}</pre><pre className="text-xs whitespace-pre-wrap break-all">{selected.warehouse_physical}</pre><p>Default: {selected.warehouse_default_id}</p></details>}{selected.credit_noncash_tenders&&<details><summary>Bukti tender nonkas</summary><pre className="text-xs break-all whitespace-pre-wrap">{selected.credit_noncash_tenders}</pre></details>}{selected.credit_shift_id&&<p>Shift kas #{selected.credit_shift_id} · uang muka {format(selected.credit_cash_minor??0)}</p>}{selected.credit_allocations&&<pre className="text-xs whitespace-pre-wrap break-all">{selected.credit_allocations}</pre>}{selected.invoice_lines&&<pre className="text-xs whitespace-pre-wrap break-all">{selected.invoice_lines}</pre>}{selected.source_digest&&<p className="text-xs break-all">{selected.valuation_method} · {selected.source_digest}</p>}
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
