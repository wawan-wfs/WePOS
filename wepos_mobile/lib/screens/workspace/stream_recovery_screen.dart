import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/stream_journal_archive.dart';

class StreamRecoveryScreen extends StatefulWidget{
  const StreamRecoveryScreen({super.key,required this.api,required this.scope});
  final ApiService api;final CheckoutScope scope;
  @override State<StreamRecoveryScreen> createState()=>_StreamRecoveryScreenState();
}
class _StreamRecoveryScreenState extends State<StreamRecoveryScreen>{
  static const _file=MethodChannel('wepos/archive-file');
  late final int _epoch=widget.api.sessionEpoch;
  final _key=TextEditingController();
  String? _exportPath,_exportKey,_importPath,_message;bool _busy=false;
  bool get valid=>mounted&&widget.api.origin==widget.scope.origin&&widget.api.sessionEpoch==_epoch&&widget.api.isAuthenticated;
  Future<void> _run(String action)async{
    if(_busy||!valid)return;setState((){_busy=true;_message=null;});
    try{
      if(action=='export'){
        await StreamJournalArchive.discard(_exportPath);_exportPath=null;_exportKey=null;
        final r=await StreamJournalArchive.export(widget.scope,widget.api,_epoch);
        if(!valid){await StreamJournalArchive.discard(r['path']);return;}
        _exportPath=r['path'];_exportKey=r['key'];_message='WA3 terenkripsi siap disimpan; simpan kunci terpisah.';
      }else if(action=='save'){
        final saved=await _file.invokeMethod<bool>('saveStream',{'path':_exportPath});
        if(valid&&saved==true)_message='Dokumen terenkripsi disimpan. Kunci tidak ikut disimpan.';
      }else if(action=='open'){
        final path=await _file.invokeMethod<String>('openStream');
        if(!valid){await StreamJournalArchive.discard(path);return;}
        if(path!=null){await StreamJournalArchive.discard(_importPath);_importPath=path;_message='File dipilih; belum diautentikasi.';}
      }else{
        final result=await StreamJournalArchive.restore(_importPath!,_key.text.trim(),widget.scope,widget.api,_epoch);
        if(valid){
          _message='Recovery atomik selesai: '+result.toString()+'. Tidak ada transaksi baru dikirim.';
          await StreamJournalArchive.discard(_importPath);_importPath=null;_key.clear();
        }
      }
    }catch(_){if(valid)_message='Operasi belum berhasil. Periksa kapasitas, kunci, akun dan server. Tidak ada transaksi baru dikirim.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override void dispose(){_key.dispose();unawaited(StreamJournalArchive.discard(_exportPath));unawaited(StreamJournalArchive.discard(_importPath));_exportKey=null;super.dispose();}
  @override Widget build(BuildContext context){
    final enabled=valid&&!_busy;
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Arsip streaming WA3')),body:SafeArea(child:ListView(padding:const EdgeInsets.all(20),children:[
      Text('Recovery kapasitas besar',style:Theme.of(context).textTheme.headlineSmall),
      const Text('WePOS by WFS Project · 5.000 record / 64 MiB ciphertext. Setiap frame dan footer diautentikasi. Impor tidak mengirim transaksi.'),
      const SizedBox(height:16),FilledButton.icon(onPressed:enabled?()=>_run('export'):null,icon:const Icon(Icons.archive_outlined),label:const Text('Buat WA3 dari jurnal akun')),
      if(_exportKey!=null&&valid)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
        FilledButton(onPressed:enabled?()=>_run('save'):null,child:const Text('Simpan dokumen WA3')),const Text('Kunci rahasia (simpan terpisah)'),SelectableText(_exportKey!),
      ]))),
      const Divider(height:32),OutlinedButton.icon(onPressed:enabled?()=>_run('open'):null,icon:const Icon(Icons.folder_open),label:Text(_importPath==null?'Pilih WA3':'Ganti file WA3')),
      TextField(controller:_key,enabled:enabled,obscureText:true,autocorrect:false,enableSuggestions:false,maxLength:44,decoration:const InputDecoration(labelText:'Kunci pemulihan')),
      FilledButton(onPressed:enabled&&_importPath!=null?()=>_run('restore'):null,child:const Text('Autentikasi dan pulihkan atomik')),
      if(_busy)const LinearProgressIndicator(),if(_message!=null)Text(_message!),
      const Text('Rekonsiliasi server dapat memerlukan beberapa menit karena rate limit. Jangan matikan aplikasi atau membuat transaksi baru selama recovery.'),
    ])))));
  }
}
