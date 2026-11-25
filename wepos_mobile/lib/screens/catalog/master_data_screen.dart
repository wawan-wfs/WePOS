import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../services/api_service.dart';
import 'master_parent_picker.dart';

class _Field {
  const _Field(this.key,this.label,{this.type='text',this.optional=false,this.initial='',this.choices=const []});
  final String key,label,type,initial;
  final bool optional;
  final List<String> choices;
}
class _Module {
  const _Module(this.title,this.help,this.icon,this.fields);
  final String title,help;
  final IconData icon;
  final List<_Field> fields;
}
const _name=_Field('name','Nama');
const _active=_Field('is_active','Aktif',type:'bool',initial:'true');
const _price=_Field('price','Harga jual (Rp)',type:'int',initial:'0');
const _modules=<String,_Module>{
  'categories':_Module('Kategori','Kelompok katalog dan hierarki induk.',Icons.category_outlined,[
    _name,_Field('parent_id','ID induk',type:'int',optional:true),_Field('description','Deskripsi',optional:true),
    _Field('position','Urutan',type:'int',initial:'0'),_active]),
  'variants':_Module('Varian','Identitas dan harga; tidak mengubah stok.',Icons.layers_outlined,[
    _Field('product_id','ID produk induk',type:'int'),_name,_Field('sku','SKU',optional:true),_Field('barcode','Barcode',optional:true),_price,_active]),
  'modifiers':_Module('Modifier','Buat nonaktif, tambahkan opsi, lalu aktifkan.',Icons.tune,[
    _name,_Field('is_required','Wajib dipilih',type:'bool',initial:'false'),
    _Field('min_selections','Minimum',type:'int',initial:'0'),_Field('max_selections','Maksimum',type:'int',initial:'1'),
    _Field('is_active','Aktif',type:'bool',initial:'false')]),
  'options':_Module('Opsi modifier','Harga dan urutan opsi tambahan.',Icons.checklist,[
    _Field('modifier_id','ID modifier induk',type:'int'),_name,_price,_Field('position','Urutan',type:'int',initial:'0'),
    _Field('is_default','Pilihan default',type:'bool',initial:'false'),_active]),
  'vouchers':_Module('Voucher','Atur masa berlaku, nilai dan batas penggunaan.',Icons.local_offer_outlined,[
    _name,_Field('code','Kode unik'),_Field('type','Tipe',type:'choice',choices:['percentage','fixed'],initial:'percentage'),
    _Field('value','Nilai',type:'int'),_Field('min_order','Minimum pembelian',type:'int',initial:'0'),
    _Field('max_discount','Maksimum diskon',type:'int',optional:true),_Field('start_date','Mulai YYYY-MM-DD',optional:true),
    _Field('end_date','Akhir YYYY-MM-DD',optional:true),_Field('usage_limit','Batas penggunaan',type:'int',optional:true),_active]),
  'customers':_Module('Pelanggan','Data kontak; saldo loyalti tidak dapat diubah di sini.',Icons.people_outline,[
    _name,_Field('phone','Telepon',optional:true),_Field('email','Email',optional:true),_Field('address','Alamat',optional:true)]),
  'suppliers':_Module('Supplier','Arsip mempertahankan histori PO.',Icons.local_shipping_outlined,[
    _name,_Field('contact_person','Kontak',optional:true),_Field('phone','Telepon'),_Field('email','Email',optional:true),
    _Field('address','Alamat',optional:true),_Field('category','Kategori',optional:true),
    _Field('status','Status',type:'choice',choices:['active','inactive'],initial:'active')]),
};
class MasterDataScreen extends StatefulWidget{
  const MasterDataScreen({super.key,required this.api});
  final ApiService api;
  @override State<MasterDataScreen> createState()=>_MasterDataScreenState();
}
class _MasterDataScreenState extends State<MasterDataScreen>{
  late final Uri _origin;
  late final int _epoch;
  final _search=TextEditingController();
  List<String> _allowed=[];
  String? _kind,_error;
  List<Map<String,dynamic>> _rows=[];
  bool _busy=false,_writes=false;
  int _page=1,_last=1,_total=0;
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_epoch;
  @override void initState(){super.initState();_origin=widget.api.origin!;_epoch=widget.api.sessionEpoch;_loadModules();}
  @override void dispose(){_search.dispose();super.dispose();}
  Future<dynamic> _request(String method,String path,{Map<String,dynamic>? data,Map<String,dynamic>? query})async=>
    (await widget.api.checkoutRequest(method,'/master-data/'+path,origin:_origin,epoch:_epoch,data:data,queryParams:query)).data;
  Future<void> _run(Future<void> Function() action)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_error=null;});
    try{await action();}
    on DioException catch(e){if(_valid)_error=switch(e.response?.statusCode){403=>'Izin atau feature flag tidak tersedia.',
      409=>'Data berubah atau konflik. Muat ulang.',422=>'Data ditolak server. Periksa isian.',_=>'Hasil belum terkonfirmasi. Muat ulang sebelum mengulang.'};}
    catch(_){if(_valid)_error='Data tidak dapat dimuat.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _loadModules()=>_run(()async{
    final result=await _request('GET','modules') as Map;
    if(!_valid)return;
    _allowed=(result['modules'] as List).cast<String>().where(_modules.containsKey).toList();
    _writes=result['writes_enabled']==true;if(!_allowed.contains(_kind))_kind=null;
  });
  Future<void> _fetch(int page)async{
    final kind=_kind;if(kind==null)return;_rows=[];_writes=false;
    final data=await _request('GET',kind,query:{'q':_search.text.trim(),'page':page}) as Map;
    if(!_valid||_kind!=kind)return;
    _rows=(data['data'] as List).map((x)=>Map<String,dynamic>.from(x as Map)).toList();
    _writes=data['writes_enabled']==true;_page=data['meta']['current_page'] as int;
    _last=data['meta']['last_page'] as int;_total=data['meta']['total'] as int;
  }
  Future<void> _edit(Map<String,dynamic>? row)async{
    final kind=_kind;if(kind==null||!_valid||_busy)return;
    final result=await showDialog<Map<String,dynamic>>(context:context,builder:(_)=>_Editor(module:_modules[kind]!,row:row,api:widget.api,origin:_origin,epoch:_epoch));
    if(!_valid||result==null||kind!=_kind)return;
    await _run(()async{await _request(row==null?'POST':'PUT',kind+(row==null?'':'/'+row['id'].toString()),data:result);await _fetch(_page);});
  }
  Future<void> _state(Map<String,dynamic> row)async{
    final kind=_kind;if(kind==null||!_valid||_busy)return;final active=row['active']!=true;
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:Text(active?'Aktifkan kembali?':'Arsipkan?'),content:Text((row['fields'] as Map)['name'].toString()),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:Text(active?'Aktifkan':'Arsipkan'))]));
    if(yes!=true||!_valid||kind!=_kind)return;
    await _run(()async{await _request('POST',kind+'/'+row['id'].toString()+'/state',data:{'active':active,'revision':row['revision']});await _fetch(_page);});
  }
  @override Widget build(BuildContext context){
    final module=_modules[_kind];
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:Text(module?.title??'Master data'),
      leading:module==null?null:IconButton(icon:const Icon(Icons.arrow_back),onPressed:_busy?null:()=>setState((){
        _kind=null;_rows=[];_search.clear();_error=null;})),
      actions:[IconButton(onPressed:_busy?null:module==null?_loadModules:()=>_run(()=>_fetch(_page)),icon:const Icon(Icons.refresh))]),
      floatingActionButton:module!=null&&_writes&&!_busy&&_valid?FloatingActionButton.extended(
        onPressed:()=>_edit(null),icon:const Icon(Icons.add),label:const Text('Tambah')):null,
      body:SafeArea(child:Column(children:[
        if(_busy)const LinearProgressIndicator(),
        if(_error!=null)Padding(padding:const EdgeInsets.all(12),child:Text(_error!)),
        if(module==null)Expanded(child:ListView(padding:const EdgeInsets.all(16),children:[
          Text('Kelola data toko',style:Theme.of(context).textTheme.headlineSmall),
          const Text('Akses modul berdasarkan izin server.'),
          for(final k in _allowed)Card(child:ListTile(leading:Icon(_modules[k]!.icon),title:Text(_modules[k]!.title),
            subtitle:Text(_modules[k]!.help),trailing:const Icon(Icons.chevron_right),onTap:_busy?null:(){
              setState((){_kind=k;_search.clear();});_run(()=>_fetch(1));})),
        ]))else ...[
          Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(module.help),Text('$_total catatan • '+(_writes?'Edit diizinkan':'Baca saja')),
            const SizedBox(height:12),
            TextField(controller:_search,enabled:!_busy,maxLength:80,onSubmitted:(_)=>_run(()=>_fetch(1)),
              decoration:InputDecoration(labelText:'Cari nama',counterText:'',prefixIcon:const Icon(Icons.search),
                suffixIcon:IconButton(onPressed:_busy?null:()=>_run(()=>_fetch(1)),icon:const Icon(Icons.arrow_forward)))),
          ])),
          Expanded(child:ListView.builder(padding:const EdgeInsets.fromLTRB(12,0,12,80),itemCount:_valid?_rows.length:0,
            itemBuilder:(ctx,i){final row=_rows[i],f=row['fields'] as Map;
              return Card(child:ListTile(leading:Icon(module.icon),title:Text(f['name'].toString()),
                subtitle:Text('#'+row['id'].toString()+' • '+(row['active']==true?'Aktif':'Arsip')+
                  (f['price']!=null?' • Rp '+f['price'].toString():'')+(f['code']!=null?' • '+f['code'].toString():'')),
                trailing:PopupMenuButton<String>(enabled:_writes&&!_busy,onSelected:(v){if(v=='edit'){_edit(row);}else{_state(row);}},
                  itemBuilder:(_)=>[const PopupMenuItem(value:'edit',child:Text('Edit')),
                    PopupMenuItem(value:'state',child:Text(row['active']==true?'Arsipkan':'Aktifkan'))]))); })),
          Row(mainAxisAlignment:MainAxisAlignment.center,children:[
            IconButton(onPressed:_busy||_page<=1?null:()=>_run(()=>_fetch(_page-1)),icon:const Icon(Icons.chevron_left)),
            Text('$_page / $_last'),
            IconButton(onPressed:_busy||_page>=_last?null:()=>_run(()=>_fetch(_page+1)),icon:const Icon(Icons.chevron_right)),
          ])
        ]
      ]))));
  }
}
class _Editor extends StatefulWidget{
  const _Editor({required this.module,required this.row,required this.api,required this.origin,required this.epoch});
  final ApiService api;
  final Uri origin;
  final int epoch;
  final _Module module;
  final Map<String,dynamic>? row;
  @override State<_Editor> createState()=>_EditorState();
}
class _EditorState extends State<_Editor>{
  final _form=GlobalKey<FormState>();
  final _fields=<String,TextEditingController>{};
  final _values=<String,dynamic>{};
  final _parentNames=<String,String>{};
  static const _parents={'parent_id':'categories','product_id':'products','modifier_id':'modifiers'};
  Future<void> _pickParent(_Field f)async{
    final row=await showDialog<Map<String,dynamic>>(context:context,builder:(_)=>MasterParentPicker(api:widget.api,origin:widget.origin,epoch:widget.epoch,kind:_parents[f.key]!,excludeId:f.key=='parent_id'?widget.row?['id'] as int?:null));
    if(!mounted||row==null||widget.api.origin!=widget.origin||widget.api.sessionEpoch!=widget.epoch)return;
    setState((){_fields[f.key]!.text=row['id'].toString();_parentNames[f.key]=row['name'].toString();});
  }
  @override void initState(){super.initState();final data=widget.row?['fields'] as Map? ?? {};
    for(final f in widget.module.fields){final v=data[f.key];
      if(f.type=='bool'){_values[f.key]=v==null?f.initial=='true':v==true;}
      else if(f.type=='choice'){_values[f.key]=f.choices.contains(v)?v:f.initial;}
      else{_fields[f.key]=TextEditingController(text:f.type=='int'&&v!=null?
        (num.tryParse(v.toString())?.toStringAsFixed(0)??v.toString()):v?.toString()??f.initial);}
    }
  }
  @override void dispose(){for(final c in _fields.values)c.dispose();super.dispose();}
  void _save(){
    if(!_form.currentState!.validate())return;
    final data=<String,dynamic>{..._values};
    for(final f in widget.module.fields){
      if(!_fields.containsKey(f.key))continue;
      final v=_fields[f.key]!.text.trim();data[f.key]=v.isEmpty?null:f.type=='int'?int.parse(v):v;
    }
    if(widget.row!=null)data['revision']=widget.row!['revision'];Navigator.pop(context,data);
  }
  @override Widget build(BuildContext context)=>AlertDialog(title:Text((widget.row==null?'Tambah ':'Edit ')+widget.module.title),
    content:SizedBox(width:420,child:SingleChildScrollView(child:Form(key:_form,child:Column(mainAxisSize:MainAxisSize.min,children:[
      for(final f in widget.module.fields)
        if(f.type=='bool')SwitchListTile(title:Text(f.label),value:_values[f.key]==true,
          onChanged:widget.row!=null&&f.key=='is_active'?null:(v)=>setState(()=>_values[f.key]=v))
        else if(f.type=='choice')DropdownButtonFormField<String>(initialValue:_values[f.key] as String,
          decoration:InputDecoration(labelText:f.label),items:f.choices.map((v)=>DropdownMenuItem(value:v,child:Text(v))).toList(),
          onChanged:widget.row!=null&&f.key=='status'?null:(v)=>setState(()=>_values[f.key]=v))
        else Padding(padding:const EdgeInsets.only(top:12),child:TextFormField(controller:_fields[f.key],
          readOnly:_parents.containsKey(f.key),
          keyboardType:f.type=='int'?TextInputType.number:TextInputType.text,decoration:InputDecoration(labelText:f.label,
            helperText:_parentNames[f.key],suffixIcon:_parents.containsKey(f.key)?Row(mainAxisSize:MainAxisSize.min,children:[
              if(f.optional)IconButton(onPressed:()=>setState((){_fields[f.key]!.clear();_parentNames.remove(f.key);}),icon:const Icon(Icons.clear)),
              IconButton(onPressed:widget.row!=null&&['product_id','modifier_id'].contains(f.key)?null:()=>_pickParent(f),icon:const Icon(Icons.search)),
            ]):null),
          validator:(v){final s=v?.trim()??'';if(s.isEmpty)return f.optional?null:'Wajib diisi';
            if(f.type=='int'&&(int.tryParse(s)==null||int.parse(s)<0))return 'Masukkan bilangan bulat nonnegatif';return null;})),
    ])))),actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Batal')),
      FilledButton(onPressed:_save,child:const Text('Simpan'))]);
}
