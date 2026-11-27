import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../models/user.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import 'sale_planner_screen.dart';
import 'operations_actions_screen.dart';
import 'receipt_copy_screen.dart';
import 'recovery_center_screen.dart';
import 'warehouse_control_screen.dart';
import 'printer_diagnostics_screen.dart';
import '../catalog/master_data_screen.dart';

const workspaceTitles = <String,String>{
  'orders':'Order','refunds':'Refund','shifts':'Shift','inventory':'Persediaan',
  'movements':'Mutasi stok','suppliers':'Supplier','purchases':'Pembelian',
  'tables':'Meja','vouchers':'Voucher','customers':'Pelanggan',
};

class WorkspaceScreen extends StatefulWidget {
  const WorkspaceScreen({super.key,required this.api,required this.user});
  final ApiService api;
  final User user;
  @override
  State<WorkspaceScreen> createState()=>_WorkspaceScreenState();
}
class _WorkspaceScreenState extends State<WorkspaceScreen> {
  late final Uri _origin;
  late final int _epoch;
  final _search=TextEditingController();
  List<String> _modules=[];
  String? _module,_error;
  Map<String,dynamic>? _result;
  bool _busy=false,_canPlan=false,_canDiscount=false;
  int _page=1;

  @override
  void initState(){
    super.initState();
    _origin=widget.api.origin!;
    _epoch=widget.api.sessionEpoch;
    _start();
  }
  @override
  void dispose(){_search.dispose();super.dispose();}
  bool get _valid=>mounted && widget.api.sessionEpoch==_epoch && widget.api.origin==_origin;
  Future<dynamic> _get(String path,{Map<String,dynamic>? query}) async =>
    (await widget.api.checkoutRequest('GET',path,origin:_origin,epoch:_epoch,queryParams:query)).data;
  Future<void> _start() async {
    if(_busy)return;
    setState((){_busy=true;_error=null;_result=null;_modules=[];_canPlan=false;_canDiscount=false;});
    try{
      final data=await _get('/workspace') as Map;
      if(!_valid)return;
      _modules=(data['modules'] as List).cast<String>().where(workspaceTitles.containsKey).toList();
      _canPlan=data['can_plan']==true;
      _canDiscount=data['can_discount']==true;
      _module=_modules.contains(_module)?_module:(_modules.isEmpty?null:_modules.first);
      await _fetch(1);
    }catch(_){if(_valid)_error='Workspace tidak tersedia. Periksa koneksi dan izin.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _fetch(int page) async {
    if(_module==null)return;
    final data=await _get('/workspace/'+_module!,query:{'page':page,'q':_search.text.trim()});
    if(!_valid)return;
    _result=Map<String,dynamic>.from(data as Map);
    _page=page;
  }
  Future<void> _load(int page) async {
    if(_busy)return;
    setState((){_busy=true;_error=null;_result=null;});
    try{await _fetch(page);}
    catch(_){if(_valid)_error='Catatan belum dapat dimuat.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  String _value(Object? value){
    if(value==null)return '—';
    if(['orders','refunds','shifts','purchases'].contains(_module)){
      final parsed=num.tryParse(value.toString());
      if(parsed==null||!parsed.isFinite)return 'Tidak valid';
      return NumberFormat.simpleCurrency(name:_result?['currency'] as String? ?? 'IDR',locale:'id_ID').format(parsed);
    }
    return value.toString();
  }
  Future<void> _detail(int id) async {
    if(_busy)return;
    setState(()=>_busy=true);
    try{
      final data=await _get('/workspace/orders/'+id.toString()) as Map;
      if(!_valid)return;
      await showModalBottomSheet<void>(context:context,isScrollControlled:true,builder:(ctx)=>
        SafeArea(child:FractionallySizedBox(heightFactor:.85,child:ListView(padding:const EdgeInsets.all(24),children:[
          Text(data['number'].toString(),style:Theme.of(ctx).textTheme.headlineSmall),
          Text('Status: '+data['status'].toString()+' • '+data['payment_status'].toString()),
          const Divider(),
          for(final i in data['items'] as List) ...[
            ListTile(title:Text(i['name'].toString()+' × '+i['quantity'].toString()),trailing:Text(_value(i['subtotal']))),
            for(final m in i['modifiers'] as List) Padding(padding:const EdgeInsets.only(left:24),
              child:Text(m['name'].toString()+' • '+_value(m['price']))),
          ],
          const Divider(),
          Text('Total '+_value(data['total']),style:Theme.of(ctx).textTheme.titleLarge),
          Text('Diskon '+_value(data['discount'])+' • Pajak '+_value(data['tax'])),
          const SizedBox(height:16),
          Text('Pembayaran tercatat',style:Theme.of(ctx).textTheme.titleMedium),
          for(final p in data['payments'] as List) ListTile(title:Text(p['method'].toString()),trailing:Text(_value(p['amount']))),
          Text('Refund tercatat',style:Theme.of(ctx).textTheme.titleMedium),
          if((data['refunds'] as List).isEmpty)const Text('Tidak ada refund.'),
          for(final r in data['refunds'] as List)ListTile(title:Text(r['status'].toString()),trailing:Text(_value(r['amount']))),
          const Text('Catatan internal bukan bukti settlement penyedia pembayaran.'),
          OutlinedButton.icon(onPressed:()=>Navigator.of(ctx).push(MaterialPageRoute(builder:(_)=>ReceiptCopyScreen(api:widget.api,origin:_origin,epoch:_epoch,orderId:id))),icon:const Icon(Icons.print_outlined),label:const Text('Pratinjau struk dan printer')),
        ]))));
    }catch(_){if(_valid)ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content:Text('Detail order tidak tersedia.')));}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override
  Widget build(BuildContext context){
    final result=_valid?_result:null;
    final colors=Theme.of(context).colorScheme;
    return Scaffold(appBar:AppBar(title:const Text('Workspace'),actions:[
      IconButton(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>MasterDataScreen(api:widget.api))),icon:const Icon(Icons.settings_suggest_outlined),tooltip:'Master data'),
      IconButton(onPressed:_busy?null:_start,icon:const Icon(Icons.refresh),tooltip:'Muat ulang')
    ]),body:SafeArea(child:ListView(padding:const EdgeInsets.all(16),children:[
      Container(padding:const EdgeInsets.all(20),decoration:BoxDecoration(color:colors.primaryContainer,
        borderRadius:BorderRadius.circular(22)),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text(widget.user.storeName??'WePOS',style:Theme.of(context).textTheme.headlineSmall?.copyWith(color:colors.onPrimaryContainer)),
          Text('Pusat operasional • '+widget.user.name,style:TextStyle(color:colors.onPrimaryContainer)),
          const SizedBox(height:12),
          OutlinedButton.icon(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>RecoveryCenterScreen(api:widget.api,scope:CheckoutScope(_origin,widget.user.storeId,widget.user.id)))),icon:const Icon(Icons.receipt_long_outlined),label:const Text('Pusat recovery')),
          if(_modules.contains('inventory'))OutlinedButton.icon(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>WarehouseControlScreen(api:widget.api))),icon:const Icon(Icons.warehouse_outlined),label:const Text('Kendali warehouse')),
          OutlinedButton.icon(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>const PrinterDiagnosticsScreen())),icon:const Icon(Icons.print_outlined),label:const Text('Diagnostik printer')),
          if(const bool.fromEnvironment('WEPOS_CHECKOUT_PILOT'))
            OutlinedButton.icon(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(
              builder:(_)=>OperationsActionsScreen(api:widget.api,scope:CheckoutScope(_origin,widget.user.storeId,widget.user.id)))),
              icon:const Icon(Icons.rule_folder_outlined),label:const Text('Operasi pilot')),
          if(_canPlan)FilledButton.icon(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(
            builder:(_)=>SalePlannerScreen(api:widget.api,user:widget.user,canDiscount:_canDiscount))),
            icon:const Icon(Icons.shopping_bag_outlined),label:const Text('Susun draft penjualan')),
        ])),
      const SizedBox(height:16),
      if(_busy)const LinearProgressIndicator(),
      if(_error!=null)ListTile(title:Text(_error!),trailing:TextButton(onPressed:_start,child:const Text('Ulangi'))),
      Wrap(spacing:8,runSpacing:8,children:_modules.map((m)=>ChoiceChip(label:Text(workspaceTitles[m]!),
        selected:_module==m,onSelected:_busy?null:(_){_search.clear();_module=m;_load(1);})).toList()),
      if(_module!=null)...[
        const SizedBox(height:16),
        TextField(controller:_search,enabled:!_busy,maxLength:80,onSubmitted:(_)=>_load(1),
          decoration:InputDecoration(labelText:_module=='shifts'?'open / closed':'Cari catatan',
            prefixIcon:const Icon(Icons.search),counterText:'',
            suffixIcon:IconButton(onPressed:_busy?null:()=>_load(1),icon:const Icon(Icons.arrow_forward)))),
      ],
      if(result!=null)...[
        Text(result['meta']['total'].toString()+' catatan • Data server',style:Theme.of(context).textTheme.labelLarge),
        if((result['data'] as List).isEmpty)const Padding(padding:EdgeInsets.all(24),child:Text('Tidak ada catatan.')),
        for(final row in result['data'] as List)Card(child:ListTile(
          onTap:_busy||!['orders','refunds'].contains(_module)?null:()=>_detail(row['id'] as int),
          title:Text(row['title'].toString()),
          subtitle:Text([row['status'],row['subtitle'],row['detail']].where((v)=>v!=null).join(' • ')),
          trailing:Text(_value(row['value'])))),
        Row(mainAxisAlignment:MainAxisAlignment.spaceBetween,children:[
          IconButton(onPressed:_busy||_page<=1?null:()=>_load(_page-1),icon:const Icon(Icons.chevron_left),tooltip:'Sebelumnya'),
          Text(_page.toString()+' / '+result['meta']['last_page'].toString()),
          IconButton(onPressed:_busy||_page>=result['meta']['last_page']?null:()=>_load(_page+1),icon:const Icon(Icons.chevron_right),tooltip:'Berikutnya'),
        ]),
      ],
    ])));
  }
}
