import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/operation_journal.dart';
import '../../services/recovery_history.dart';

/// Recovery never submits a payment or replays a mutation. Only a matching
/// terminal server receipt is allowed to resolve the local pending state.
class RecoveryCenterScreen extends StatefulWidget{
  const RecoveryCenterScreen({super.key,required this.api,required this.scope});
  final ApiService api;
  final CheckoutScope scope;
  @override State<RecoveryCenterScreen> createState()=>_RecoveryCenterScreenState();
}
class _RecoveryCenterScreenState extends State<RecoveryCenterScreen>{
  late final int _epoch;
  bool _busy=false,_pendingOnly=true,_hasMore=false;
  int _page=1;
  String? _message;
  List<RecoveryEntry> _rows=[];
  bool get _valid=>mounted&&widget.api.origin==widget.scope.origin&&widget.api.sessionEpoch==_epoch;
  @override void initState(){super.initState();_epoch=widget.api.sessionEpoch;_load(1);}
  Future<void> _read(int page)async{
    final rows=await RecoveryHistory.list(widget.scope,pendingOnly:_pendingOnly,page:page);
    if(!_valid)return;
    _hasMore=rows.length>RecoveryHistory.pageSize;
    _rows=rows.take(RecoveryHistory.pageSize).toList();_page=page;
  }
  Future<void> _run(Future<void> Function() action)async{
    if(!_valid||_busy)return;
    setState((){_busy=true;_message=null;});
    try{await action();}
    on DioException catch(e){
      if(_valid)_message=switch(e.response?.statusCode){
        404=>'Bukti server belum ditemukan. Ini bukan bukti transaksi gagal; jangan ulangi tindakan fisik.',
        401||403=>'Akses bukti ditolak. Hubungi supervisor; pending tetap disimpan.',
        _=>'Koneksi atau respons belum terkonfirmasi. Pending tidak dihapus.',
      };
    }catch(_){if(_valid)_message='Jurnal atau bukti tidak dapat divalidasi. Hubungi supervisor; jangan ulangi transaksi.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _load(int page)=>_run(()async{_rows=[];await _read(page);});
  Future<void> _lookup(RecoveryEntry row)=>_run(()async{
    if(!row.pending)return;
    final scope=widget.scope;
    if(row.kind=='checkout'){
      final pending=await CheckoutOutbox.instance.pending(scope);
      if(pending==null||pending['request_key']!=row.key)throw StateError('Pending changed');
      final r=await widget.api.checkoutRequest('GET','/checkout/'+row.key,origin:scope.origin,epoch:_epoch);
      if(!_valid)return;
      final receipt=Map<String,dynamic>.from((r.data as Map)['receipt'] as Map);
      await CheckoutOutbox.instance.confirm(scope,pending,receipt);
    }else{
      final pending=await OperationJournal.instance.pending(scope);
      if(pending==null||pending['request_key']!=row.key)throw StateError('Pending changed');
      final r=await widget.api.checkoutRequest('GET','/operations/receipts/'+row.key,origin:scope.origin,epoch:_epoch);
      if(!_valid)return;
      await OperationJournal.instance.confirm(scope,pending,r.data as Map);
    }
    if(!_valid)return;
    await _read(1);
    _message='Bukti terminal server cocok dan tersimpan. Periksa histori serta rekonsiliasi fisik.';
  });
  @override Widget build(BuildContext context){
    final colors=Theme.of(context).colorScheme;
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Pusat recovery'),actions:[
      IconButton(onPressed:_busy?null:()=>_load(1),icon:const Icon(Icons.refresh),tooltip:'Muat ulang jurnal')]),
      body:SafeArea(child:Column(children:[
        Padding(padding:const EdgeInsets.all(16),child:Container(
          width:double.infinity,padding:const EdgeInsets.all(18),decoration:BoxDecoration(
            color:colors.secondaryContainer,borderRadius:BorderRadius.circular(20)),
          child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text('Bukti transaksi dan operasi',style:Theme.of(context).textTheme.titleLarge?.copyWith(color:colors.onSecondaryContainer)),
            const SizedBox(height:8),
            Text('Pemeriksaan hanya mengambil bukti server. Tidak mengirim ulang pembayaran, tidak membatalkan transaksi, dan tidak mengubah stok.',
              style:TextStyle(color:colors.onSecondaryContainer)),
            const SizedBox(height:12),
            SegmentedButton<bool>(segments:const [ButtonSegment(value:true,label:Text('Tertunda')),ButtonSegment(value:false,label:Text('Histori'))],
              selected:{_pendingOnly},onSelectionChanged:_busy?null:(s){setState(()=>_pendingOnly=s.first);_load(1);}),
          ]))),
        if(_busy)const LinearProgressIndicator(),
        if(_message!=null)Padding(padding:const EdgeInsets.symmetric(horizontal:16,vertical:8),child:Text(_message!)),
        Expanded(child:!_busy&&_rows.isEmpty?const Center(child:Text('Tidak ada catatan pada tampilan ini.')):
          ListView.builder(padding:const EdgeInsets.symmetric(horizontal:16),itemCount:_valid?_rows.length:0,itemBuilder:(ctx,i){
            final row=_rows[i];
            return Card(child:Padding(padding:const EdgeInsets.all(14),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
              Row(children:[Icon(row.pending?Icons.pending_actions:Icons.receipt_long),const SizedBox(width:10),
                Expanded(child:Text(row.operation,style:Theme.of(context).textTheme.titleMedium)),
                Text(row.pending?'Pending':'Terminal',style:Theme.of(context).textTheme.labelMedium)]),
              const SizedBox(height:8),Text(row.outcome),Text(row.created,style:Theme.of(context).textTheme.bodySmall),
              SelectableText(row.key,style:Theme.of(context).textTheme.bodySmall),
              Wrap(spacing:8,children:[
                TextButton.icon(onPressed:_busy?null:()=>Clipboard.setData(ClipboardData(text:row.key)),icon:const Icon(Icons.copy),label:const Text('Salin kunci')),
                if(row.pending)OutlinedButton.icon(onPressed:_busy?null:()=>_lookup(row),icon:const Icon(Icons.fact_check_outlined),label:const Text('Periksa bukti')),
              ])
            ])));
          })),
        Row(mainAxisAlignment:MainAxisAlignment.center,children:[
          IconButton(onPressed:_busy||_page<=1?null:()=>_load(_page-1),icon:const Icon(Icons.chevron_left)),
          Text('Halaman $_page'),
          IconButton(onPressed:_busy||!_hasMore||_page>=1000?null:()=>_load(_page+1),icon:const Icon(Icons.chevron_right)),
        ])
      ]))));
  }
}
