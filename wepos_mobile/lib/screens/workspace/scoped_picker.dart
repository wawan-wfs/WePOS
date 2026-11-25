import 'package:flutter/material.dart';
import '../../services/api_service.dart';

/// Reusable server-side search, bounded page size; never caches customer names.
class ScopedPicker extends StatefulWidget {
  const ScopedPicker({super.key,required this.api,required this.origin,required this.epoch,
    required this.kind,required this.title,this.prefix='/checkout-selection/'});
  final ApiService api;
  final Uri origin;
  final int epoch;
  final String kind,title,prefix;
  @override
  State<ScopedPicker> createState()=>_ScopedPickerState();
}
class _ScopedPickerState extends State<ScopedPicker>{
  final _search=TextEditingController();
  List<Map<String,dynamic>> _rows=[];
  int _page=1,_last=1;
  bool _busy=false;
  String? _error;
  bool get _valid=>mounted&&widget.api.origin==widget.origin&&widget.api.sessionEpoch==widget.epoch;
  @override
  void initState(){super.initState();_load(1);}
  @override
  void dispose(){_search.dispose();super.dispose();}
  Future<void> _load(int page)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_error=null;_rows=[];});
    try{
      final response=await widget.api.checkoutRequest('GET',widget.prefix+widget.kind,
        origin:widget.origin,epoch:widget.epoch,queryParams:{'q':_search.text.trim(),'page':page});
      if(!_valid)return;
      final data=response.data as Map;
      _rows=(data['data'] as List).map((r)=>Map<String,dynamic>.from(r as Map)).toList();
      _page=data['meta']['current_page'] as int;_last=data['meta']['last_page'] as int;
    }catch(_){if(_valid)_error='Daftar belum tersedia. Periksa izin dan koneksi.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override
  Widget build(BuildContext context)=>Scaffold(appBar:AppBar(title:Text(widget.title)),
    body:SafeArea(child:Column(children:[
      Padding(padding:const EdgeInsets.all(16),child:TextField(controller:_search,enabled:!_busy,maxLength:80,
        onSubmitted:(_)=>_load(1),decoration:InputDecoration(labelText:'Cari nama',counterText:'',
          prefixIcon:const Icon(Icons.search),suffixIcon:IconButton(onPressed:_busy?null:()=>_load(1),icon:const Icon(Icons.arrow_forward))))),
      if(_busy)const LinearProgressIndicator(),
      if(_error!=null)ListTile(title:Text(_error!),trailing:TextButton(onPressed:()=>_load(1),child:const Text('Ulangi'))),
      Expanded(child:_rows.isEmpty&&!_busy&&_error==null?const Center(child:Text('Tidak ada hasil')):
        ListView.separated(itemCount:_valid?_rows.length:0,separatorBuilder:(_,__)=>const Divider(height:1),
          itemBuilder:(context,i)=>ListTile(title:Text(_rows[i]['name'].toString()),
            subtitle:_rows[i]['detail']==null?null:Text(_rows[i]['detail'].toString()),
            trailing:const Icon(Icons.chevron_right),onTap:()=>Navigator.pop(context,_rows[i])))),
      Row(mainAxisAlignment:MainAxisAlignment.center,children:[
        IconButton(onPressed:_busy||_page<=1?null:()=>_load(_page-1),icon:const Icon(Icons.chevron_left)),
        Text('$_page / $_last'),
        IconButton(onPressed:_busy||_page>=_last?null:()=>_load(_page+1),icon:const Icon(Icons.chevron_right))
      ]),
    ])));
}
