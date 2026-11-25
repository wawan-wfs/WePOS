import 'package:flutter/material.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/operation_journal.dart';

/// Explicit online operator tools. A failed response is never an instruction to repeat cash handling.
class OperationsActionsScreen extends StatefulWidget {
  const OperationsActionsScreen({super.key,required this.api,required this.scope});
  final ApiService api;
  final CheckoutScope scope;
  @override
  State<OperationsActionsScreen> createState()=>_OperationsActionsScreenState();
}
class _OperationsActionsScreenState extends State<OperationsActionsScreen>{
  late final Uri _origin;
  late final int _session;
  final _id=TextEditingController(),_amount=TextEditingController(),_expected=TextEditingController(),_reason=TextEditingController();
  Map<String,dynamic> _caps={};
  String? _action,_message;
  bool _busy=false,_uncertain=false;
  Map<String,dynamic>? _result,_pending;
  final _journal=OperationJournal.instance;
  static const _operations={'open':'shift_open','close':'shift_close','refund':'cash_refund','stock':'stock_count','receive':'purchase_receive','purchase':'purchase_create'};
  final _stock=<Map<String,int>>[];
  final _purchase=<Map<String,int>>[];
  final _supplier=TextEditingController(),_date=TextEditingController(),_cost=TextEditingController();
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_session;
  @override
  void initState(){super.initState();_origin=widget.api.origin!;_session=widget.api.sessionEpoch;_refresh();}
  @override
  void dispose(){for(final c in [_id,_amount,_expected,_reason,_supplier,_date,_cost])c.dispose();super.dispose();}
  Future<dynamic> _request(String method,String path,{Map<String,dynamic>? data})async=>
    (await widget.api.checkoutRequest(method,path,origin:_origin,epoch:_session,data:data)).data;
  List<String> get _actions=>[
    if(_caps['shift']==true)...['open','close'],
    if(_caps['refund_cash']==true)'refund',
    if(_caps['stock_count']==true)'stock',
    if(_caps['receive_purchase']==true)...['purchase','receive'],
  ];
  static const _labels={'open':'Buka shift','close':'Tutup shift','refund':'Catat refund tunai',
    'stock':'Stock opname','receive':'Terima purchase order','purchase':'Buat purchase order'};
  Future<void> _refresh()async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_caps={};_message=null;});
    try{
      _pending=await _journal.pending(widget.scope);
      _uncertain=_pending!=null;
      final data=await _request('GET','/operations/capabilities');
      if(!_valid)return;
      _caps=Map<String,dynamic>.from(data as Map);
      _action=_actions.contains(_action)?_action:(_actions.isEmpty?null:_actions.first);
    }catch(_){if(_valid)_message='Izin dan koneksi belum dapat diverifikasi.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  int _number(TextEditingController c,{int min=0,int max=100000000000}){
    final n=int.tryParse(c.text.trim());
    if(n==null||n<min||n>max)throw const FormatException('Nominal atau ID tidak valid.');
    return n;
  }
  void _addStock(){
    try{
      final id=_number(_id,min:1),expected=_number(_expected,max:2147483647),actual=_number(_amount,max:2147483647);
      if(_stock.length>=100||_stock.any((x)=>x['product_id']==id))throw const FormatException('ID produk ganda atau batas baris.');
      setState((){_stock.add({'product_id':id,'expected_stock':expected,'actual_stock':actual});_id.clear();_expected.clear();_amount.clear();_message=null;});
    }on FormatException catch(e){setState(()=>_message=e.message);}
  }
  void _addPurchase(){
    try{
      final product=_number(_id,min:1),qty=_number(_amount,min:1,max:1000000),price=_number(_cost,max:999999999);
      if(_purchase.length>=100||_purchase.any((x)=>x['product_id']==product))throw const FormatException('Produk ganda atau batas baris.');
      setState((){_purchase.add({'product_id':product,'quantity':qty,'unit_price':price});
        _id.clear();_amount.clear();_cost.clear();_message=null;});
    }on FormatException catch(e){setState(()=>_message=e.message);}
  }
  Future<void> _submit()async{
    if(!_valid||_busy||_uncertain||!_actions.contains(_action))return;
    final action=_action!;
    final epoch=_caps['epoch'];
    if(epoch is! String)return;
    String path;
    Map<String,dynamic> data={'epoch':epoch};
    try{
      switch(action){
        case 'open':
          path='/operations/shift/open';data['opening_cash']=_number(_amount);break;
        case 'close':
          path='/operations/shift/close';data['shift_id']=_number(_id,min:1);
          data['closing_cash']=_number(_amount);data['notes']=_reason.text.trim();break;
        case 'refund':
          path='/operations/orders/'+_number(_id,min:1).toString()+'/cash-refund';
          data['amount']=_number(_amount,min:1);data['reason']=_reason.text.trim();
          data['confirm_cash_returned']=true;break;
        case 'stock':
          if(_stock.isEmpty)throw const FormatException('Tambahkan baris opname.');
          path='/operations/stock/count';data['items']=_stock.map((x)=>Map<String,int>.of(x)).toList();
          data['reason']=_reason.text.trim();break;
        case 'purchase':
          if(_purchase.isEmpty||_date.text.trim().isEmpty)throw const FormatException('Lengkapi tanggal dan isi PO.');
          path='/operations/purchases';data['supplier_id']=_number(_supplier,min:1);data['expected_date']=_date.text.trim();
          data['items']=_purchase.map((x)=>Map<String,int>.of(x)).toList();data['notes']=_reason.text.trim();break;
        case 'receive':
          path='/operations/purchases/'+_number(_id,min:1).toString()+'/receive';
          data['confirm_received']=true;break;
        default:return;
      }
      if(['refund','stock'].contains(action)&&_reason.text.trim().isEmpty)throw const FormatException('Alasan wajib diisi.');
    }on FormatException catch(e){setState(()=>_message=e.message);return;}
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:Text(_labels[action]!),
      content:Text(action=='refund'?'Catat hanya jika uang fisik sudah dikembalikan tepat satu kali. Jangan mengulang pengembalian jika respons hilang.':
        'Konfirmasi data fisik dan catatan terbaru sebelum memproses operasi ini.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Konfirmasi'))]));
    if(yes!=true||!_valid)return;
    setState((){_busy=true;_message=null;_result=null;});
    try{
      if(await CheckoutOutbox.instance.pending(widget.scope)!=null){
        _message='Selesaikan checkout tertunda sebelum operasi baru.';return;
      }
      _pending=await _journal.enqueue(widget.scope,_operations[action]!,epoch);
      _uncertain=true;
      if(!_valid)return;
      data['request_key']=_pending!['request_key'];
      final raw=await _request('POST',path,data:data);
      if(!_valid)return;
      await _accept(raw['receipt'] as Map);
      if(!_valid)return;
      _clearForm();
      _message='Server mengonfirmasi perubahan. Periksa catatan operasional.';
    }catch(_){
      if(_valid){_uncertain=true;_message='Hasil tidak terkonfirmasi. Jangan ulangi kas atau perubahan stok. Periksa bukti operasi.';}
    }finally{if(mounted)setState(()=>_busy=false);}
  }
  void _clearForm(){for(final c in [_id,_amount,_expected,_reason,_supplier,_date,_cost])c.clear();_stock.clear();_purchase.clear();}
  Future<void> _accept(Map receipt)async{
    final p=_pending!;
    await _journal.confirm(widget.scope,p,receipt);
    if(!_valid)return;
    _result=Map<String,dynamic>.from(receipt);
    _pending=null;_uncertain=false;_clearForm();
  }
  Future<void> _recover({bool abandon=false})async{
    if(_pending==null||_busy||!_valid)return;
    if(abandon){
      if(_pending!['epoch']!=_caps['epoch'])return;
      final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
        title:const Text('Tutup kunci operasi?'),
        content:const Text('Rekonsiliasi kas, stok dan catatan fisik dahulu. Jika operasi telah tercatat, bukti lama dikembalikan. Jika belum, kunci ditutup.'),
        actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
          FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Sudah direkonsiliasi'))]));
      if(yes!=true||!_valid)return;
    }
    setState((){_busy=true;_message=null;});
    try{
      final path='/operations/receipts/'+_pending!['request_key'].toString();
      final raw=abandon?await _request('POST',path+'/abandon',
        data:{'epoch':_pending!['epoch'],'confirm_no_action':true}):await _request('GET',path);
      if(!_valid)return;
      await _accept(raw as Map);
      _message='Hasil terminal terkonfirmasi; periksa ledger dan kondisi fisik.';
    }catch(_){if(_valid)_message='Hasil belum dapat dikonfirmasi. Jangan ulangi tindakan fisik.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override
  Widget build(BuildContext context){
    final allowed=_valid&&!_busy&&!_uncertain&&_actions.contains(_action);
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Operasi pilot'),actions:[
      IconButton(onPressed:_busy?null:_refresh,icon:const Icon(Icons.refresh),tooltip:'Periksa izin')
    ]),body:SafeArea(child:ListView(padding:const EdgeInsets.all(20),children:[
      Text('Pusat tindakan',style:Theme.of(context).textTheme.headlineSmall),
      const Text('Online saja. Semua tindakan dibatasi izin server. Tidak ada penyelesaian pembayaran non-tunai.'),
      if(_busy)const LinearProgressIndicator(),
      if(_message!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Text(_message!))),
      if(_uncertain)const Text('Tindakan baru dikunci sampai hasil sebelumnya diperiksa.'),
      if(_pending!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(children:[
        Text('Operasi tertunda: '+_pending!['operation'].toString()),
        SelectableText(_pending!['request_key'].toString()),
        OutlinedButton(onPressed:_busy?null:()=>_recover(),child:const Text('Periksa bukti server')),
        OutlinedButton(onPressed:_busy||_pending!['epoch']!=_caps['epoch']?null:()=>_recover(abandon:true),
          child:const Text('Rekonsiliasi dan tutup kunci')),
      ]))),
      if(_actions.isEmpty)const Text('Tidak ada tindakan yang diaktifkan untuk akun ini.'),
      if(_actions.isNotEmpty)DropdownButtonFormField<String>(key:ValueKey(_action),initialValue:_action,
        decoration:const InputDecoration(labelText:'Tindakan'),
        items:_actions.map((a)=>DropdownMenuItem(value:a,child:Text(_labels[a]!))).toList(),
        onChanged:allowed?(v)=>setState((){_action=v;_result=null;_clearForm();}):null),
      if(['close','refund','stock','receive'].contains(_action))TextField(controller:_id,enabled:allowed,
        keyboardType:TextInputType.number,decoration:InputDecoration(labelText:_action=='stock'?'ID produk':_action=='close'?'ID shift':_action=='receive'?'ID purchase order':'ID order')),
      if(_action=='stock')TextField(controller:_expected,enabled:allowed,keyboardType:TextInputType.number,
        decoration:const InputDecoration(labelText:'Stok sistem saat dihitung')),
      if(['open','close','refund','stock'].contains(_action))TextField(controller:_amount,enabled:allowed,
        keyboardType:TextInputType.number,decoration:InputDecoration(labelText:_action=='stock'?'Stok fisik aktual':'Nominal tunai Rp')),
      if(_action=='stock')...[
        OutlinedButton(onPressed:allowed?_addStock:null,child:const Text('Tambahkan baris')),
        for(var i=0;i<_stock.length;i++)ListTile(title:Text('Produk #'+_stock[i]['product_id'].toString()),
          subtitle:Text(_stock[i]['expected_stock'].toString()+' → '+_stock[i]['actual_stock'].toString()),
          trailing:IconButton(onPressed:allowed?()=>setState(()=>_stock.removeAt(i)):null,icon:const Icon(Icons.delete_outline))),
      ],
      if(_action=='purchase')...[
        TextField(controller:_supplier,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'ID supplier aktif')),
        TextField(controller:_date,enabled:allowed,decoration:const InputDecoration(labelText:'Target YYYY-MM-DD')),
        TextField(controller:_id,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'ID produk')),
        TextField(controller:_amount,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'Kuantitas')),
        TextField(controller:_cost,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'Harga satuan Rp')),
        OutlinedButton(onPressed:allowed?_addPurchase:null,child:const Text('Tambahkan baris PO')),
        for(var i=0;i<_purchase.length;i++)ListTile(title:Text('Produk #'+_purchase[i]['product_id'].toString()),
          subtitle:Text(_purchase[i]['quantity'].toString()+' × Rp '+_purchase[i]['unit_price'].toString()),
          trailing:IconButton(onPressed:allowed?()=>setState(()=>_purchase.removeAt(i)):null,icon:const Icon(Icons.delete_outline))),
        Text('Total perkiraan Rp '+_purchase.fold<int>(0,(s,p)=>s+p['quantity']!*p['unit_price']!).toString()),
      ],
      if(['close','refund','stock','purchase'].contains(_action))TextField(controller:_reason,enabled:allowed,maxLength:255,
        decoration:const InputDecoration(labelText:'Alasan / catatan')),
      if(_actions.isNotEmpty)FilledButton(onPressed:allowed?_submit:null,child:const Text('Tinjau dan konfirmasi')),
      if(_result!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,
        children:[const Text('Konfirmasi server'),for(final entry in _result!.entries)SelectableText(entry.key+': '+entry.value.toString())]))),
    ]))));
  }
}
