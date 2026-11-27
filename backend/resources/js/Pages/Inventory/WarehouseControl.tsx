import React,{useEffect,useState} from 'react';
import {Head,Link,router} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {apiRequest} from '@/lib/api';
import {Boxes,Truck,ClipboardCheck,Search,RefreshCw,ArrowLeft,ChevronRight} from 'lucide-react';

type Kind='locations'|'inbound'|'stock'|'inbound-lines'|'ledger';
type Cell=string|number|boolean|null;
type Row=Record<string,Cell>;
type Result={module:Kind;rows:Row[];page:number;has_more:boolean;as_of:string;read_only:boolean;scope_note:string};
type Filters={module?:Kind;q?:string;id?:number;page?:number};
const names:Record<Kind,string>={locations:'Lokasi terdaftar',inbound:'PO terbuka',stock:'Rekonsiliasi stok','inbound-lines':'Detail baris PO',ledger:'Rantai ledger'};
const evidence:Record<string,string>={
 registered:'Terdaftar',unassigned:'Belum ditetapkan',invalid:'Relasi tidak valid',inactive:'Nonaktif',
 recorded:'Tercatat',invalid_product:'Produk tidak valid',invalid_variant:'Varian tidak valid',
 invalid_quantity:'Kuantitas tidak valid',mode_mismatch:'Mode stok berbeda',negative:'Saldo negatif',
 unknown_mode:'Mode tidak dikenal',negative_variant:'Varian negatif',allocation_mismatch:'Alokasi tidak cocok',
 no_ledger:'Tidak ada bukti ledger',invalid_latest_move:'Mutasi terakhir tidak valid',ledger_mismatch:'Saldo berbeda',
 latest_matches:'Mutasi terakhir cocok',invalid_move:'Mutasi tidak valid',invalid_variant_move:'Mutasi varian tidak valid',
 chain_gap:'Rantai terputus',unknown_opening:'Saldo awal tidak terbukti',
};
const columns:Record<Kind,[string,string][]> = {
 locations:[['name','Lokasi'],['code','Kode'],['is_active','Aktif'],['is_default','Default'],['open_po','PO terbuka']],
 inbound:[['po_number','Nomor PO'],['supplier_name','Supplier'],['expected_date','Target'],['status','Status'],
   ['warehouse_name','Tujuan tercatat'],['destination','Bukti tujuan'],['line_count','Baris'],['remaining_units','Sisa (valid)'],['invalid_lines','Baris jumlah salah']],
 'inbound-lines':[['product_name','Produk'],['variant_name','Varian'],['quantity','Dipesan'],['received_quantity','Tercatat masuk'],['remaining','Sisa'],['evidence','Pemeriksaan']],
 stock:[['name','Produk'],['sku','SKU'],['stock_mode','Mode'],['stock_quantity','Saldo'],['allocated','Alokasi varian'],
   ['ledger_balance','Saldo ledger terakhir'],['ledger_id','ID bukti'],['evidence','Pemeriksaan']],
 ledger:[['id','ID ledger'],['created_at','Waktu'],['type','Jenis'],['quantity_before','Sebelum'],['quantity','Mutasi'],['quantity_after','Sesudah'],
   ['variant_name','Varian'],['variant_quantity_before','Varian sebelum'],['variant_quantity_after','Varian sesudah'],['variant_stock_revision','Revisi'],['evidence','Pemeriksaan']],
};
function display(key:string,value:Cell|undefined){
 if(value===null||value===undefined)return '—';
 if(key==='evidence'||key==='destination')return evidence[String(value)]??String(value);
 if(key==='is_active'||key==='is_default')return value===true||value===1||value==='1'?'Ya':'Tidak';
 return String(value);
}
export default function WarehouseControl({modules,result,filters}:{modules:Kind[];result:Result;filters:Filters}){
 const [q,setQ]=useState(filters.q??'');
 const [recon,setRecon]=useState<{product_id:number;tracking:boolean;verified:boolean;unlocated_ledger_count:number;movement_count?:number;linked_ledger_count?:number}|null>(null);
 const [reconError,setReconError]=useState(''),[checking,setChecking]=useState(false);
 async function verifyLocation(){if(checking||!filters.id)return;setChecking(true);setRecon(null);setReconError('');try{const r=await apiRequest<NonNullable<typeof recon>>('/warehouse-reconciliation/'+filters.id);if(!r.ok){setReconError(r.error??'Rantai lokasi belum cocok.');return;}setRecon(r.data);}finally{setChecking(false);}}
 useEffect(()=>setQ(filters.q??''),[result.module,filters.q]);
 const kind=result.module;
 const detail=kind==='inbound-lines'||kind==='ledger';
 const visit=(next:Filters)=>router.get('/warehouse-control',next,{preserveScroll:true});
 const back=kind==='ledger'?'stock':'inbound';
 const nextKind=kind==='stock'?'ledger':'inbound-lines';
 const summary=result.rows.filter(r=>r.evidence!==undefined&&!['recorded','latest_matches'].includes(String(r.evidence))).length;
 return <AuthenticatedLayout title="Pusat kendali warehouse">
  <Head title="Pusat kendali warehouse"/>
  <main className="space-y-5">
   <section className="rounded-2xl border p-6" style={{borderColor:'var(--border-primary)',background:'var(--bg-secondary)'}}>
    <div className="flex items-start justify-between flex-wrap gap-3">
     <div><p className="text-xs uppercase tracking-widest text-muted">WePOS by WFS Project · Inventory assurance</p>
      <h2 className="text-2xl font-bold mt-2">Pusat kendali warehouse</h2>
      <p className="text-sm text-muted mt-2">Periksa lokasi, rencana penerimaan, dan bukti stok sebelum melakukan tindakan.</p></div>
     <span className="text-sm font-semibold inline-flex gap-2 items-center"><ClipboardCheck size={18}/>Hanya baca</span>
    </div>
    <p className="text-sm mt-4" role="note">{result.scope_note} Tidak ada estimasi saldo per gudang.</p>
    <p className="text-xs text-muted mt-2">Snapshot {new Date(result.as_of).toLocaleString('id-ID')}; bukan audit konsisten lintas seluruh basis data.</p>
   </section>
   <nav aria-label="Modul warehouse" className="flex flex-wrap gap-2">
    {modules.map(m=><button key={m} type="button" aria-pressed={kind===m||(detail&&back===m)}
      className={'btn '+(kind===m||(detail&&back===m)?'btn-primary':'btn-secondary')}
      onClick={()=>visit({module:m,page:1})}>{m==='locations'?<Boxes size={16}/>:m==='inbound'?<Truck size={16}/>:<ClipboardCheck size={16}/>} {names[m]}</button>)}
   </nav>
   {kind==='ledger'&&<section className="border rounded-2xl p-5 space-y-3"><div className="flex justify-between gap-3 flex-wrap"><h3 className="font-semibold">Rekonsiliasi lokasi aktual</h3><button type="button" className="btn btn-secondary" disabled={checking} onClick={verifyLocation}>Verifikasi rantai</button></div><p className="text-sm text-muted">Hanya membaca mutasi lokasi, revisi dan saldo. Histori sebelum pembukaan tidak diberi lokasi otomatis.</p>{reconError&&<p role="alert">{reconError}</p>}{recon&&recon.product_id===filters.id&&<p role="status">{recon.verified?'Rantai lokasi konsisten':'Belum dilacak per lokasi'} · {recon.linked_ledger_count??0} ledger terkait · {recon.unlocated_ledger_count} ledger belum memiliki lokasi.</p>}</section>}
   <section className="rounded-2xl border p-5" style={{borderColor:'var(--border-primary)'}}>
    <div className="flex items-center justify-between gap-3 flex-wrap">
     <div><h3 className="text-lg font-semibold">{names[kind]}{detail?' #'+filters.id:''}</h3>
       <p className="text-xs text-muted">{result.rows.length} catatan di halaman ini{(kind==='stock'||detail)?' · '+summary+' perlu diperiksa':''}</p></div>
     <div className="flex gap-2">
      {detail&&<button className="btn btn-secondary" onClick={()=>visit({module:back,page:1})}><ArrowLeft size={16}/>Kembali</button>}
      <button type="button" className="btn btn-secondary" onClick={()=>router.reload()} aria-label="Muat ulang"><RefreshCw size={16}/></button>
     </div>
    </div>
    {!detail&&<form className="flex gap-3 flex-wrap mt-4" onSubmit={e=>{e.preventDefault();visit({module:kind,q,page:1});}}>
      <label className="flex-1 min-w-[180px]"><span className="sr-only">Cari catatan</span><input className="w-full p-3 rounded-xl border bg-transparent"
        placeholder={kind==='inbound'?'Nomor PO atau supplier':'Nama atau kode'} maxLength={80} value={q} onChange={e=>setQ(e.target.value)}/></label>
      <button className="btn btn-primary"><Search size={16}/>Cari</button></form>}
    {result.rows.length===0?<p className="text-center text-muted p-10">Tidak ada catatan yang sesuai.</p>:
      <div className="overflow-x-auto mt-5" tabIndex={0} aria-label={names[kind]}><table className="text-sm w-full text-left">
       <thead><tr>{columns[kind].map(([key,label])=><th key={key} scope="col" className="p-3 whitespace-nowrap">{label}</th>)}
         {(kind==='stock'||kind==='inbound')&&<th scope="col" className="p-3">Detail</th>}</tr></thead>
       <tbody>{result.rows.map(row=><tr key={String(row.id)} className="border-t">
        {columns[kind].map(([key])=><td key={key} className="p-3 tabular-nums">{display(key,row[key])}</td>)}
        {(kind==='stock'||kind==='inbound')&&<td className="p-3"><button className="underline inline-flex items-center gap-1"
          onClick={()=>visit({module:nextKind,id:Number(row.id),page:1})}>Periksa <ChevronRight size={15}/></button></td>}
       </tr>)}</tbody></table></div>}
    <div className="flex items-center justify-between mt-5">
     <button disabled={result.page<=1} className="btn btn-secondary" onClick={()=>visit({...filters,module:kind,page:result.page-1})}>Sebelumnya</button>
     <span className="text-sm">Halaman {result.page}</span>
     <button disabled={!result.has_more||result.page>=1000} className="btn btn-secondary" onClick={()=>visit({...filters,module:kind,page:result.page+1})}>Berikutnya</button>
    </div>
   </section>
   <div className="text-sm text-muted flex flex-wrap gap-4">
    <Link href="/warehouse-balances" className="underline">Saldo lokasi yang dialokasikan</Link>
    <Link href="/inventory" className="underline">Inventaris</Link>
    {modules.includes('inbound')&&<Link href="/warehouse-registry" className="underline">Registry lokasi</Link>}
    {modules.includes('inbound')&&<Link href="/purchase-orders" className="underline">Purchase order lama</Link>}
    <Link href="/inventory/variants" className="underline">Stok varian</Link>
   </div>
  </main>
 </AuthenticatedLayout>;
}
