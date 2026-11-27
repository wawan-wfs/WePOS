import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/operation_journal.dart';
import '../../services/sale_draft.dart';
import 'scoped_picker.dart';

/// Separate opt-in cash terminal. Uses the same durable outbox as the v1 pilot.
class ExpandedCashScreen extends StatefulWidget {
  const ExpandedCashScreen({super.key,required this.api,required this.scope,required this.draft});
  final ApiService api;
  final CheckoutScope scope;
  final SaleDraft draft;
  @override
  State<ExpandedCashScreen> createState()=>_ExpandedCashScreenState();
}
class _ExpandedCashScreenState extends State<ExpandedCashScreen>{
  final _outbox=CheckoutOutbox.instance;
  final _cash=TextEditingController();
  final _table=TextEditingController();
  final _customer=TextEditingController();
  final _money=NumberFormat.currency(locale:'id_ID',symbol:'Rp ',decimalDigits:0);
  late final int _session;
  bool _busy=false,_enabled=false,_legacyEnabled=false,_ready=false;
  String? _epoch,_message;
  int? _shift,_warehouseId;
  List<Map<String,dynamic>> _warehouses=[];
  String _type='takeaway';
  Map<String,dynamic>? _pending,_receipt,_quote;
  bool get _valid=>mounted&&widget.api.sessionEpoch==_session&&widget.api.origin==widget.scope.origin;
  bool get _sameEpoch=>_pending!=null&&_epoch!=null&&_pending!['epoch']==_epoch;
  bool get _ownTerminal=>_receipt!=null&&_receipt!['request_key']==widget.draft.requestKey;
  @override
  void initState(){super.initState();_session=widget.api.sessionEpoch;_run(_refresh);}
  @override
  void dispose(){_cash.dispose();_table.dispose();_customer.dispose();super.dispose();}
  Future<dynamic> _request(String method,String path,{Map<String,dynamic>? data}) async=>
    (await widget.api.checkoutRequest(method,path,origin:widget.scope.origin,epoch:_session,data:data)).data;
  Future<void> _run(Future<void> Function() fn)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_message=null;});
    try{await fn();}
    catch(_){if(_valid)_message=_pending==null?'Permintaan belum berhasil. Periksa data dan koneksi.':
      'Hasil transaksi belum pasti. Jangan membuat transaksi baru. Periksa bukti atau gunakan kunci sama.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _refresh()async{
    _quote=null;_enabled=false;_legacyEnabled=false;_epoch=null;_shift=null;_ready=false;_warehouses=[];
    _pending=await _outbox.pending(widget.scope);
    _receipt=await _outbox.terminal(widget.scope,widget.draft.requestKey);
    if(!_valid)return;
    _ready=true;
    final cap=await _request('GET','/checkout/capabilities') as Map;
    final shift=await _request('GET','/shift/current') as Map;
    if(!_valid)return;
    _epoch=cap['epoch'] as String?;
    _legacyEnabled=const bool.fromEnvironment('WEPOS_CHECKOUT_PILOT')&&cap['checkout_enabled']==true&&_epoch!=null;
    _enabled=const bool.fromEnvironment('WEPOS_CHECKOUT_PILOT')&&_legacyEnabled&&cap['expanded_checkout_enabled']==true;
    _shift=shift['shift']?['id'] as int?;
    if(cap['warehouse_routing_enabled']==true)_warehouses=(cap['warehouses'] as List).map((w)=>Map<String,dynamic>.from(w as Map)).toList();
    if(!_warehouses.any((w)=>w['id']==_warehouseId))_warehouseId=null;
  }
  Map<String,dynamic> _cart(){
    final raw=_customer.text.trim();
    final customer=raw.isEmpty?null:int.tryParse(raw);
    if(raw.isNotEmpty&&(customer==null||customer<=0))throw const FormatException('Invalid customer');
    return {...widget.draft.toJson(),'contract_version':2,'epoch':_epoch,'shift_id':_shift,
      if(_warehouseId!=null)'warehouse_id':_warehouseId,
      'order_type':_type,'table_number':_type=='dine_in'?_table.text.trim():null,'customer_id':customer};
  }
  String? _customerLabel;
  Future<void> _pick(String kind)async{
    final selected=await Navigator.of(context).push<Map<String,dynamic>>(MaterialPageRoute(builder:(_)=>ScopedPicker(
      api:widget.api,origin:widget.scope.origin,epoch:_session,kind:kind,title:kind=='tables'?'Pilih meja':'Pilih pelanggan')));
    if(!_valid||selected==null)return;
    setState((){_quote=null;
      if(kind=='tables'){_table.text=selected['name'].toString();}
      else{_customer.text=selected['id'].toString();_customerLabel=selected['name'].toString();}
    });
  }
  Future<void> _price()=>_run(()async{
    _quote=null;
    final data=await _request('POST','/checkout/quote',data:_cart()) as Map;
    if(_valid){final quote=Map<String,dynamic>.from(data['quote'] as Map);if(quote['warehouse_id']!=_warehouseId)throw const FormatException('Warehouse quote mismatch');_quote=quote;}
  });
  Future<void> _pay()async{
    if(_busy||!_valid||_quote==null||!_enabled||_pending!=null)return;
    final total=_quote!['total'] as int;
    final cash=int.tryParse(_cash.text)??0;
    if(cash<total||total<=0)return;
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:const Text('Konfirmasi uang fisik'),
      content:Text('Terima '+_money.format(cash)+' dan catat tagihan '+_money.format(total)+'?'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Uang diterima'))]));
    if(yes!=true||!_valid)return;
    await _run(()async{
      if(await OperationJournal.instance.pending(widget.scope)!=null)throw StateError('Selesaikan operasi tertunda.');
      final data=_cart();
      _pending=await _outbox.enqueueExpanded(widget.scope,requestKey:widget.draft.requestKey,
        epoch:_epoch!,shiftId:_shift!,items:widget.draft.items,voucherId:widget.draft.voucherId,
        customerId:data['customer_id'] as int?,orderType:_type,tableNumber:data['table_number'] as String?,
        warehouseId:data['warehouse_id'] as int?,total:total,cash:cash);
      await _send();
    });
  }
  Future<void> _send()async{
    if(!_sameEpoch||!_valid)throw StateError('Epoch mismatch');
    final p=_pending!;
    if(p['contract_version']==2?!_enabled:!_legacyEnabled)throw StateError('Checkout disabled');
    await _accept(p,await _request('POST','/checkout',data:p));
  }
  Future<void> _abandon()async{
    if(!_sameEpoch||_busy||!_valid)return;
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:const Text('Rekonsiliasi tanpa penjualan'),
      content:const Text('Pastikan kas fisik sudah direkonsiliasi. Jika transaksi sebenarnya berhasil, server mengembalikan bukti lama. Jika tidak, kunci ditutup permanen.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Periksa dan tutup'))]));
    if(yes!=true||!_valid)return;
    await _run(()async{
      final p=_pending!;
      await _accept(p,await _request('POST','/checkout/'+p['request_key'].toString()+'/abandon',
        data:{'epoch':p['epoch'],'confirm_no_sale':true}));
    });
  }
  Future<void> _lookup()=>_run(()async{
    final p=_pending!;
    await _accept(p,await _request('GET','/checkout/'+p['request_key'].toString()));
  });
  Future<void> _accept(Map<String,dynamic> p,dynamic result)async{
    final receipt=Map<String,dynamic>.from(result['receipt'] as Map);
    await _outbox.confirm(widget.scope,p,receipt);
    if(!_valid)return;
    _receipt=receipt;_pending=null;_quote=null;_cash.clear();
  }
  @override
  Widget build(BuildContext context){
    final editable=_valid&&_ready&&!_busy&&_enabled&&_shift!=null&&_pending==null&&!_ownTerminal;
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Kasir tunai • v2'),actions:[
      IconButton(onPressed:_busy?null:()=>_run(_refresh),icon:const Icon(Icons.refresh),tooltip:'Periksa server')
    ]),body:SafeArea(child:ListView(padding:const EdgeInsets.all(20),children:[
      Text('Checkout terkontrol',style:Theme.of(context).textTheme.headlineSmall),
      const Text('WePOS by WFS Project · Pilot tunai. Tidak ada settlement QRIS, kartu, atau transfer.'),
      if(_busy)const LinearProgressIndicator(),
      if(_message!=null)Text(_message!),
      if(!_enabled)const Text('Checkout diperluas belum diizinkan oleh server.'),
      if(_shift==null)const Text('Shift aktif diperlukan.'),
      if(_receipt!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(children:[
        Text(_receipt!['outcome']=='abandoned'?'Kunci ditutup tanpa penjualan':'Bukti historis '+_receipt!['order_number'].toString()),
        if(_receipt!['total']!=null)Text(_money.format(_receipt!['total'])),
        if(_ownTerminal)FilledButton(onPressed:_busy?null:()=>Navigator.pop(context,true),child:const Text('Tutup dan kosongkan draft')),
      ]))),
      if(_pending!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(children:[
        const Text('Transaksi tertunda pada akun ini'),
        SelectableText(_pending!['request_key'].toString()),
        if(_pending!['warehouse_id']!=null)Text('Gudang terikat #'+_pending!['warehouse_id'].toString()),
        if(!_sameEpoch)const Text('Epoch berbeda; hanya pencarian bukti.'),
        OutlinedButton(onPressed:_busy?null:_lookup,child:const Text('Periksa bukti')),
        FilledButton(onPressed:_busy||!_sameEpoch||(_pending!['contract_version']==2?!_enabled:!_legacyEnabled)?null:()=>_run(_send),
          child:const Text('Ulangi kunci yang sama')),
        OutlinedButton(onPressed:_busy||!_sameEpoch?null:_abandon,child:const Text('Rekonsiliasi dan tutup kunci')),
      ]))),
      if(_pending==null&&!_ownTerminal)...[
        Text('Draft: '+widget.draft.items.length.toString()+' baris'),
        if(_warehouses.isNotEmpty)Card(child:Padding(padding:const EdgeInsets.all(12),child:DropdownButtonFormField<int>(
          key:ValueKey(_warehouseId??0),initialValue:_warehouseId??0,isExpanded:true,
          decoration:const InputDecoration(labelText:'Gudang pemenuhan'),
          items:[const DropdownMenuItem(value:0,child:Text('Default produk')),
            for(final w in _warehouses)DropdownMenuItem(value:w['id'] as int,child:Text(w['name'].toString(),overflow:TextOverflow.ellipsis))],
          onChanged:editable?(v)=>setState((){_warehouseId=v==0?null:v;_quote=null;}):null))),

        DropdownButtonFormField<String>(initialValue:_type,items:const [
          DropdownMenuItem(value:'takeaway',child:Text('Takeaway')),
          DropdownMenuItem(value:'dine_in',child:Text('Dine-in')),
          DropdownMenuItem(value:'delivery',child:Text('Delivery')),
        ],onChanged:editable?(v)=>setState((){_type=v!;_quote=null;}):null),
        if(_type=='dine_in')Card(child:ListTile(title:Text(_table.text.isEmpty?'Pilih meja tersedia':_table.text),
          trailing:const Icon(Icons.chevron_right),onTap:editable?()=>_pick('tables'):null)),
        Card(child:ListTile(title:Text(_customerLabel??'Pelanggan umum / walk-in'),
          subtitle:const Text('Pilih pelanggan (opsional)'),
          onTap:editable?()=>_pick('customers'):null,
          trailing:IconButton(tooltip:'Hapus pelanggan',onPressed:editable?()=>setState((){
            _customer.clear();_customerLabel=null;_quote=null;}):null,icon:const Icon(Icons.clear)))),
        FilledButton(onPressed:editable?_price:null,child:const Text('Hitung ulang dari server')),
        if(_quote!=null)...[
          Text('Total '+_money.format(_quote!['total']),style:Theme.of(context).textTheme.headlineMedium),
          TextField(controller:_cash,enabled:editable,keyboardType:TextInputType.number,
            decoration:const InputDecoration(labelText:'Tunai diterima (Rp)')),
          FilledButton(onPressed:editable?_pay:null,child:const Text('Konfirmasi tunai')),
        ]
      ]
    ]))));
  }
}
