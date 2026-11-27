import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Explicit device-local reconciliation. Never resends an attempt.
class PrintRecoveryScreen extends StatefulWidget {
  const PrintRecoveryScreen({super.key});
  @override State<PrintRecoveryScreen> createState()=>_PrintRecoveryScreenState();
}
class _PrintRecoveryScreenState extends State<PrintRecoveryScreen>{
  static const _channel=MethodChannel('wepos/printer');
  Map<String,dynamic>? _status;
  bool _busy=false;
  String? _error;
  @override void initState(){super.initState();_load();}
  Future<void> _load()async{
    if(_busy)return;setState((){_busy=true;_error=null;});
    try{final s=await _channel.invokeMapMethod<String,dynamic>('printJournalStatus');if(mounted)setState(()=>_status=s);}
    catch(_){if(mounted)setState((){_status=null;_error='Jurnal printer tidak tersedia pada perangkat ini.';});}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _ack()async{
    final id=_status?['id'];if(id is! String||_busy)return;
    final ok=await showDialog<bool>(context:context,builder:(c)=>AlertDialog(title:const Text('Periksa hasil fisik terlebih dahulu'),content:const Text('Pastikan hasil cetak secara fisik sebelum membuka blokir. Tindakan ini hanya mengakui hasil yang tidak pasti, bukan bukti cetak dan tidak mengirim ulang struk.'),actions:[TextButton(onPressed:()=>Navigator.pop(c,false),child:const Text('Batal')),FilledButton(onPressed:()=>Navigator.pop(c,true),child:const Text('Sudah diperiksa'))]));
    if(ok!=true||!mounted)return;setState(()=>_busy=true);
    try{await _channel.invokeMethod<bool>('ackPrintAttempt',{'id':id});}
    catch(_){if(mounted)setState(()=>_error='Percobaan belum dapat diakui.');}
    finally{if(mounted)setState(()=>_busy=false);}
    if(mounted)await _load();
  }
  @override Widget build(BuildContext context){
    final state=_status?['state']?.toString()??'unknown';
    return Scaffold(appBar:AppBar(title:const Text('Recovery printer'),actions:[IconButton(onPressed:_busy?null:_load,icon:const Icon(Icons.refresh))]),
      body:SafeArea(child:ListView(padding:const EdgeInsets.all(20),children:[
        Text('Jurnal percobaan cetak',style:Theme.of(context).textTheme.headlineSmall),
        const Text('WePOS by WFS Project · perangkat lokal · tidak menyimpan isi struk'),
        const SizedBox(height:20),Card(child:Padding(padding:const EdgeInsets.all(20),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text(state,style:Theme.of(context).textTheme.titleLarge),if(_status?['id']!=null)Text('Attempt: '+_status!['id'].toString()),
          const Text('Cetak fisik tidak terverifikasi oleh transport.'),if(['uncertain','sent_unverified'].contains(state))FilledButton(onPressed:_busy?null:_ack,child:const Text('Akui setelah pemeriksaan fisik')),
        ]))),if(_busy)const LinearProgressIndicator(),if(_error!=null)Text(_error!),
        const Text('Jurnal memblokir percobaan yang tidak pasti setelah aplikasi berhenti. Tidak ada pengiriman ulang otomatis; cetak ulang hanya dari tindakan operator biasa setelah pemeriksaan.'),
      ])));
  }
}
