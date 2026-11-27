import 'package:flutter/material.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/operation_journal.dart';
import 'scoped_picker.dart';
import 'journal_recovery_screen.dart';
import 'print_recovery_screen.dart';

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
  static const _operations={'open':'shift_open','close':'shift_close','refund':'cash_refund','stock':'stock_count','receive':'purchase_receive','partialReceive':'purchase_partial_receive','returnDraft':'supplier_return_draft','returnApprove':'supplier_return_approve','returnCancel':'supplier_return_decision','returnReject':'supplier_return_decision','warehouseActivate':'warehouse_activate','warehouseOpening':'warehouse_opening','warehouseTransfer':'warehouse_transfer','purchase':'purchase_create','variantActivate':'variant_activate','variantCount':'variant_count','variantOpening':'variant_opening'};
  Map<String,dynamic>? _selectedVariant,_purchaseVariant,_opening;
  final _allocation=<int,TextEditingController>{};
  final _warehouseVariantAllocation=<String,TextEditingController>{};
  final _receiptInputs=<int,TextEditingController>{};
  Map<String,dynamic>? _receiptPlan,_warehousePlan;
  int? _warehouseFrom,_warehouseTo,_warehouseVariant,_receiptWarehouse;
  Map<String,dynamic>? _returnDetail;
  final _stock=<Map<String,int>>[];
  final _purchase=<Map<String,int>>[];
  final _supplier=TextEditingController(),_date=TextEditingController(),_cost=TextEditingController();
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_session;
  @override
  void initState(){super.initState();_origin=widget.api.origin!;_session=widget.api.sessionEpoch;_refresh();}
  @override
  void dispose(){for(final c in [_id,_amount,_expected,_reason,_supplier,_date,_cost,..._allocation.values,..._warehouseVariantAllocation.values,..._receiptInputs.values])c.dispose();super.dispose();}
  Future<dynamic> _request(String method,String path,{Map<String,dynamic>? data,Map<String,dynamic>? query})async=>
    (await widget.api.checkoutRequest(method,path,origin:_origin,epoch:_session,data:data,queryParams:query)).data;
  List<String> get _actions=>[
    if(_caps['shift']==true)...['open','close'],
    if(_caps['refund_cash']==true)'refund',
    if(_caps['stock_count']==true)'stock',
    if(_caps['variant_stock']==true)...['variantActivate','variantCount'],
    if(_caps['variant_opening']==true)'variantOpening',
    if(_caps['receive_purchase']==true)...['purchase','receive'],
    if(_caps['partial_receive']==true)'partialReceive',
    if(_caps['supplier_return']==true)...['returnDraft','returnCancel'],
    if(_caps['supplier_return_approve']==true)...['returnApprove','returnReject'],
    if(_caps['warehouse_stock']==true)...['warehouseActivate','warehouseTransfer'],
    if(_caps['warehouse_opening']==true)'warehouseOpening',
  ];
  static const _labels={'open':'Buka shift','close':'Tutup shift','refund':'Catat refund tunai',
    'stock':'Stock opname','receive':'Terima purchase order penuh','partialReceive':'Penerimaan PO per baris','returnDraft':'Ajukan retur supplier','returnApprove':'Konfirmasi retur fisik','returnCancel':'Batalkan pengajuan retur','returnReject':'Tolak retur supplier','warehouseActivate':'Aktivasi stok lokasi','warehouseOpening':'Alokasi saldo gudang lama','warehouseTransfer':'Transfer antar-gudang','purchase':'Buat purchase order','variantActivate':'Aktifkan stok varian','variantCount':'Opname varian','variantOpening':'Alokasi stok lama'};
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
      final variant=_purchaseVariant?['id'] as int?;
      if(_purchase.length>=100||_purchase.any((x)=>x['product_id']==product&&x['variant_id']==variant))throw const FormatException('Produk/varian ganda atau batas baris.');
      setState((){_purchase.add({'product_id':product,if(variant!=null)'variant_id':variant,'quantity':qty,'unit_price':price});
        _id.clear();_amount.clear();_cost.clear();_purchaseVariant=null;_message=null;});
    }on FormatException catch(e){setState(()=>_message=e.message);}
  }
  Future<void> _pick(String kind,TextEditingController target)async{
    final row=await Navigator.of(context).push<Map<String,dynamic>>(MaterialPageRoute(builder:(_)=>ScopedPicker(
      api:widget.api,origin:_origin,epoch:_session,kind:kind,title:'Pilih data server',prefix:'/operations/selection/')));
    if(!_valid||row==null)return;
    setState((){
      target.text=row['id'].toString();
      if(_action=='variantOpening')_clearOpening();
      if(_action=='partialReceive')_clearReceiptPlan();
      if(_action=='warehouseActivate'||_action=='warehouseTransfer'||_action=='warehouseOpening')_clearWarehouse();
      if(kind=='products')_expected.text=row['stock'].toString();
      if(kind=='refunds')_amount.text=(num.tryParse(row['amount'].toString())?.toStringAsFixed(0)??'');
      if(kind=='variants'){_selectedVariant=row;_amount.text=row['stock'].toString();}
      if(kind=='purchase-products'){_purchaseVariant=null;_cost.clear();}
      if(kind=='purchase-variants'){_purchaseVariant=row;target.text=row['product_id'].toString();_cost.clear();}
    });
  }
  void _clearOpening(){for(final c in _allocation.values)c.dispose();_allocation.clear();_opening=null;}
  Future<void> _previewOpening()async{
    if(!_valid||_busy)return;
    final id=int.tryParse(_id.text);if(id==null)return;
    setState((){_busy=true;_clearOpening();_message=null;});
    try{
      final raw=await _request('GET','/operations/stock/variant/'+id.toString()+'/opening') as Map;
      if(!_valid)return;
      _opening=Map<String,dynamic>.from(raw);
      for(final v in raw['variants'] as List){_allocation[v['id'] as int]=TextEditingController(text:'0');}
    }catch(_){if(_valid)_message='Produk tidak memenuhi syarat alokasi awal atau ledger perlu diperiksa.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  void _clearReceiptPlan(){
    for(final c in _receiptInputs.values)c.dispose();
    _receiptInputs.clear();_receiptPlan=null;_receiptWarehouse=null;_returnDetail=null;
  }
  Future<void> _pickReturn()async{
    if(!_valid||_busy||_uncertain)return;
    final draft=_action=='returnDraft';
    final selected=await showModalBottomSheet<Map<String,dynamic>>(context:context,isScrollControlled:true,
      builder:(ctx)=>_ReturnEvidencePicker(fetch:(before)async=>await _request('GET','/operations/supplier-returns',
        query:{'kind':draft?'receipts':'returns',if(before!=null)'before':before}) as Map));
    if(!_valid||selected==null)return;
    setState((){_busy=true;_clearReceiptPlan();_id.text=selected['id'].toString();_message=null;});
    try{
      final path='/operations/supplier-returns/'+(draft?'receipt/':'')+_id.text;
      final raw=await _request('GET',path) as Map;
      if(!_valid)return;
      if(raw['preview_only']!=true||(draft?raw['receipt_batch_id']:raw['return_id'])!=selected['id'])throw const FormatException('Invalid return evidence');
      if(draft){
        _receiptPlan=Map<String,dynamic>.from(raw);
        for(final row in raw['lines'] as List){
          if((row['quantity'] as int)>(row['returned'] as int))_receiptInputs[row['item_id'] as int]=TextEditingController(text:'0');
        }
      }else{_returnDetail=Map<String,dynamic>.from(raw);}
    }catch(_){if(_valid)_message='Bukti retur belum dapat dimuat.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _previewReceipt()async{
    if(!_valid||_busy||_uncertain)return;
    final id=int.tryParse(_id.text);if(id==null)return;
    setState((){_busy=true;_clearReceiptPlan();_message=null;});
    try{
      final raw=await _request('GET','/operations/purchases/'+id.toString()+'/partial-receive') as Map;
      if(!_valid)return;
      if(raw['purchase_id']!=id||raw['preview_only']!=true)throw const FormatException('Invalid plan');
      _receiptPlan=Map<String,dynamic>.from(raw);
      for(final row in raw['items'] as List){
        if(row['eligible']==true&&(row['quantity'] as int)>(row['received_quantity'] as int)){
          _receiptInputs[row['id'] as int]=TextEditingController(text:'0');
        }
      }
    }catch(_){if(_valid)_message='Pratinjau PO tidak tersedia. Periksa izin dan status.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  void _clearWarehouse(){
    _warehousePlan=null;_warehouseFrom=null;_warehouseTo=null;_warehouseVariant=null;
    for(final c in _warehouseVariantAllocation.values)c.dispose();_warehouseVariantAllocation.clear();
    if(_action=='warehouseOpening')_clearOpening();
  }
  Future<void> _previewWarehouse({int? variant})async{
    if(!_valid||_busy||_uncertain)return;
    final id=int.tryParse(_id.text);if(id==null)return;
    setState((){_busy=true;if(_action=='warehouseOpening')_clearOpening();_warehousePlan=null;_warehouseFrom=null;_warehouseTo=null;_warehouseVariant=variant;_message=null;});
    try{
      final raw=await _request('GET','/operations/warehouse/'+id.toString()+(_action=='warehouseOpening'?'/opening':'/plan'),
        query:variant==null?null:{'variant_id':variant}) as Map;
      if(!_valid)return;
      if(raw['product_id']!=id||raw['preview_only']!=true)throw const FormatException('Invalid warehouse plan');
      _warehousePlan=Map<String,dynamic>.from(raw);
      if(_action=='warehouseOpening'){
        _clearOpening();for(final c in _warehouseVariantAllocation.values)c.dispose();_warehouseVariantAllocation.clear();
        final locations=raw['locations'] as List;
        if(raw['stock_mode']=='variant'){
          final variants=raw['variants'] as List;
          if(variants.length*locations.length>500){_warehousePlan=null;throw const FormatException('Batas matriks fisik terlampaui');}
          for(final v in variants)for(final w in locations){_warehouseVariantAllocation[v['id'].toString()+':'+w['id'].toString()]=TextEditingController(text:'0');}
        }else{for(final w in locations){_allocation[w['id'] as int]=TextEditingController(text:'0');}}
      }
    }catch(_){if(_valid)_message='Saldo lokasi tidak tersedia. Muat ulang.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Map? _location(int? id){
    final plan=_warehousePlan;if(plan==null||id==null)return null;
    for(final row in plan['locations'] as List){if(row['id']==id)return row as Map;}
    return null;
  }
  Widget _locationPicker(String label,int? selected,bool allowed,void Function(int?) changed){
    final rows=(_warehousePlan?['locations'] as List?)??[];
    return DropdownButtonFormField<int>(key:ValueKey(label+selected.toString()),initialValue:selected,
      isExpanded:true,decoration:InputDecoration(labelText:label),
      items:rows.map((w)=>DropdownMenuItem<int>(value:w['id'] as int,child:Text(w['name'].toString()+' · '+w['quantity'].toString()+' unit',overflow:TextOverflow.ellipsis))).toList(),
      onChanged:allowed?changed:null);
  }
  Widget _picker(String kind,TextEditingController target,String label,bool allowed)=>TextField(
    controller:target,readOnly:true,enabled:allowed,decoration:InputDecoration(labelText:label,
      suffixIcon:IconButton(onPressed:allowed?()=>_pick(kind,target):null,icon:const Icon(Icons.search))));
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
        case 'variantActivate':
          path='/operations/stock/variant/'+_number(_id,min:1).toString()+'/activate';data['confirm_empty_product']=true;break;
        case 'variantOpening':
          final plan=_opening;if(plan==null||plan['product_id']!=_number(_id,min:1))throw const FormatException('Muat pratinjau ledger dahulu.');
          final rows=_allocation.entries.map((e)=>{'variant_id':e.key,'quantity':_number(e.value,max:2147483647)}).toList();
          if(rows.fold<int>(0,(sum,row)=>sum+row['quantity']!)!=plan['expected_stock'])throw const FormatException('Jumlah alokasi harus sama dengan saldo sumber.');
          path='/operations/stock/variant/'+_id.text+'/opening';data.addAll({'expected_stock':plan['expected_stock'],'expected_ledger_id':plan['expected_ledger_id'],'expected_source_hash':plan['expected_source_hash'],'confirm_physical_count':true,'allocations':rows});break;
        case 'variantCount':
          if(_selectedVariant==null)throw const FormatException('Pilih varian dari server.');
          path='/operations/stock/variant/count';data['product_id']=_selectedVariant!['product_id'];data['variant_id']=_selectedVariant!['id'];
          data['expected_revision']=_selectedVariant!['revision'];data['actual_stock']=_number(_amount,max:2147483647);data['reason']=_reason.text.trim();break;
        case 'purchase':
          if(_purchase.isEmpty||_date.text.trim().isEmpty)throw const FormatException('Lengkapi tanggal dan isi PO.');
          path='/operations/purchases';data['supplier_id']=_number(_supplier,min:1);data['expected_date']=_date.text.trim();
          data['items']=_purchase.map((x)=>Map<String,int>.of(x)).toList();data['notes']=_reason.text.trim();break;
        case 'warehouseActivate':
          final id=_number(_id,min:1);
          if(_warehousePlan==null||_warehousePlan!['product_id']!=id||_warehousePlan!['tracking']==true||_location(_warehouseTo)==null)
            throw const FormatException('Pilih produk baru dan lokasi default.');
          path='/operations/warehouse/'+id.toString()+'/activate';data['warehouse_id']=_warehouseTo;data['confirm_empty_product']=true;break;
        case 'warehouseOpening':
          final id=_number(_id,min:1),plan=_warehousePlan;
          if(plan==null||plan['product_id']!=id||plan['history_digest']==null||_warehouseTo==null||_reason.text.trim().isEmpty)throw const FormatException('Muat bukti dan pilih gudang default.');
          final rows=<Map<String,int>>[];
          if(plan['stock_mode']=='variant'){
            for(final entry in _warehouseVariantAllocation.entries){
              final qty=_number(entry.value,max:2147483647),ids=entry.key.split(':').map(int.parse).toList();
              if(qty>0)rows.add({'variant_id':ids[0],'warehouse_id':ids[1],'quantity':qty});
            }
            for(final v in plan['variants'] as List){
              if(rows.where((r)=>r['variant_id']==v['id']).fold<int>(0,(s,r)=>s+r['quantity']!)!=v['quantity'])throw const FormatException('Jumlah setiap varian harus sama dengan saldo sumber.');
            }
          }else{for(final entry in _allocation.entries){final qty=_number(entry.value,max:2147483647);if(qty>0)rows.add({'warehouse_id':entry.key,'quantity':qty});}}
          if(rows.length>100||rows.fold<int>(0,(s,r)=>s+r['quantity']!)!=plan['stock'])throw const FormatException('Jumlah alokasi harus sama dengan saldo historis.');
          path='/operations/warehouse/'+id.toString()+'/opening';
          data.addAll({'expected_stock':plan['stock'],'history_digest':plan['history_digest'],'default_warehouse_id':_warehouseTo,'allocations':rows,'reason':_reason.text.trim(),'confirm_count':true});break;
        case 'warehouseTransfer':
          final id=_number(_id,min:1),plan=_warehousePlan;
          final from=_location(_warehouseFrom),to=_location(_warehouseTo);
          if(plan==null||plan['product_id']!=id||plan['tracking']!=true||from==null||to==null||_warehouseFrom==_warehouseTo||
            (plan['stock_mode']=='variant'&&_warehouseVariant==null))throw const FormatException('Pilih saldo dan dua lokasi berbeda.');
          path='/operations/warehouse/'+id.toString()+'/transfer';
          data.addAll({'variant_id':_warehouseVariant,'source_id':_warehouseFrom,'destination_id':_warehouseTo,
            'quantity':_number(_amount,min:1,max:from['quantity'] as int),'source_revision':from['revision'],
            'destination_revision':to['revision'],'reason':_reason.text.trim(),'confirm_transfer':true});break;
        case 'partialReceive':
          final plan=_receiptPlan;
          final id=_number(_id,min:1);
          if(plan==null||plan['purchase_id']!=id)throw const FormatException('Muat baris PO dahulu.');
          final rows=<Map<String,int>>[];
          for(final row in plan['items'] as List){
            final c=_receiptInputs[row['id']];if(c==null)continue;
            final remaining=(row['quantity'] as int)-(row['received_quantity'] as int);
            final count=_number(c,max:remaining);
            if(count>0){if(_receiptWarehouse!=null&&row['warehouse_tracking']!=true)throw const FormatException('Produk belum dilacak per lokasi.');rows.add({'item_id':row['id'] as int,'quantity':count,'expected_received':row['received_quantity'] as int});}
          }
          if(rows.isEmpty||rows.length>100)throw const FormatException('Pilih 1 sampai 100 baris penerimaan.');
          path='/operations/purchases/'+id.toString()+'/partial-receive';
          data['items']=rows;data['confirm_received']=true;
          if(_receiptWarehouse!=null)data['warehouse_id']=_receiptWarehouse;
          break;
        case 'returnDraft':
          final plan=_receiptPlan,id=_number(_id,min:1);
          if(plan==null||plan['receipt_batch_id']!=id)throw const FormatException('Pilih bukti penerimaan dahulu.');
          final lines=<Map<String,int>>[];
          for(final row in plan['lines'] as List){
            final c=_receiptInputs[row['item_id']];if(c==null)continue;
            final qty=_number(c,max:(row['quantity'] as int)-(row['returned'] as int));
            if(qty>0)lines.add({'item_id':row['item_id'] as int,'quantity':qty,'expected_returned':row['returned'] as int});
          }
          if(lines.isEmpty||_reason.text.trim().isEmpty)throw const FormatException('Kuantitas dan alasan wajib.');
          path='/operations/supplier-returns/receipt/'+id.toString();
          data.addAll({'items':lines,'reason':_reason.text.trim()});break;
        case 'returnApprove':
        case 'returnCancel':
        case 'returnReject':
          final id=_number(_id,min:1);
          if(_returnDetail?['return_id']!=id||_returnDetail?['state']!='pending')throw const FormatException('Pilih pengajuan tertunda.');
          path='/operations/supplier-returns/'+id.toString();
          if(action=='returnApprove'){path+='/approve';data['confirm_dispatched']=true;}
          else{
            if(_reason.text.trim().isEmpty)throw const FormatException('Alasan keputusan wajib.');
            path+='/decision';data.addAll({'decision':action=='returnCancel'?'cancel':'reject','reason':_reason.text.trim()});
          }
          break;
        case 'receive':
          path='/operations/purchases/'+_number(_id,min:1).toString()+'/receive';
          data['confirm_received']=true;break;
        default:return;
      }
      if(['refund','stock','variantCount','warehouseTransfer'].contains(action)&&_reason.text.trim().isEmpty)throw const FormatException('Alasan wajib diisi.');
    }on FormatException catch(e){setState(()=>_message=e.message);return;}
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:Text(_labels[action]!),
      content:Text(action=='warehouseOpening'?'Pastikan hitungan fisik benar. Alokasi saldo historis tidak menambah stok dan tidak dapat dibatalkan otomatis.':action=='returnApprove'?'Konfirmasi hanya barang yang benar-benar dikirim kembali. Ini bukan pembayaran atau kredit supplier. Jangan mengulang pengiriman jika respons hilang.':action=='refund'?'Catat hanya jika uang fisik sudah dikembalikan tepat satu kali. Jangan mengulang pengembalian jika respons hilang.':
        action=='variantOpening'?'Pastikan stok fisik masing-masing varian sudah dihitung. Alokasi tidak menambah saldo agregat dan tidak dapat dibatalkan otomatis.':'Konfirmasi data fisik dan catatan terbaru sebelum memproses operasi ini.'),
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
  void _clearForm(){for(final c in [_id,_amount,_expected,_reason,_supplier,_date,_cost])c.clear();_stock.clear();_purchase.clear();_selectedVariant=null;_purchaseVariant=null;_clearOpening();_clearReceiptPlan();_clearWarehouse();}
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
      OutlinedButton.icon(onPressed:_valid&&!_busy?()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>const PrintRecoveryScreen())):null,icon:const Icon(Icons.print_outlined),label:const Text('Recovery percobaan printer')),
      OutlinedButton.icon(onPressed:allowed||(_valid&&!_busy)?()async{await Navigator.of(context).push(MaterialPageRoute(builder:(_)=>JournalRecoveryScreen(api:widget.api,scope:widget.scope)));if(_valid)await _refresh();}:null,icon:const Icon(Icons.lock_reset),label:const Text('Recovery jurnal lintas perangkat')),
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
      if(_action=='close')_picker('shifts',_id,'Shift aktif',allowed),
      if(_action=='refund')_picker('refunds',_id,'Order tunai yang memenuhi syarat',allowed),
      if(_action=='stock')_picker('products',_id,'Produk stok biasa',allowed),
      if(_action=='receive')_picker('purchases',_id,'PO terbuka',allowed),
      if(_action=='warehouseActivate'||_action=='warehouseTransfer'||_action=='warehouseOpening')...[
        Text(_action=='warehouseOpening'?'Hitung saldo fisik semua gudang. Ledger produk atau varian lengkap tanpa order/PO; tidak menambah stok toko.':'Aktivasi hanya untuk produk baru bersaldo nol. Penjualan dan penerimaan biasa memakai lokasi default yang dipilih; transfer tidak mengubah saldo toko.'),
        _picker('warehouse-products',_id,'Produk',allowed),
        OutlinedButton(onPressed:allowed?_previewWarehouse:null,child:const Text('Muat saldo lokasi')),
        if(_warehousePlan!=null)...[
          Text(_warehousePlan!['name'].toString()+' · '+(_warehousePlan!['tracking']==true?'Stok lokasi aktif':'Belum dialokasikan')),
          if(_action=='warehouseTransfer'&&_warehousePlan!['stock_mode']=='variant')
            DropdownButtonFormField<int>(key:ValueKey(_warehouseVariant),initialValue:_warehouseVariant,isExpanded:true,
              decoration:const InputDecoration(labelText:'Varian'),
              items:(_warehousePlan!['variants'] as List).map((v)=>DropdownMenuItem<int>(value:v['id'] as int,child:Text(v['name'].toString()))).toList(),
              onChanged:allowed?(v)=>_previewWarehouse(variant:v):null),
          if(_action=='warehouseActivate'||_action=='warehouseOpening')_locationPicker('Lokasi default permanen',_warehouseTo,allowed,(v)=>setState(()=>_warehouseTo=v)),
          if(_action=='warehouseOpening')...[
            Text('Saldo sumber '+_warehousePlan!['stock'].toString()+' · ledger #'+_warehousePlan!['last_ledger_id'].toString()),
            if(_warehousePlan!['stock_mode']=='variant')
              for(final v in _warehousePlan!['variants'] as List)Card(child:Padding(padding:const EdgeInsets.all(12),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
                Text(v['name'].toString()+' · '+v['quantity'].toString()+' unit',style:Theme.of(context).textTheme.titleMedium),
                for(final w in _warehousePlan!['locations'] as List)TextField(controller:_warehouseVariantAllocation[v['id'].toString()+':'+w['id'].toString()],enabled:allowed,keyboardType:TextInputType.number,decoration:InputDecoration(labelText:w['name'].toString()+' — jumlah fisik'))
              ]))),
            for(final w in _warehousePlan!['locations'] as List)if(_allocation.containsKey(w['id']))TextField(controller:_allocation[w['id']],enabled:allowed,keyboardType:TextInputType.number,
              decoration:InputDecoration(labelText:w['name'].toString()+' — jumlah fisik')),
          ],
          if(_action=='warehouseTransfer'&&_warehousePlan!['tracking']==true)...[
            _locationPicker('Asal',_warehouseFrom,allowed,(v)=>setState(()=>_warehouseFrom=v)),
            _locationPicker('Tujuan',_warehouseTo,allowed,(v)=>setState(()=>_warehouseTo=v)),
            TextField(controller:_amount,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'Jumlah yang dipindahkan')),
          ],
        ],
      ],
      if(_action=='partialReceive')...[
        const Text('Hitung barang yang benar-benar tiba. Saldo belum diterima ditampilkan per baris; lokasi tidak diatribusikan otomatis.'),
        _picker('purchases',_id,'PO terbuka',allowed),
        OutlinedButton.icon(onPressed:allowed?_previewReceipt:null,icon:const Icon(Icons.inventory_2_outlined),label:const Text('Muat sisa penerimaan')),
        if(_receiptPlan!=null)...[
          Text(_receiptPlan!['number'].toString(),style:Theme.of(context).textTheme.titleLarge),
          if(_caps['warehouse_receipt_routing']==true)DropdownButtonFormField<int>(
            key:ValueKey('receipt-location-'+_id.text),initialValue:_receiptWarehouse??0,isExpanded:true,
            decoration:const InputDecoration(labelText:'Gudang tujuan penerimaan'),
            items:[const DropdownMenuItem(value:0,child:Text('Default masing-masing produk')),
              for(final w in (_receiptPlan!['locations'] as List? ?? []))
                DropdownMenuItem(value:w['id'] as int,child:Text(w['name'].toString(),overflow:TextOverflow.ellipsis))],
            onChanged:allowed?(v)=>setState(()=>_receiptWarehouse=v==0?null:v):null),
          for(final row in _receiptPlan!['items'] as List)Card(child:Padding(padding:const EdgeInsets.all(12),child:Column(
            crossAxisAlignment:CrossAxisAlignment.start,children:[
              Text(row['name'].toString()+(row['variant']==null?'':' / '+row['variant'].toString()),style:Theme.of(context).textTheme.titleMedium),
              Text('Dipesan '+row['quantity'].toString()+' · diterima '+row['received_quantity'].toString()),
              if(_receiptInputs.containsKey(row['id']))TextField(controller:_receiptInputs[row['id']],enabled:allowed,
                keyboardType:TextInputType.number,decoration:InputDecoration(labelText:'Jumlah tiba (maks '+((row['quantity'] as int)-(row['received_quantity'] as int)).toString()+')'))
              else const Text('Baris selesai atau tidak memenuhi syarat.'),
            ]))),
        ],
      ],
      if(['returnDraft','returnApprove','returnCancel','returnReject'].contains(_action))...[
        Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text('Retur supplier',style:Theme.of(context).textTheme.titleLarge),
          const Text('Retur fisik terhubung ke penerimaan. Nilai referensi bukan kredit, pembayaran, atau COGS.'),
          OutlinedButton.icon(onPressed:allowed?_pickReturn:null,icon:const Icon(Icons.receipt_long_outlined),label:Text(_action=='returnDraft'?'Pilih penerimaan':'Pilih pengajuan')),
          if(_id.text.isNotEmpty)Text('Bukti #'+_id.text),
        ]))),
        if(_action=='returnDraft'&&_receiptPlan!=null)
          for(final row in _receiptPlan!['lines'] as List)Card(child:Padding(padding:const EdgeInsets.all(12),child:Column(
            crossAxisAlignment:CrossAxisAlignment.start,children:[
              Text('Produk #'+row['product_id'].toString()+(row['variant_id']==null?'':' / varian #'+row['variant_id'].toString()),style:Theme.of(context).textTheme.titleMedium),
              Text('Diterima '+row['quantity'].toString()+' · diretur '+row['returned'].toString()+' · Rp '+row['unit_cost'].toString()+'/unit'),
              if(_receiptInputs.containsKey(row['item_id']))TextField(controller:_receiptInputs[row['item_id']],enabled:allowed,keyboardType:TextInputType.number,
                decoration:const InputDecoration(labelText:'Jumlah retur')),
            ]))),
        if(_returnDetail!=null)...[
          Text('Status: '+_returnDetail!['state'].toString()+' · Pengaju #'+_returnDetail!['requested_by'].toString()),
          Text(_returnDetail!['reason'].toString()),
          for(final row in _returnDetail!['plan']['lines'] as List)ListTile(title:Text('Produk #'+row['product_id'].toString()),subtitle:Text('Kuantitas '+row['quantity'].toString()+' · Rp '+row['reference_value'].toString())),
          Text('Total referensi Rp '+_returnDetail!['plan']['reference_value'].toString()),
        ],
        if(_action!='returnApprove')TextField(controller:_reason,enabled:allowed,maxLength:255,decoration:const InputDecoration(labelText:'Alasan')),
      ],
      if(_action=='variantActivate')_picker('variant-products',_id,'Produk baru untuk aktivasi varian',allowed),
      if(_action=='variantActivate')const Text('Hanya produk baru dengan stok nol dan tanpa histori transaksi. Aktivasi tidak dapat dibatalkan otomatis.'),
      if(_action=='variantOpening')...[
        const Text('Alokasi lama hanya untuk produk tanpa histori penjualan atau PO; saldo ledger harus cocok.'),
        _picker('variant-products',_id,'Produk sumber',allowed),
        OutlinedButton(onPressed:allowed?_previewOpening:null,child:const Text('Periksa ledger sumber')),
        if(_opening!=null)...[
          Text('Saldo sumber '+_opening!['expected_stock'].toString()+' • ledger #'+_opening!['expected_ledger_id'].toString()),
          for(final v in _opening!['variants'] as List)TextField(controller:_allocation[v['id']],enabled:allowed,keyboardType:TextInputType.number,onChanged:(_)=>setState((){}),decoration:InputDecoration(labelText:v['name'].toString()+' — stok fisik')),
          Text('Alokasi: '+_allocation.values.fold<int>(0,(s,c)=>s+(int.tryParse(c.text)??0)).toString()+' / '+_opening!['expected_stock'].toString()),
        ],
      ],
      if(_action=='variantCount')_picker('variants',_id,'Varian aktif',allowed),
      if(_action=='variantCount'&&_selectedVariant!=null)Text(_selectedVariant!['name'].toString()+' • '+_selectedVariant!['detail'].toString()),
      if(_action=='variantCount')TextField(controller:_amount,enabled:allowed,keyboardType:TextInputType.number,
        decoration:const InputDecoration(labelText:'Stok fisik aktual varian')),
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
        _picker('suppliers',_supplier,'Supplier aktif',allowed),
        TextField(controller:_date,enabled:allowed,decoration:const InputDecoration(labelText:'Target YYYY-MM-DD')),
        _picker('purchase-products',_id,'Produk pembelian biasa',allowed),
        OutlinedButton.icon(onPressed:allowed?()=>_pick('purchase-variants',_id):null,icon:const Icon(Icons.layers_outlined),label:const Text('Pilih varian pembelian')),
        if(_purchaseVariant!=null)Text(_purchaseVariant!['name'].toString()+' • harga modal terakhir Rp '+(_purchaseVariant!['cost_price']??'—').toString()),
        TextField(controller:_amount,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'Kuantitas')),
        TextField(controller:_cost,enabled:allowed,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'Harga satuan Rp')),
        OutlinedButton(onPressed:allowed?_addPurchase:null,child:const Text('Tambahkan baris PO')),
        for(var i=0;i<_purchase.length;i++)ListTile(title:Text('Produk #'+_purchase[i]['product_id'].toString()+(_purchase[i]['variant_id']==null?'':' / varian #'+_purchase[i]['variant_id'].toString())),
          subtitle:Text(_purchase[i]['quantity'].toString()+' × Rp '+_purchase[i]['unit_price'].toString()),
          trailing:IconButton(onPressed:allowed?()=>setState(()=>_purchase.removeAt(i)):null,icon:const Icon(Icons.delete_outline))),
        Text('Total perkiraan Rp '+_purchase.fold<int>(0,(s,p)=>s+p['quantity']!*p['unit_price']!).toString()),
      ],
      if(['close','refund','stock','purchase','variantCount','warehouseTransfer','warehouseOpening'].contains(_action))TextField(controller:_reason,enabled:allowed,maxLength:255,
        decoration:const InputDecoration(labelText:'Alasan / catatan')),
      if(_actions.isNotEmpty)FilledButton(onPressed:allowed?_submit:null,child:const Text('Tinjau dan konfirmasi')),
      if(_result!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,
        children:[const Text('Konfirmasi server'),for(final entry in _result!.entries)SelectableText(entry.key+': '+entry.value.toString())]))),
    ]))));
  }
}


/// Bounded, cursor-paginated server evidence selector.
class _ReturnEvidencePicker extends StatefulWidget {
  const _ReturnEvidencePicker({required this.fetch});
  final Future<Map> Function(int?) fetch;
  @override
  State<_ReturnEvidencePicker> createState()=>_ReturnEvidencePickerState();
}
class _ReturnEvidencePickerState extends State<_ReturnEvidencePicker>{
  List<Map<String,dynamic>> _rows=[];
  int? _before;
  bool _busy=false,_failed=false;
  @override
  void initState(){super.initState();_load();}
  Future<void> _load({bool more=false})async{
    if(_busy)return;
    setState((){_busy=true;_failed=false;});
    try{
      final raw=await widget.fetch(more?_before:null);
      if(!mounted)return;
      final rows=(raw['data'] as List).map((r)=>Map<String,dynamic>.from(r as Map)).toList();
      setState((){_rows=more?[..._rows,...rows]:rows;_before=raw['next_before'] as int?;});
    }catch(_){if(mounted)setState(()=>_failed=true);}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override
  Widget build(BuildContext context)=>SafeArea(child:FractionallySizedBox(heightFactor:.85,child:Column(children:[
    Padding(padding:const EdgeInsets.all(16),child:Text('Pilih bukti server',style:Theme.of(context).textTheme.headlineSmall)),
    if(_busy)const LinearProgressIndicator(),
    if(_failed)TextButton(onPressed:_busy?null:()=>_load(),child:const Text('Gagal memuat · Coba lagi')),
    Expanded(child:ListView.builder(itemCount:_rows.length,itemBuilder:(ctx,i){
      final row=_rows[i];return ListTile(title:Text('Bukti #'+row['id'].toString()+' · PO #'+row['purchase_order_id'].toString()),
        subtitle:Text([row['state'],row['reason'],row['created_at']].where((x)=>x!=null).join(' · ')),
        onTap:_busy?null:()=>Navigator.pop(context,row));
    })),
    if(!_busy&&_rows.isEmpty&&!_failed)const Text('Tidak ada bukti.'),
    if(_before!=null)TextButton(onPressed:_busy?null:()=>_load(more:true),child:const Text('Muat berikutnya')),
  ])));
}
