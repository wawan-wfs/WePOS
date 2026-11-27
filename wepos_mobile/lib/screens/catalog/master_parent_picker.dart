import 'package:flutter/material.dart';
import '../../services/api_service.dart';

class MasterParentPicker extends StatefulWidget{
  const MasterParentPicker({super.key,required this.api,required this.origin,required this.epoch,required this.kind,this.excludeId});
  final ApiService api;
  final Uri origin;
  final int epoch;
  final String kind;
  final int? excludeId;
  @override State<MasterParentPicker> createState()=>_MasterParentPickerState();
}
class _MasterParentPickerState extends State<MasterParentPicker>{
  final _search=TextEditingController();
  List<Map<String,dynamic>> _rows=[];
  bool _busy=false;
  String? _error;
  int _page=1,_last=1;
  bool get _valid=>mounted&&widget.api.origin==widget.origin&&widget.api.sessionEpoch==widget.epoch;
  @override void initState(){super.initState();_load(1);}
  @override void dispose(){_search.dispose();super.dispose();}
  Future<void> _load(int page)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_error=null;_rows=[];});
    try{
      final path=widget.kind=='products'?'/catalog-admin/products':'/master-data/'+widget.kind;
      final raw=(await widget.api.checkoutRequest('GET',path,origin:widget.origin,epoch:widget.epoch,
        queryParams:{'page':page,'q':_search.text.trim()})).data as Map;
      if(!_valid)return;
      _page=raw['meta']['current_page'] as int;_last=raw['meta']['last_page'] as int;
      for(final row in raw['data'] as List){
        final id=row['id'] as int;
        final fields=widget.kind=='products'?row:row['fields'] as Map;
        final active=widget.kind=='products'?row['is_active']==true:row['active']==true;
        if(active&&id!=widget.excludeId)_rows.add({'id':id,'name':fields['name'].toString(),'sku':fields['sku']});
      }
      // Inactive modifier groups can receive options before activation (required workflow).
      if(widget.kind=='modifiers'){
        _rows=(raw['data'] as List).map((row)=>{'id':row['id'] as int,'name':(row['fields'] as Map)['name'].toString(),
          'sku':row['active']==true?'Aktif':'Nonaktif — dapat ditambahkan opsi'}).toList();
      }
    }catch(_){if(_valid)_error='Data induk belum tersedia atau izin tidak cukup.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override Widget build(BuildContext context)=>AlertDialog(
    title:const Text('Pilih induk dari server'),
    content:SizedBox(width:440,height:400,child:Column(children:[
      TextField(controller:_search,maxLength:80,enabled:!_busy,onSubmitted:(_)=>_load(1),
        decoration:InputDecoration(labelText:'Cari nama',counterText:'',prefixIcon:const Icon(Icons.search),
          suffixIcon:IconButton(onPressed:_busy?null:()=>_load(1),icon:const Icon(Icons.arrow_forward)))),
      if(_busy)const LinearProgressIndicator(),
      if(_error!=null)Text(_error!),
      Expanded(child:ListView.builder(itemCount:_valid?_rows.length:0,itemBuilder:(ctx,i){
        final r=_rows[i];
        return ListTile(title:Text(r['name'].toString()),subtitle:Text((r['sku']??'ID '+r['id'].toString()).toString()),
          onTap:_busy?null:()=>Navigator.pop(context,r));
      })),
      Row(mainAxisAlignment:MainAxisAlignment.center,children:[
        IconButton(onPressed:_busy||_page<=1?null:()=>_load(_page-1),icon:const Icon(Icons.chevron_left)),
        Text('$_page / $_last'),
        IconButton(onPressed:_busy||_page>=_last?null:()=>_load(_page+1),icon:const Icon(Icons.chevron_right)),
      ])
    ])),
    actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Batal'))]);
}
