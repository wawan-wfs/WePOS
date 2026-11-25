import React,{useState} from 'react';
import {Head,Link,router,useForm} from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import {MapPin,Plus,Search,Archive,Edit,ArrowLeft} from 'lucide-react';

type Location={id:number;name:string;code:string|null;address:string|null;is_active:boolean;is_default:boolean;revision:string};
type Props={rows:Location[];page:number;last_page:number;total:number;writes_enabled:boolean;q:string;metadata_only:boolean};
type Fields={name:string;code:string;address:string;revision:string};
export default function WarehouseRegistry({rows,page,last_page,total,writes_enabled,q}:Props){
 const [query,setQuery]=useState(q),[editing,setEditing]=useState<Location|null|undefined>(undefined),[message,setMessage]=useState('');
 const [busy,setBusy]=useState(false);
 const form=useForm<Fields>({name:'',code:'',address:'',revision:''});
 function open(row:Location|null){
  setMessage('');form.clearErrors();
  form.setData({name:row?.name??'',code:row?.code??'',address:row?.address??'',revision:row?.revision??''});setEditing(row);
 }
 function save(e:React.FormEvent){
  e.preventDefault();if(!writes_enabled||editing===undefined||form.processing)return;
  const options={preserveScroll:true,onSuccess:()=>{setEditing(undefined);setMessage('Metadata tersimpan.');}};
  if(editing)form.put('/warehouse-registry/'+editing.id,options);
  else form.post('/warehouse-registry',options);
 }
 function state(row:Location){
  if(busy||!writes_enabled||(row.is_active&&row.is_default))return;
  if(!window.confirm(row.is_active?'Arsipkan lokasi '+row.name+'?':'Aktifkan lokasi '+row.name+'?'))return;
  setBusy(true);setMessage('');
  router.post('/warehouse-registry/'+row.id+'/state',{active:!row.is_active,revision:row.revision},{
    preserveScroll:true,onError:errors=>setMessage(Object.values(errors).join(' ')),
    onSuccess:()=>setMessage('Status lokasi tersimpan.'),onFinish:()=>setBusy(false),
  });
 }
 const visit=(p:number)=>router.get('/warehouse-registry',{q:query,page:p});
 const errors=form.errors as Partial<Record<keyof Fields|'warehouse',string>>;
 return <AuthenticatedLayout title="Registry lokasi">
   <Head title="Registry lokasi warehouse"/>
   <div className="space-y-5">
    <section className="border rounded-2xl p-6" style={{borderColor:'var(--border-primary)',background:'var(--bg-secondary)'}}>
     <div className="flex flex-wrap items-start justify-between gap-4">
      <div><p className="text-xs uppercase tracking-widest text-muted">WePOS · Master data</p><h2 className="text-2xl font-bold mt-2">Registry lokasi warehouse</h2>
       <p className="text-sm text-muted mt-2">{total} lokasi terdaftar · {writes_enabled?'Pilot metadata diizinkan':'Hanya baca'}</p></div>
      <Link href="/warehouse-control" className="btn btn-secondary"><ArrowLeft size={16}/>Kendali warehouse</Link>
     </div>
     <p className="mt-4 text-sm">Perubahan nama, kode, alamat dan status tidak membagi stok atau memindahkan PO. Lokasi default tidak dapat diarsipkan.</p>
    </section>
    <section className="border rounded-2xl p-5" style={{borderColor:'var(--border-primary)'}}>
     <div className="flex flex-wrap gap-3 justify-between">
      <form className="flex flex-wrap gap-2" onSubmit={e=>{e.preventDefault();visit(1);}}>
       <input className="rounded-xl border p-3 bg-transparent" aria-label="Cari lokasi" placeholder="Nama atau kode" maxLength={80} value={query} onChange={e=>setQuery(e.target.value)}/>
       <button type="submit" className="btn btn-secondary"><Search size={16}/>Cari</button>
      </form>
      {writes_enabled&&<button className="btn btn-primary" disabled={busy||form.processing} onClick={()=>open(null)}><Plus size={16}/>Lokasi baru</button>}
     </div>
     {message&&<p className="mt-3 text-sm" role="status">{message}</p>}
     {editing!==undefined&&writes_enabled&&<form onSubmit={save} className="border rounded-xl p-4 mt-4 space-y-4" aria-label="Editor metadata">
      <h3 className="font-semibold">{editing?'Edit '+editing.name:'Lokasi baru'}</h3>
      <div className="grid sm:grid-cols-2 gap-3">
       <label>Nama<input className="w-full border rounded-lg p-3 bg-transparent" required maxLength={150} value={form.data.name} onChange={e=>form.setData('name',e.target.value)}/></label>
       <label>Kode<input className="w-full border rounded-lg p-3 bg-transparent uppercase" required maxLength={32} pattern="[A-Za-z0-9_-]+" value={form.data.code} onChange={e=>form.setData('code',e.target.value)}/></label>
      </div>
      <label className="block">Alamat (opsional)<textarea className="w-full rounded-lg p-3 border bg-transparent" maxLength={500} rows={3} value={form.data.address} onChange={e=>form.setData('address',e.target.value)}/></label>
      {Object.keys(errors).length>0&&<div role="alert" className="text-sm">{Object.values(errors).join(' · ')}</div>}
      <div className="flex gap-2"><button type="button" className="btn btn-secondary" disabled={form.processing} onClick={()=>setEditing(undefined)}>Batal</button>
       <button type="submit" className="btn btn-primary" disabled={form.processing}>Simpan metadata</button></div>
     </form>}
     <div className="grid gap-3 mt-5 md:grid-cols-2 xl:grid-cols-3">
      {rows.map(row=><article key={row.id} className="rounded-xl border p-4" style={{borderColor:'var(--border-primary)'}}>
       <div className="flex gap-3 items-start"><MapPin size={20}/><div className="min-w-0"><h3 className="font-semibold break-words">{row.name}</h3><p className="text-xs text-muted">{row.code??'Tanpa kode'} · {row.is_active?'Aktif':'Arsip'}{row.is_default?' · Default':''}</p></div></div>
       <p className="text-sm mt-3 break-words">{row.address||'Alamat belum diisi.'}</p>
       {writes_enabled&&<div className="flex flex-wrap gap-2 mt-4"><button disabled={busy||form.processing} className="btn btn-secondary" onClick={()=>open(row)}><Edit size={14}/>Edit</button>
        <button disabled={busy||form.processing||(row.is_default&&row.is_active)} className="btn btn-secondary" onClick={()=>state(row)}><Archive size={14}/>{row.is_active?'Arsipkan':'Aktifkan'}</button></div>}
      </article>)}
     </div>
     {!rows.length&&<p className="p-8 text-center text-muted">Tidak ada lokasi.</p>}
     <div className="flex justify-between mt-5 items-center">
      <button className="btn btn-secondary" disabled={page<=1} onClick={()=>visit(page-1)}>Sebelumnya</button>
      <span>{page} / {last_page}</span><button className="btn btn-secondary" disabled={page>=last_page||page>=1000} onClick={()=>visit(page+1)}>Berikutnya</button>
     </div>
    </section>
   </div>
 </AuthenticatedLayout>;
}
