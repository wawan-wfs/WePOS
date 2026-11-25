import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../services/api_service.dart';

class WarehouseRegistryScreen extends StatefulWidget{
  const WarehouseRegistryScreen({super.key,required this.api});
  final ApiService api;
  @override State<WarehouseRegistryScreen> createState()=>_WarehouseRegistryScreenState();
}
class _WarehouseRegistryScreenState extends State<WarehouseRegistryScreen>{
  late final Uri _origin;
  late final int _epoch;
  final _query=TextEditingController();
  List<Map<String,dynamic>> _rows=[];
  bool _busy=false,_writes=false;
  int _page=1,_last=1,_total=0;
  String? _message;
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_epoch;
  @override void initState(){super.initState();_origin=widget.api.origin!;_epoch=widget.api.sessionEpoch;_load(1);}
  @override void dispose(){_query.dispose();super.dispose();}
  Future<dynamic> _request(String method,String path,{Map<String,dynamic>? data,Map<String,dynamic>? query})async=>
    (await widget.api.checkoutRequest(method,'/warehouse-registry'+path,origin:_origin,epoch:_epoch,data:data,queryParams:query)).data;
  Future<void> _read(int page)async{
    _rows=[];_writes=false;
    final result=await _request('GET','',query:{'q':_query.text.trim(),'page':page}) as Map;
    if(!_valid)return;
    if(result['metadata_only']!=true)throw const FormatException('Invalid registry');
    _rows=(result['rows'] as List).map((x)=>Map<String,dynamic>.from(x as Map)).toList();
    _writes=result['writes_enabled']==true;_page=result['page'] as int;_last=result['last_page'] as int;_total=result['total'] as int;
  }
  Future<void> _run(Future<void> Function() action)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_message=null;});
    try{await action();}
    on DioException catch(e){if(_valid){_writes=false;if(e.response?.statusCode==403||e.response?.statusCode==401)_rows=[];
      _message=switch(e.response?.statusCode){403||401=>'Akses tidak tersedia.',409=>'Lokasi berubah atau tidak dapat diarsipkan. Muat ulang.',422=>'Isian tidak valid.',_=>'Hasil belum terkonfirmasi. Periksa daftar sebelum mengulang.'};}}
    catch(_){if(_valid){_writes=false;_message='Data belum dapat dikonfirmasi.';}}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _load(int page)=>_run(()=>_read(page));
  Future<void> _edit(Map<String,dynamic>? row)async{
    if(!_valid||_busy||!_writes)return;
    final data=await showDialog<Map<String,dynamic>>(context:context,builder:(_)=>_WarehouseEditor(row:row));
    if(data==null||!_valid)return;
    await _run(()async{
      _writes=false;
      await _request(row==null?'POST':'PUT',row==null?'':'/'+row['id'].toString(),data:data);
      await _read(_page);_message='Metadata tersimpan.';
    });
  }
  Future<void> _state(Map<String,dynamic> row)async{
    final active=row['is_active']!=true;
    if(!_valid||_busy||!_writes||(!active&&row['is_default']==true))return;
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(title:Text(active?'Aktifkan lokasi?':'Arsipkan lokasi?'),
      content:Text(row['name'].toString()+' — tidak mengubah saldo stok.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Konfirmasi'))]));
    if(yes!=true||!_valid)return;
    await _run(()async{
      _writes=false;
      await _request('POST','/'+row['id'].toString()+'/state',data:{'active':active,'revision':row['revision']});
      await _read(_page);_message='Status lokasi tersimpan.';
    });
  }
  @override Widget build(BuildContext context){
    final writable=_writes&&!_busy&&_valid;
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Registry lokasi'),actions:[
      IconButton(onPressed:_busy?null:()=>_load(_page),icon:const Icon(Icons.refresh),tooltip:'Muat ulang')]),
      floatingActionButton:writable?FloatingActionButton.extended(onPressed:()=>_edit(null),icon:const Icon(Icons.add),label:const Text('Lokasi baru')):null,
      body:SafeArea(child:Column(children:[
        Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text('$_total lokasi · '+(_writes?'Pilot metadata':'Hanya baca'),style:Theme.of(context).textTheme.titleMedium),
          const Text('Metadata saja. Tidak memindahkan PO atau stok. Lokasi default dipertahankan.'),
          const SizedBox(height:12),
          TextField(controller:_query,enabled:!_busy,maxLength:80,onSubmitted:(_)=>_load(1),
            decoration:InputDecoration(labelText:'Cari nama atau kode',counterText:'',prefixIcon:const Icon(Icons.search),
              suffixIcon:IconButton(onPressed:_busy?null:()=>_load(1),icon:const Icon(Icons.arrow_forward)))),
        ])),
        if(_busy)const LinearProgressIndicator(),
        if(_message!=null)Padding(padding:const EdgeInsets.all(12),child:Text(_message!)),
        Expanded(child:ListView.builder(padding:const EdgeInsets.fromLTRB(12,0,12,80),itemCount:_valid?_rows.length:0,
          itemBuilder:(ctx,i){final row=_rows[i];return Card(child:ListTile(leading:const Icon(Icons.location_on_outlined),
            title:Text(row['name'].toString()),subtitle:Text((row['code']??'Tanpa kode').toString()+' · '+(row['is_active']==true?'Aktif':'Arsip')+
              (row['is_default']==true?' · Default':'')+'\n'+(row['address']??'Alamat belum diisi').toString()),
            trailing:PopupMenuButton<String>(enabled:writable,onSelected:(v){if(v=='edit'){_edit(row);}else{_state(row);}},
              itemBuilder:(_)=>[const PopupMenuItem(value:'edit',child:Text('Edit')),
                if(!(row['is_active']==true&&row['is_default']==true))PopupMenuItem(value:'state',child:Text(row['is_active']==true?'Arsipkan':'Aktifkan'))]))); })),
        Row(mainAxisAlignment:MainAxisAlignment.center,children:[
          IconButton(onPressed:_busy||_page<=1?null:()=>_load(_page-1),icon:const Icon(Icons.chevron_left)),
          Text('$_page / $_last'),
          IconButton(onPressed:_busy||_page>=_last||_page>=1000?null:()=>_load(_page+1),icon:const Icon(Icons.chevron_right)),
        ])
      ]))));
  }
}
class _WarehouseEditor extends StatefulWidget{
  const _WarehouseEditor({this.row});
  final Map<String,dynamic>? row;
  @override State<_WarehouseEditor> createState()=>_WarehouseEditorState();
}
class _WarehouseEditorState extends State<_WarehouseEditor>{
  final _form=GlobalKey<FormState>();
  late final TextEditingController _name,_code,_address;
  @override void initState(){super.initState();_name=TextEditingController(text:widget.row?['name']?.toString()??'');
    _code=TextEditingController(text:widget.row?['code']?.toString()??'');_address=TextEditingController(text:widget.row?['address']?.toString()??'');}
  @override void dispose(){_name.dispose();_code.dispose();_address.dispose();super.dispose();}
  void _save(){
    if(!_form.currentState!.validate())return;
    Navigator.pop(context,<String,dynamic>{'name':_name.text.trim(),'code':_code.text.trim().toUpperCase(),
      'address':_address.text.trim().isEmpty?null:_address.text.trim(),if(widget.row!=null)'revision':widget.row!['revision']});
  }
  @override Widget build(BuildContext context)=>AlertDialog(title:Text(widget.row==null?'Lokasi baru':'Edit lokasi'),
    content:SingleChildScrollView(child:Form(key:_form,child:Column(mainAxisSize:MainAxisSize.min,children:[
      TextFormField(controller:_name,maxLength:150,decoration:const InputDecoration(labelText:'Nama'),validator:(v)=>v==null||v.trim().isEmpty?'Wajib diisi':null),
      TextFormField(controller:_code,maxLength:32,decoration:const InputDecoration(labelText:'Kode unik'),validator:(v)=>!RegExp(r'^[A-Za-z0-9_-]{1,32}$').hasMatch(v??'')?'Kode tidak valid':null),
      TextFormField(controller:_address,maxLength:500,maxLines:3,decoration:const InputDecoration(labelText:'Alamat (opsional)')),
    ]))),actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Batal')),FilledButton(onPressed:_save,child:const Text('Simpan'))]);
}
