import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../models/user.dart';
import '../../services/api_service.dart';
import '../../services/sale_draft.dart';
import '../../services/checkout_outbox.dart';
import '../../services/catalog_snapshot.dart';
import 'expanded_cash_screen.dart';

/// Draft + server quote, not a payment screen. Never sends checkout requests.
class SalePlannerScreen extends StatefulWidget {
  const SalePlannerScreen({super.key,required this.api,required this.user,required this.canDiscount});
  final ApiService api;
  final User user;
  final bool canDiscount;
  @override
  State<SalePlannerScreen> createState()=>_SalePlannerScreenState();
}
class _SalePlannerScreenState extends State<SalePlannerScreen>{
  late final Uri _origin;
  late final int _epoch;
  final _search=TextEditingController();
  final _money=NumberFormat.currency(locale:'id_ID',symbol:'Rp ',decimalDigits:0);
  SaleDraft _draft=SaleDraft();
  List<Map<String,dynamic>> _products=[],_vouchers=[];
  Map<String,dynamic>? _quote;
  bool _busy=false,_ready=false,_lockedDraft=false,_offline=false;
  CheckoutScope get _scope=>CheckoutScope(_origin,widget.user.storeId,widget.user.id);
  int _page=1,_last=1;
  String? _message;
  @override
  void initState(){super.initState();_origin=widget.api.origin!;_epoch=widget.api.sessionEpoch;_init();}
  @override
  void dispose(){_search.dispose();super.dispose();}
  bool get _valid=>mounted&&widget.api.origin==_origin&&widget.api.sessionEpoch==_epoch;
  Future<Response> _request(String method,String path,{Map<String,dynamic>? data,Map<String,dynamic>? query})=>
    widget.api.checkoutRequest(method,path,origin:_origin,epoch:_epoch,data:data,queryParams:query);
  Future<void> _run(Future<void> Function() action) async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_message=null;});
    try{await action();}
    on DioException catch(e){if(_valid)_message='Server belum dapat memproses ('+(e.response?.statusCode.toString()??'offline')+'). Draft tetap tersimpan.';}
    catch(_){if(_valid)_message='Operasi belum berhasil. Periksa sesi atau penyimpanan draft.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _init()=>_run(()async{
    _draft=await SaleDraftStore.instance.load(_origin,widget.user.storeId,widget.user.id);
    if(!_valid)return;
    // Persist the stable key for legacy drafts before handing off to the terminal.
    await SaleDraftStore.instance.save(_origin,widget.user.storeId,widget.user.id,_draft);
    if(!_valid)return;
    _lockedDraft=(await CheckoutOutbox.instance.pending(_scope))!=null||
      (await CheckoutOutbox.instance.terminal(_scope,_draft.requestKey))!=null;
    if(!_valid)return;
    _ready=true;
    await _loadProducts(1);
    _vouchers=[];
    if(widget.canDiscount&&!_offline){
      final r=await _request('GET','/vouchers');
      if(_valid)_vouchers=(r.data['data'] as List).map((e)=>Map<String,dynamic>.from(e as Map)).toList();
    }
  });
  Future<Map<String,dynamic>> _catalog(String path,String key,{Map<String,dynamic>? query,bool detail=false})async{
    Map<String,dynamic> project(Map raw)=>detail?CatalogSnapshot.projectDetail(raw):CatalogSnapshot.projectPage(raw);
    try{
      final r=await _request('GET',path,query:query);
      if(!_valid)throw StateError('Session changed');
      final value=project(r.data as Map);
      _offline=false;
      try{await CatalogSnapshot.instance.save(_scope,key,value);}catch(_){/* Cache failure must not block online catalog. */}
      return value;
    }on DioException catch(e){
      if(e.response!=null){
        if([401,403].contains(e.response?.statusCode)){
          _products=[];_vouchers=[];_quote=null;
          await CatalogSnapshot.instance.clear(_scope);
        }
        rethrow;
      }
      if(![DioExceptionType.connectionError,DioExceptionType.connectionTimeout,DioExceptionType.receiveTimeout].contains(e.type))rethrow;
      final cached=await CatalogSnapshot.instance.load(_scope,key);
      if(!_valid||cached==null)rethrow;
      _offline=true;_quote=null;
      return project(cached);
    }
  }
  Future<void> _loadProducts(int page)async{
    final q=_search.text.trim();
    final r=await _catalog('/products',CatalogSnapshot.pageKey(q,page),query:{'page':page,'q':q});
    if(!_valid)return;
    _products=(r['data'] as List).map((e)=>Map<String,dynamic>.from(e as Map)).toList();
    _page=r['meta']['current_page'] as int;
    _last=r['meta']['last_page'] as int;
  }
  Future<void> _save(SaleDraft next)async{
    if(!_valid)throw StateError('Session changed');
    await SaleDraftStore.instance.save(_origin,widget.user.storeId,widget.user.id,next);
    if(_valid){_draft=next;_quote=null;}
  }
  Future<void> _add(Map<String,dynamic> product)=>_run(()async{
    final id=product['id'] as int;
    final r=await _catalog('/products/'+id.toString(),CatalogSnapshot.detailKey(id),detail:true);
    if(!_valid)return;
    final line=await showDialog<Map<String,dynamic>>(context:context,builder:(_)=>_OptionsDialog(detail:r));
    if(!_valid||line==null)return;
    await _save(SaleDraft(items:[..._draft.items,line],voucherId:_draft.voucherId));
  });
  Future<void> _changeQuantity(int index,int delta)=>_run(()async{
    final next=List<Map<String,dynamic>>.of(_draft.items);
    final qty=(next[index]['quantity'] as int)+delta;
    if(qty<1||qty>999)return;
    next[index]={...next[index],'quantity':qty};
    await _save(SaleDraft(items:next,voucherId:_draft.voucherId));
  });
  Future<void> _quoteCart()=>_run(()async{
    _quote=null;
    final r=await _request('POST','/workspace/quote',data:_draft.toJson());
    if(!_valid)return;
    if(r.data['preview_only']!=true||r.data['stock_reserved']!=false)throw const FormatException('Invalid quote');
    _quote=Map<String,dynamic>.from(r.data['quote'] as Map);
  });
  @override
  Widget build(BuildContext context){
    final editable=_ready&&!_busy&&_valid&&!_lockedDraft;
    final quote=_quote;
    final voucherIds=_vouchers.map((v)=>v['id']).toSet();
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Draft penjualan')),
      body:SafeArea(child:ListView(padding:const EdgeInsets.all(16),children:[
        Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text('Rencanakan transaksi',style:Theme.of(context).textTheme.headlineSmall),
          const Text('Draft disimpan lokal per akun dan toko. Tidak dikirim otomatis, tidak mengurangi stok, dan bukan bukti pembayaran.'),
          Text(_draft.items.length.toString()+' baris keranjang'),
        ]))),
        if(_busy)const LinearProgressIndicator(),
        if(_message!=null)Text(_message!),
        if(_offline)const Card(child:Padding(padding:EdgeInsets.all(12),child:Text('Katalog tersimpan (maksimal 24 jam). Harga/stok mungkin berubah. Draft saja; wajib hitung ulang online.'))),
        if(_lockedDraft)const Text('Selesaikan transaksi tertunda atau tutup bukti historis melalui checkout sebelum mengubah draft.'),
        TextField(controller:_search,enabled:editable,maxLength:80,onSubmitted:(_)=>_run(()=>_loadProducts(1)),
          decoration:InputDecoration(labelText:'Produk, SKU, barcode',counterText:'',prefixIcon:const Icon(Icons.search),
            suffixIcon:IconButton(onPressed:editable?()=>_run(()=>_loadProducts(1)):null,icon:const Icon(Icons.arrow_forward)))),
        for(final p in _products)ListTile(title:Text(p['name'].toString()),
          subtitle:Text(_money.format(num.tryParse(p['price'].toString())??0)),
          trailing:IconButton(onPressed:editable&&_draft.items.length<100?()=>_add(p):null,
            icon:const Icon(Icons.add_circle_outline),tooltip:'Tambah produk')),
        Row(mainAxisAlignment:MainAxisAlignment.spaceBetween,children:[
          IconButton(onPressed:editable&&_page>1?()=>_run(()=>_loadProducts(_page-1)):null,icon:const Icon(Icons.chevron_left)),
          Text('$_page / $_last'),
          IconButton(onPressed:editable&&_page<_last?()=>_run(()=>_loadProducts(_page+1)):null,icon:const Icon(Icons.chevron_right)),
        ]),
        const Divider(),
        Text('Keranjang tersimpan',style:Theme.of(context).textTheme.titleLarge),
        for(var i=0;i<_draft.items.length;i++)ListTile(
          title:Text('Produk #'+_draft.items[i]['product_id'].toString()+' × '+_draft.items[i]['quantity'].toString()),
          subtitle:Text('Varian: '+(_draft.items[i]['variant_id']??'dasar').toString()+' • '+(_draft.items[i]['modifiers'] as List).length.toString()+' opsi'),
          trailing:Row(mainAxisSize:MainAxisSize.min,children:[
            IconButton(tooltip:'Kurangi jumlah',icon:const Icon(Icons.remove),onPressed:editable?()=>_changeQuantity(i,-1):null),
            IconButton(tooltip:'Tambah jumlah',icon:const Icon(Icons.add),onPressed:editable?()=>_changeQuantity(i,1):null),
            IconButton(tooltip:'Hapus baris',icon:const Icon(Icons.delete_outline),
            onPressed:editable?(){
              final next=List<Map<String,dynamic>>.of(_draft.items)..removeAt(i);
              _run(()=>_save(SaleDraft(items:next,voucherId:_draft.voucherId)));
            }:null),])),
        if(widget.canDiscount)DropdownButtonFormField<int>(
          key:ValueKey(_draft.voucherId),
          initialValue:voucherIds.contains(_draft.voucherId)?_draft.voucherId:null,
          decoration:const InputDecoration(labelText:'Voucher (pratinjau)'),
          items:[const DropdownMenuItem<int>(value:0,child:Text('Tanpa voucher')),
            for(final v in _vouchers)DropdownMenuItem<int>(value:v['id'] as int,child:Text(v['name'].toString()))],
          onChanged:editable?(id)=>_run(()=>_save(SaleDraft(items:_draft.items,voucherId:id==0?null:id))):null),
        if(_draft.voucherId!=null&&!voucherIds.contains(_draft.voucherId))TextButton(
          onPressed:editable?()=>_run(()=>_save(SaleDraft(items:_draft.items))):null,
          child:const Text('Hapus voucher lama yang tidak terlihat')),
        if(const bool.fromEnvironment('WEPOS_CHECKOUT_PILOT')||_lockedDraft)
          OutlinedButton.icon(onPressed:_ready&&!_busy&&_valid&&(_draft.items.isNotEmpty||_lockedDraft)?()async{
            final key=_draft.requestKey;
            final done=await Navigator.of(context).push<bool>(MaterialPageRoute(builder:(_)=>
              ExpandedCashScreen(api:widget.api,scope:CheckoutScope(_origin,widget.user.storeId,widget.user.id),draft:_draft)));
            if(done==true&&_valid&&_draft.requestKey==key){
              await _run(()=>_save(SaleDraft()));
            }
            if(_valid)await _init();
          }:null,icon:const Icon(Icons.point_of_sale),label:const Text('Buka checkout tunai v2')),
        FilledButton.icon(onPressed:editable&&_draft.items.isNotEmpty?_quoteCart:null,
          icon:const Icon(Icons.calculate_outlined),label:const Text('Hitung penawaran server')),
        if(quote!=null)Card(child:Padding(padding:const EdgeInsets.all(20),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          for(final l in quote['lines'] as List)ListTile(title:Text(l['name'].toString()+' × '+l['quantity'].toString()),trailing:Text(_money.format(l['subtotal']))),
          Text('Subtotal '+_money.format(quote['subtotal'])),
          Text('Diskon '+_money.format(quote['discount_amount'])),
          Text('Pajak '+_money.format(quote['tax_amount'])),
          Text('Layanan '+_money.format(quote['service_charge'])),
          const Divider(),
          Text('Total '+_money.format(quote['total']),style:Theme.of(context).textTheme.headlineSmall),
          const Text('Harga dan stok dapat berubah. Tidak ada reservasi.'),
          OutlinedButton(onPressed:editable?()=>showDialog<void>(context:context,builder:(_)=>_TenderPlan(total:quote['total'] as int)):null,
            child:const Text('Rencanakan pembagian pembayaran')),
        ]))),
      ]))));
  }
}

class _OptionsDialog extends StatefulWidget{
  const _OptionsDialog({required this.detail});
  final Map detail;
  @override
  State<_OptionsDialog> createState()=>_OptionsDialogState();
}
class _OptionsDialogState extends State<_OptionsDialog>{
  final _qty=TextEditingController(text:'1');
  int? _variant;
  final _options=<int>{};
  String? _error;
  @override
  void dispose(){_qty.dispose();super.dispose();}
  @override
  Widget build(BuildContext context){
    final variants=widget.detail['variants'] as List;
    final all=widget.detail['modifiers'] as List;
    final matching=variants.where((v)=>v['id']==_variant).toList();
    final ids=matching.isEmpty?null:matching.first['modifier_group_ids'] as List?;
    final optionIds=matching.isEmpty?null:matching.first['modifier_option_ids'] as List?;
    final modifiers=(ids==null?all:all.where((m)=>ids.contains(m['id'])).toList()).map((m)=>{
      ...Map<String,dynamic>.from(m as Map),
      'options':(m['options'] as List).where((o)=>optionIds==null||optionIds.contains(o['id'])).toList(),
    }).toList();
    return AlertDialog(title:Text(widget.detail['name'].toString()),content:SingleChildScrollView(child:Column(
      mainAxisSize:MainAxisSize.min,children:[
        TextField(controller:_qty,keyboardType:TextInputType.number,decoration:const InputDecoration(labelText:'Kuantitas')),
        if(variants.isNotEmpty)DropdownButtonFormField<int>(initialValue:_variant,
          decoration:const InputDecoration(labelText:'Varian'),
          items:variants.map((v)=>DropdownMenuItem<int>(value:v['id'] as int,child:Text(v['name'].toString()+' • '+v['price'].toString()))).toList(),
          onChanged:(v)=>setState((){_variant=v;_options.clear();_error=null;})),
        for(final m in modifiers)...[
          const Divider(),Text(m['name'].toString()+' • min '+m['min_selections'].toString()+' / maks '+m['max_selections'].toString()),
          for(final o in m['options'] as List)CheckboxListTile(title:Text(o['name'].toString()+' (+'+o['price'].toString()+')'),
            value:_options.contains(o['id']),onChanged:(v)=>setState((){if(v==true){_options.add(o['id'] as int);}else{_options.remove(o['id']);}})),
        ],
        if(_error!=null)Text(_error!),
      ])),actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Batal')),
        FilledButton(onPressed:(){
          final q=int.tryParse(_qty.text);
          if(q==null||q<1||q>999||(variants.isNotEmpty&&_variant==null)||_options.length>30){
            setState(()=>_error='Isi kuantitas dan pilih varian yang valid.');return;
          }
          for(final m in modifiers){
            final count=(m['options'] as List).where((o)=>_options.contains(o['id'])).length;
            final min=m['min_selections'] as int? ?? 0;
            final max=m['max_selections'] as int? ?? 0;
            if(count<min||(m['is_required']==true&&count==0)||(max>0&&count>max)){
              setState(()=>_error='Periksa pilihan '+m['name'].toString());return;
            }
          }
          Navigator.pop(context,<String,dynamic>{'product_id':widget.detail['id'],'quantity':q,
            if(_variant!=null)'variant_id':_variant,
            'modifiers':_options.map((id)=>{'modifier_option_id':id}).toList()});
        },child:const Text('Simpan draft'))]);
  }
}

class _TenderPlan extends StatefulWidget{
  const _TenderPlan({required this.total});
  final int total;
  @override
  State<_TenderPlan> createState()=>_TenderPlanState();
}
class _TenderPlanState extends State<_TenderPlan>{
  final _amounts={for(final m in ['Tunai','QRIS','Kartu','Transfer'])m:TextEditingController(text:'0')};
  @override
  void dispose(){for(final c in _amounts.values)c.dispose();super.dispose();}
  @override
  Widget build(BuildContext context){
    final values=_amounts.values.map((c)=>int.tryParse(c.text)).toList();
    final valid=values.every((v)=>v!=null&&v>=0&&v<=100000000000);
    final sum=valid?values.fold<int>(0,(a,b)=>a+b!):0;
    return AlertDialog(title:const Text('Rencana pembayaran'),content:SingleChildScrollView(child:Column(
      mainAxisSize:MainAxisSize.min,children:[
        const Text('Simulasi saja. Tidak menghubungi gateway atau mencatat pembayaran.'),
        for(final entry in _amounts.entries)TextField(controller:entry.value,onChanged:(_)=>setState((){}),
          keyboardType:TextInputType.number,decoration:InputDecoration(labelText:entry.key+' (Rp)')),
        Text('Tagihan Rp '+widget.total.toString()),
        Text(valid?'Selisih Rp '+(widget.total-sum).toString():'Nominal tidak valid.'),
        if(valid&&sum==widget.total)const Text('Rencana seimbang — belum dibayar.'),
      ])),actions:[TextButton(onPressed:()=>Navigator.pop(context),child:const Text('Tutup'))]);
  }
}
