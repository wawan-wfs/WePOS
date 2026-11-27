import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import '../../services/api_service.dart';
import 'warehouse_registry_screen.dart';

const _labels={'locations':'Lokasi terdaftar','inbound':'PO terbuka','stock':'Rekonsiliasi stok',
  'inbound-lines':'Detail baris PO','ledger':'Rantai ledger'};
const _evidence={
  'registered':'Terdaftar','unassigned':'Belum ditetapkan','invalid':'Relasi tidak valid','inactive':'Nonaktif',
  'recorded':'Tercatat','invalid_product':'Produk tidak valid','invalid_variant':'Varian tidak valid',
  'invalid_quantity':'Kuantitas tidak valid','mode_mismatch':'Mode stok berbeda','negative':'Saldo negatif',
  'unknown_mode':'Mode tidak dikenal','negative_variant':'Varian negatif','allocation_mismatch':'Alokasi tidak cocok',
  'no_ledger':'Tidak ada bukti ledger','invalid_latest_move':'Mutasi terakhir tidak valid','ledger_mismatch':'Saldo berbeda',
  'latest_matches':'Mutasi terakhir cocok','invalid_move':'Mutasi tidak valid','invalid_variant_move':'Mutasi varian tidak valid',
  'chain_gap':'Rantai terputus','unknown_opening':'Saldo awal tidak terbukti',
};
const _fields=<String,Map<String,String>>{
 'locations':{'code':'Kode','is_active':'Aktif','is_default':'Default','open_po':'PO terbuka'},
 'inbound':{'supplier_name':'Supplier','expected_date':'Target','status':'Status','warehouse_name':'Tujuan tercatat',
  'destination':'Bukti tujuan','line_count':'Baris','remaining_units':'Sisa (valid)','invalid_lines':'Baris jumlah salah'},
 'inbound-lines':{'variant_name':'Varian','quantity':'Dipesan','received_quantity':'Tercatat masuk','remaining':'Sisa','evidence':'Pemeriksaan'},
 'stock':{'sku':'SKU','stock_mode':'Mode stok','stock_quantity':'Saldo','allocated':'Alokasi varian','ledger_balance':'Saldo ledger terakhir',
  'ledger_id':'ID bukti','evidence':'Pemeriksaan'},
 'ledger':{'created_at':'Waktu','type':'Jenis','quantity_before':'Sebelum','quantity':'Mutasi','quantity_after':'Sesudah',
  'variant_name':'Varian','variant_quantity_before':'Varian sebelum','variant_quantity_after':'Varian sesudah',
  'variant_stock_revision':'Revisi','evidence':'Pemeriksaan'},
};
class WarehouseControlScreen extends StatefulWidget{
  const WarehouseControlScreen({super.key,required this.api});
  final ApiService api;
  @override State<WarehouseControlScreen> createState()=>_WarehouseControlScreenState();
}
class _WarehouseControlScreenState extends State<WarehouseControlScreen>{
  late final Uri _origin;
  late final int _epoch;
  final _search=TextEditingController();
  List<String> _modules=[];
  List<Map<String,dynamic>> _rows=[];
  String? _kind,_error,_asOf;
  int? _id;
  int _page=1;
  bool _busy=false,_hasMore=false;
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_epoch;
  bool get _detail=>_kind=='inbound-lines'||_kind=='ledger';
  @override void initState(){super.initState();_origin=widget.api.origin!;_epoch=widget.api.sessionEpoch;_start();}
  @override void dispose(){_search.dispose();super.dispose();}
  Future<dynamic> _get(String suffix,{Map<String,dynamic>? query})async=>
    (await widget.api.checkoutRequest('GET','/warehouse-control'+suffix,origin:_origin,epoch:_epoch,queryParams:query)).data;
  Future<void> _run(Future<void> Function() action)async{
    if(!_valid||_busy)return;
    setState((){_busy=true;_error=null;_rows=[];_hasMore=false;_asOf=null;});
    try{await action();}
    on DioException catch(e){if(_valid){
      if(e.response?.statusCode==401||e.response?.statusCode==403){_modules=[];_kind=null;}
      _error=switch(e.response?.statusCode){401||403=>'Akses tidak tersedia.',409=>'Skema belum mendukung laporan ini.',404=>'Catatan tidak tersedia.',_=>'Data tidak dapat dimuat.'};
    }}
    catch(_){if(_valid)_error='Data tidak dapat dimuat.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _start()=>_run(()async{
    final data=await _get('') as Map;
    if(!_valid)return;
    _modules=(data['modules'] as List).cast<String>().where((m)=>['locations','inbound','stock'].contains(m)).toList();
    _kind=_modules.isEmpty?null:_modules.first;_id=null;await _fetch(1);
  });
  Future<void> _fetch(int page)async{
    if(_kind==null)return;
    final data=await _get('/'+_kind!,query:{'page':page,if(_detail)'id':_id else 'q':_search.text.trim()}) as Map;
    if(!_valid)return;
    if(data['read_only']!=true||data['location_balances_available']!=false||data['module']!=_kind)throw const FormatException('Unexpected report');
    _rows=(data['rows'] as List).map((v)=>Map<String,dynamic>.from(v as Map)).toList();
    _page=data['page'] as int;_hasMore=data['has_more']==true;_asOf=data['as_of']?.toString();
  }
  Future<void> _open(String kind,{int? id})=>_run(()async{
    _kind=kind;_id=id;_search.clear();await _fetch(1);
  });
  String _text(String key,Object? v){
    if(v==null)return '—';
    if(key=='evidence'||key=='destination')return _evidence[v.toString()]??v.toString();
    if(key=='is_active'||key=='is_default')return v==true||v==1||v=='1'?'Ya':'Tidak';
    return v.toString();
  }
  String _title(Map<String,dynamic> row)=>switch(_kind){
    'inbound'=>row['po_number'].toString(),
    'inbound-lines'=>row['product_name']?.toString()??'Produk #'+row['product_id'].toString(),
    'ledger'=>'Ledger #'+row['id'].toString(),
    _=>row['name'].toString(),
  };
  @override Widget build(BuildContext context){
    final color=Theme.of(context).colorScheme;
    final label=_labels[_kind]??'Warehouse';
    return PopScope(canPop:!_busy,child:Scaffold(
      appBar:AppBar(title:const Text('Kendali warehouse'),actions:[
        if(_modules.contains('inbound'))IconButton(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>WarehouseRegistryScreen(api:widget.api))),icon:const Icon(Icons.edit_location_alt_outlined),tooltip:'Registry lokasi'),
        IconButton(onPressed:_busy?null:_start,icon:const Icon(Icons.refresh),tooltip:'Muat ulang modul')]),
      body:SafeArea(child:Column(children:[
        Padding(padding:const EdgeInsets.all(16),child:Container(
          width:double.infinity,padding:const EdgeInsets.all(16),
          decoration:BoxDecoration(color:color.secondaryContainer,borderRadius:BorderRadius.circular(20)),
          child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(label,style:Theme.of(context).textTheme.titleLarge?.copyWith(color:color.onSecondaryContainer)),
            const SizedBox(height:8),
            Text('Hanya baca. Lokasi adalah metadata; saldo tetap agregat toko, bukan saldo per gudang.',
              style:TextStyle(color:color.onSecondaryContainer)),
            if(_asOf!=null)Text('Snapshot '+_asOf!,style:Theme.of(context).textTheme.bodySmall),
          ]))),
        if(_detail)TextButton.icon(onPressed:_busy?null:()=>_open(_kind=='ledger'?'stock':'inbound'),
          icon:const Icon(Icons.arrow_back),label:const Text('Kembali ke daftar'))
        else Padding(padding:const EdgeInsets.symmetric(horizontal:12),child:Wrap(spacing:8,children:[
          for(final module in _modules)ChoiceChip(label:Text(_labels[module]!),selected:_kind==module,
            onSelected:_busy?null:(_)=>_open(module)),
        ])),
        if(!_detail&&_kind!=null)Padding(padding:const EdgeInsets.all(12),child:TextField(controller:_search,
          enabled:!_busy,maxLength:80,onSubmitted:(_)=>_run(()=>_fetch(1)),
          decoration:InputDecoration(labelText:_kind=='inbound'?'Nomor PO / supplier':'Nama / kode',counterText:'',
            prefixIcon:const Icon(Icons.search),suffixIcon:IconButton(onPressed:_busy?null:()=>_run(()=>_fetch(1)),icon:const Icon(Icons.arrow_forward))))),
        if(_busy)const LinearProgressIndicator(),
        if(_error!=null)Padding(padding:const EdgeInsets.all(12),child:Text(_error!)),
        Expanded(child:!_busy&&_rows.isEmpty?const Center(child:Text('Tidak ada catatan pada tampilan ini.')):
          ListView.builder(padding:const EdgeInsets.symmetric(horizontal:12),itemCount:_valid?_rows.length:0,
            itemBuilder:(ctx,i){final row=_rows[i];return Card(child:Padding(padding:const EdgeInsets.all(14),child:Column(
              crossAxisAlignment:CrossAxisAlignment.start,children:[
                Text(_title(row),style:Theme.of(context).textTheme.titleMedium),
                const SizedBox(height:10),
                for(final f in (_fields[_kind]??{}).entries)Padding(padding:const EdgeInsets.symmetric(vertical:3),child:Row(
                  crossAxisAlignment:CrossAxisAlignment.start,children:[
                    Expanded(child:Text(f.value,style:Theme.of(context).textTheme.bodySmall)),
                    Expanded(child:Text(_text(f.key,row[f.key]),textAlign:TextAlign.end)),
                  ])),
                if(_kind=='stock'||_kind=='inbound')Align(alignment:Alignment.centerRight,child:OutlinedButton.icon(
                  onPressed:_busy?null:()=>_open(_kind=='stock'?'ledger':'inbound-lines',id:int.parse(row['id'].toString())),
                  icon:const Icon(Icons.chevron_right),label:const Text('Periksa detail'))),
              ])));})),
        Row(mainAxisAlignment:MainAxisAlignment.center,children:[
          IconButton(onPressed:_busy||_page<=1?null:()=>_run(()=>_fetch(_page-1)),icon:const Icon(Icons.chevron_left),tooltip:'Sebelumnya'),
          Text('Halaman $_page'),
          IconButton(onPressed:_busy||!_hasMore||_page>=1000?null:()=>_run(()=>_fetch(_page+1)),icon:const Icon(Icons.chevron_right),tooltip:'Berikutnya'),
        ]),
      ]))));
  }
}
