import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../services/chunked_journal_envelope.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/portable_journal.dart';
import '../../services/portable_journal_archive.dart';

class JournalRecoveryScreen extends StatefulWidget{
  const JournalRecoveryScreen({super.key,required this.api,required this.scope});
  final ApiService api;
  final CheckoutScope scope;
  @override State<JournalRecoveryScreen> createState()=>_JournalRecoveryScreenState();
}
class _JournalRecoveryScreenState extends State<JournalRecoveryScreen>{
  final _bundle=TextEditingController(),_key=TextEditingController();
  late final int _session=widget.api.sessionEpoch;
  bool _busy=false;
  Map<String,String>? _export;
  String? _message;
  bool get _valid=>mounted&&widget.api.origin==widget.scope.origin&&widget.api.sessionEpoch==_session&&widget.api.isAuthenticated;
  @override void dispose(){_bundle.dispose();_key.dispose();_export=null;super.dispose();}
  Future<void> _run(bool export,{bool archive=false,bool large=false})async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_message=null;_export=null;});
    try{
      if(export){
        final value=archive?await PortableJournalArchive.exportAll(widget.scope,large:large):await PortableJournal.exportPending(widget.scope);
        if(_valid)setState(()=>_export=value);
      }else{
        if(_bundle.text.trim().startsWith(PortableJournalArchive.prefix)||_bundle.text.trim().startsWith(ChunkedJournalEnvelope.prefix)){
          final result=await PortableJournalArchive.restoreAll(widget.scope,widget.api,_session,_bundle.text.trim(),_key.text.trim());
          if(_valid)setState((){_message='Arsip diverifikasi: '+result['inserted'].toString()+' baru, '+result['updated'].toString()+' diperbarui, '+result['existing'].toString()+' sudah ada. Pending: '+result['pending'].toString()+'. Tidak ada transaksi dikirim.';_bundle.clear();_key.clear();});
          return;
        }
        final state=await PortableJournal.restore(widget.scope,widget.api,_session,_bundle.text.trim(),_key.text.trim());
        if(_valid)setState((){_message=state=='confirmed'?'Bukti terminal cocok dengan server dan telah disimpan.':'Server belum memiliki bukti. Intent asli dipulihkan sebagai tertunda, tidak dikirim ulang otomatis.';_bundle.clear();_key.clear();});
      }
    }catch(_){if(_valid)setState(()=>_message='Recovery tidak berhasil. Periksa kunci, akun, koneksi dan histori. Tidak ada transaksi baru dikirim.');}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  @override Widget build(BuildContext context){
    final allowed=_valid&&!_busy;
    return PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Recovery jurnal')),body:SafeArea(child:ListView(padding:const EdgeInsets.all(20),children:[
      Text('Recovery intent dan arsip akun',style:Theme.of(context).textTheme.headlineSmall),
      const Text('WePOS by WFS Project · AES-GCM. Simpan bundle terenkripsi dan kunci secara terpisah. Jangan bagikan kunci. Hanya akun/toko/server yang sama dapat merekonsiliasi.'),
      const SizedBox(height:16),
      FilledButton.icon(onPressed:allowed?()=>_run(true):null,icon:const Icon(Icons.lock_outline),label:const Text('Buat salinan pemulihan')),
      OutlinedButton.icon(onPressed:allowed?()=>_run(true,archive:true):null,icon:const Icon(Icons.inventory_2_outlined),label:const Text('Buat arsip seluruh jurnal akun')),
      OutlinedButton.icon(onPressed:allowed?()=>_run(true,archive:true,large:true):null,icon:const Icon(Icons.archive_outlined),label:const Text('Buat arsip WA2 kapasitas besar')),
      const Text('WA1: 100 record/240 KB. WA2: 1.000 record/8 MiB data, chunk terenkripsi. Tidak ada pemotongan histori.'),
      if(_export!=null&&_valid)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
        const Text('Bundle terenkripsi'),if(_export!['bundle']!.startsWith(ChunkedJournalEnvelope.prefix))...[
          Text('WA2 · '+_export!['bundle']!.length.toString()+' karakter'),
          OutlinedButton(onPressed:()async{await Clipboard.setData(ClipboardData(text:_export!['bundle']!));if(mounted)ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content:Text('Bundle terenkripsi disalin. Simpan secara aman.')));},child:const Text('Salin bundle WA2')),
        ]else SelectableText(_export!['bundle']!),const Divider(),
        const Text('Kunci pemulihan rahasia (simpan terpisah)'),SelectableText(_export!['key']!),
        OutlinedButton(onPressed:()=>setState(()=>_export=null),child:const Text('Sembunyikan salinan')),
      ]))),
      const SizedBox(height:20),Text('Impor dan periksa server',style:Theme.of(context).textTheme.titleLarge),
      TextField(controller:_bundle,enabled:allowed,maxLength:ChunkedJournalEnvelope.maxBundleChars,maxLines:4,decoration:const InputDecoration(labelText:'Bundle WP1 / WA1 / WA2')),
      TextField(controller:_key,enabled:allowed,obscureText:true,enableSuggestions:false,autocorrect:false,maxLength:44,decoration:const InputDecoration(labelText:'Kunci pemulihan')),
      FilledButton(onPressed:allowed?()=>_run(false):null,child:const Text('Verifikasi dan pulihkan')),
      if(_busy)const LinearProgressIndicator(),
      if(_message!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:Text(_message!))),
      const Text('Tidak menghapus jurnal asal. Bila perangkat lama masih aktif, jangan lakukan transaksi baru sebelum rekonsiliasi. Tidak memperbaiki database yang kehilangan kunci perangkat.')
    ]))));
  }
}
