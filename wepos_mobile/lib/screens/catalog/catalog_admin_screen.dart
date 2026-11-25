import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../services/api_service.dart';
import 'master_data_screen.dart';
import 'modifier_assignment_screen.dart';

class CatalogAdminScreen extends StatefulWidget{
  const CatalogAdminScreen({super.key,required this.api});
  final ApiService api;
  @override
  State<CatalogAdminScreen> createState()=>_CatalogAdminScreenState();
}
class _CatalogAdminScreenState extends State<CatalogAdminScreen>{
  late final Uri _origin;
  late final int _epoch;
  final _search=TextEditingController();
  final _money=NumberFormat.currency(locale:'id_ID',symbol:'Rp ',decimalDigits:0);
  List<Map<String,dynamic>> _rows=[],_categories=[];
  bool _busy=false,_create=false,_edit=false,_archive=false;
  int _page=1,_last=1,_total=0;
  String? _error;
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_epoch;
  @override
  void initState(){super.initState();_origin=widget.api.origin!;_epoch=widget.api.sessionEpoch;_load(1);}
  @override
  void dispose(){_search.dispose();super.dispose();}
  Future<void> _load(int page)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_error=null;_create=false;_edit=false;_archive=false;_rows=[];});
    try{
      final r=await widget.api.checkoutRequest('GET','/catalog-admin/products',origin:_origin,epoch:_epoch,
        queryParams:{'q':_search.text.trim(),'page':page});
      if(!_valid)return;
      final data=r.data as Map;
      _rows=(data['data'] as List).map((x)=>Map<String,dynamic>.from(x as Map)).toList();
      _categories=(data['categories'] as List).map((x)=>Map<String,dynamic>.from(x as Map)).toList();
      _page=data['meta']['current_page'] as int;_last=data['meta']['last_page'] as int;_total=data['meta']['total'] as int;
      _create=data['can_create']==true;_edit=data['can_edit']==true;_archive=data['can_archive']==true;
    }catch(_){if(_valid)_error='Katalog administrasi tidak tersedia.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _save(Map<String,dynamic>? row)async{
    if(_busy||!_valid)return;
    final data=await showDialog<Map<String,dynamic>>(context:context,builder:(_)=>_Editor(row:row,categories:_categories));
    if(data==null||!_valid)return;
    await _write(row==null?'POST':'PUT','/catalog-admin/products'+(row==null?'':'/'+row['id'].toString()),data);
  }
  Future<void> _deactivate(Map<String,dynamic> row)async{
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(title:const Text('Arsipkan produk?'),
      content:Text(row['name'].toString()+' tidak lagi tampil di katalog aktif. Riwayat stok tetap disimpan.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Arsipkan'))]));
    if(yes==true&&_valid)await _write('POST','/catalog-admin/products/'+row['id'].toString()+'/archive',{'revision':row['revision']});
  }
  Future<void> _write(String method,String path,Map<String,dynamic> data)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_error=null;});
    String? message;
    try{await widget.api.checkoutRequest(method,path,origin:_origin,epoch:_epoch,data:data);}
    catch(_){message='Perubahan belum terkonfirmasi. Periksa SKU dan data terbaru sebelum mengulang.';}
    finally{if(mounted)setState(()=>_busy=false);}
    if(_valid){await _load(_page);if(message!=null&&_valid)setState(()=>_error=message);}
  }
  @override
  Widget build(BuildContext context)=>Scaffold(appBar:AppBar(title:const Text('Kelola katalog'),actions:[
    IconButton(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>MasterDataScreen(api:widget.api))),icon:const Icon(Icons.settings_suggest_outlined),tooltip:'Master data'),
    IconButton(onPressed:_busy?null:()=>_load(_page),icon:const Icon(Icons.refresh),tooltip:'Muat ulang')]),
    floatingActionButton:_create&&!_busy&&_valid?FloatingActionButton.extended(onPressed:()=>_save(null),
      icon:const Icon(Icons.add),label:const Text('Produk baru')):null,
    body:SafeArea(child:Column(children:[
      Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
        Text('Master produk',style:Theme.of(context).textTheme.headlineSmall),
        Text('$_total produk • stok dikelola melalui inventaris'),
        const SizedBox(height:12),
        TextField(controller:_search,enabled:!_busy,maxLength:80,onSubmitted:(_)=>_load(1),
          decoration:InputDecoration(labelText:'Nama, SKU, barcode',counterText:'',prefixIcon:const Icon(Icons.search),
            suffixIcon:IconButton(onPressed:_busy?null:()=>_load(1),icon:const Icon(Icons.arrow_forward)))),
      ])),
      if(_busy)const LinearProgressIndicator(),
      if(_error!=null)Padding(padding:const EdgeInsets.all(12),child:Text(_error!)),
      Expanded(child:ListView.builder(padding:const EdgeInsets.fromLTRB(12,0,12,80),itemCount:_valid?_rows.length:0,
        itemBuilder:(context,i){final row=_rows[i];return Card(child:ListTile(
          title:Text(row['name'].toString()),subtitle:Text(row['sku'].toString()+' • '+(row['is_active']==true?'Aktif':'Arsip')+
            ' • Stok '+row['stock_quantity'].toString()),trailing:Wrap(crossAxisAlignment:WrapCrossAlignment.center,children:[
            Text(_money.format(num.tryParse(row['price'].toString())??0)),
            PopupMenuButton<String>(enabled:!_busy&&(_edit||_archive),onSelected:(action){
              if(action=='edit'){_save(row);}else if(action=='modifiers'){
                Navigator.of(context).push(MaterialPageRoute(builder:(_)=>ModifierAssignmentScreen(api:widget.api,productId:row['id'] as int)));
              }else if(action=='activate'){
                _write('POST','/catalog-admin/products/'+row['id'].toString()+'/activate',{'revision':row['revision']});
              }else{_deactivate(row);}
            },itemBuilder:(_)=>[
              if(_edit)const PopupMenuItem(value:'edit',child:Text('Edit data dasar')),
              if(_edit)const PopupMenuItem(value:'modifiers',child:Text('Assignment modifier')),
              if(_edit&&row['is_active']!=true)const PopupMenuItem(value:'activate',child:Text('Aktifkan kembali')),
              if(_archive&&row['is_active']==true)const PopupMenuItem(value:'archive',child:Text('Arsipkan')),
            ]),
          ])));})),
      Row(mainAxisAlignment:MainAxisAlignment.center,children:[
        IconButton(onPressed:_busy||_page<=1?null:()=>_load(_page-1),icon:const Icon(Icons.chevron_left)),
        Text('$_page / $_last'),
        IconButton(onPressed:_busy||_page>=_last?null:()=>_load(_page+1),icon:const Icon(Icons.chevron_right)),
      ])
    ])));
}
class _Editor extends StatefulWidget{
  const _Editor({required this.row,required this.categories});
  final Map<String,dynamic>? row;
  final List<Map<String,dynamic>> categories;
  @override
  State<_Editor> createState()=>_EditorState();
}
class _EditorState extends State<_Editor>{
  late final Map<String,TextEditingController> _fields;
  int? _category;
  String? _error;
  static const labels={'name':'Nama','sku':'SKU unik','barcode':'Barcode','price':'Harga jual (Rp)','unit':'Satuan','low_stock_threshold':'Batas stok minimum'};
  @override
  void initState(){super.initState();final row=widget.row??{};
    _fields={for(final k in labels.keys)k:TextEditingController(text:k=='price'?(num.tryParse(row[k]?.toString()??'')?.toStringAsFixed(0)??''):
      (row[k]?.toString()??(k=='unit'?'pcs':k=='low_stock_threshold'?'10':'')))};
    final category=row['category_id'];if(category is int&&widget.categories.any((x)=>x['id']==category))_category=category;
  }
  @override
  void dispose(){for(final c in _fields.values)c.dispose();super.dispose();}
  void _submit(){
    final d={for(final e in _fields.entries)e.key:e.value.text.trim()};
    final price=int.tryParse(d['price']!),threshold=int.tryParse(d['low_stock_threshold']!);
    if(d['name']!.isEmpty||d['sku']!.isEmpty||d['unit']!.isEmpty||price==null||price<0||price>999999999||
      threshold==null||threshold<0||threshold>2147483647){
      setState(()=>_error='Lengkapi nama, SKU, satuan, harga, dan batas stok.');return;
    }
    Navigator.pop(context,<String,dynamic>{...d,'price':price,'low_stock_threshold':threshold,
      'barcode':d['barcode']!.isEmpty?null:d['barcode'],'category_id':_category,
      if(widget.row!=null)'revision':widget.row!['revision']});
  }
  @override
  Widget build(BuildContext context)=>AlertDialog(title:Text(widget.row==null?'Produk baru':'Edit produk'),
    content:SingleChildScrollView(child:Column(mainAxisSize:MainAxisSize.min,children:[
      const Text('Data dasar saja. Opsi, gambar, biaya dan stok tidak diubah.'),
      for(final e in _fields.entries)Padding(padding:const EdgeInsets.only(top:12),child:TextField(controller:e.value,
        keyboardType:['price','low_stock_threshold'].contains(e.key)?TextInputType.number:TextInputType.text,
        maxLength:e.key=='name'?255:e.key=='unit'?50:100,decoration:InputDecoration(labelText:labels[e.key],counterText:''))),
      DropdownButtonFormField<int>(initialValue:_category??0,decoration:const InputDecoration(labelText:'Kategori'),
        items:[const DropdownMenuItem(value:0,child:Text('Tanpa kategori')),
          for(final c in widget.categories)DropdownMenuItem(value:c['id'] as int,child:Text(c['name'].toString()))],
        onChanged:(v)=>setState(()=>_category=v==0?null:v)),
      if(_error!=null)Text(_error!),
    ])),actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Batal')),
      FilledButton(onPressed:_submit,child:const Text('Simpan'))]);
}
