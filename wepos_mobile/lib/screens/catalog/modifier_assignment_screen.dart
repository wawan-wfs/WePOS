import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../services/api_service.dart';

/// Selected IDs are retained across search and pagination; no automatic writes.
class ModifierAssignmentScreen extends StatefulWidget {
  const ModifierAssignmentScreen({super.key,required this.api,required this.productId});
  final ApiService api;
  final int productId;
  @override
  State<ModifierAssignmentScreen> createState()=>_ModifierAssignmentScreenState();
}
class _ModifierAssignmentScreenState extends State<ModifierAssignmentScreen>{
  late final Uri _origin;
  late final int _epoch;
  final _search=TextEditingController();
  final _selected=<int>{},_initial=<int>{};
  final _labels=<int,String>{};
  List<Map<String,dynamic>> _rows=[];
  String? _revision,_message;
  String _name='';
  bool _busy=false,_writable=false;
  int _page=1,_last=1;
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_epoch;
  bool get _dirty=>_selected.length!=_initial.length||!_selected.containsAll(_initial);
  String get _path=>'/master-data/products/'+widget.productId.toString()+'/attachments';
  @override
  void initState(){super.initState();_origin=widget.api.origin!;_epoch=widget.api.sessionEpoch;_reload();}
  @override
  void dispose(){_search.dispose();super.dispose();}
  Future<dynamic> _request(String method,String path,{Map<String,dynamic>? data,Map<String,dynamic>? query})async=>
    (await widget.api.checkoutRequest(method,path,origin:_origin,epoch:_epoch,data:data,queryParams:query)).data;
  Future<void> _run(Future<void> Function() fn)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_message=null;});
    try{await fn();}
    on DioException catch(e){
      if(_valid){
        if(e.response?.statusCode==403||e.response?.statusCode==401){_rows=[];_selected.clear();_labels.clear();_initial.clear();_revision=null;_writable=false;}
        _message=e.response?.statusCode==409?'Relasi berubah. Muat ulang sebelum menyimpan.':'Hasil belum terkonfirmasi. Muat ulang dan periksa izin.';
      }
    }catch(_){if(_valid)_message='Tidak dapat memuat data.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _load(int page)async{
    final data=await _request('GET','/master-data/modifiers',query:{'page':page,'q':_search.text.trim()}) as Map;
    if(!_valid)return;
    _rows=(data['data'] as List).map((x)=>Map<String,dynamic>.from(x as Map)).toList();
    for(final row in _rows){_labels[row['id'] as int]=(row['fields'] as Map)['name'].toString();}
    _page=data['meta']['current_page'] as int;_last=data['meta']['last_page'] as int;
    _writable=_writable&&data['writes_enabled']==true;
  }
  Future<void> _read()async{
    _writable=false;_revision=null;_rows=[];_selected.clear();_initial.clear();_labels.clear();
    final data=await _request('GET',_path) as Map;
    if(!_valid)return;
    _name=data['name'].toString();_revision=data['revision'] as String;
    _initial.addAll((data['modifier_ids'] as List).cast<int>());_selected.addAll(_initial);
    for(final row in data['attached'] as List){_labels[row['id'] as int]=row['name'].toString();}
    _writable=data['writes_enabled']==true;
    await _load(1);
  }
  Future<void> _reload()=>_run(_read);
  Future<void> _save()async{
    if(!_valid||_busy||!_writable||_revision==null||!_dirty)return;
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:const Text('Simpan relasi modifier?'),
      content:Text('Modifier terpilih: '+_selected.length.toString()+'. Perubahan berlaku pada katalog berikutnya. Order lama tetap menggunakan catatan aslinya.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Simpan'))]));
    if(yes!=true||!_valid)return;
    await _run(()async{
      final ids=_selected.toList()..sort();
      _writable=false;
      await _request('PUT',_path,data:{'modifier_ids':ids,'revision':_revision});
      if(!_valid)return;
      await _read();_message='Relasi dikonfirmasi server.';
    });
  }
  @override Widget build(BuildContext context){
    final enabled=_valid&&!_busy&&_writable;
    return PopScope(canPop:!_busy,child:Scaffold(
      appBar:AppBar(title:const Text('Assignment modifier'),actions:[
        IconButton(onPressed:_busy?null:_reload,icon:const Icon(Icons.refresh),tooltip:'Muat ulang (buang perubahan lokal)')]),
      body:SafeArea(child:Column(children:[
        if(_busy)const LinearProgressIndicator(),
        Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text(_name,style:Theme.of(context).textTheme.headlineSmall),
          Text('Terpilih: '+_selected.length.toString()+' / 50'+(_dirty?' • belum disimpan':'')),
          const Text('Modifier nonaktif dapat dilepas, tetapi tidak dapat dipasang kembali sebelum aktif.'),
          if(_message!=null)Text(_message!),
          const SizedBox(height:12),
          TextField(controller:_search,maxLength:80,enabled:!_busy,onSubmitted:(_)=>_run(()=>_load(1)),
            decoration:InputDecoration(labelText:'Cari modifier',counterText:'',prefixIcon:const Icon(Icons.search),
              suffixIcon:IconButton(onPressed:_busy?null:()=>_run(()=>_load(1)),icon:const Icon(Icons.arrow_forward)))),
          if(_selected.isNotEmpty)ConstrainedBox(constraints:const BoxConstraints(maxHeight:112),child:SingleChildScrollView(
            child:Wrap(spacing:6,runSpacing:4,children:[
              for(final id in (_selected.toList()..sort()))InputChip(label:Text(_labels[id]??'#'+id.toString()),
                onDeleted:enabled?()=>setState(()=>_selected.remove(id)):null),
            ]))),
        ])),
        Expanded(child:ListView.builder(itemCount:_valid?_rows.length:0,itemBuilder:(context,i){
          final row=_rows[i],fields=row['fields'] as Map,id=row['id'] as int;
          final active=row['active']==true,selected=_selected.contains(id);
          return CheckboxListTile(value:selected,title:Text(fields['name'].toString()),
            subtitle:Text((active?'Aktif':'Arsip')+' • '+fields['min_selections'].toString()+'–'+fields['max_selections'].toString()+' opsi'),
            onChanged:enabled&&(selected||(active&&_selected.length<50))?(v)=>setState((){if(v==true){_selected.add(id);}else{_selected.remove(id);}}):null);
        })),
        Row(mainAxisAlignment:MainAxisAlignment.center,children:[
          IconButton(onPressed:_busy||_page<=1?null:()=>_run(()=>_load(_page-1)),icon:const Icon(Icons.chevron_left)),
          Text('$_page / $_last'),
          IconButton(onPressed:_busy||_page>=_last?null:()=>_run(()=>_load(_page+1)),icon:const Icon(Icons.chevron_right)),
        ]),
        Padding(padding:const EdgeInsets.all(16),child:SizedBox(width:double.infinity,child:FilledButton.icon(
          onPressed:enabled&&_dirty?_save:null,icon:const Icon(Icons.save_outlined),label:const Text('Simpan relasi')))),
      ]))));
  }
}
