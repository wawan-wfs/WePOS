import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

/// Read-only paged history plus explicit acknowledgement. Never sends print bytes.
class PrintRecoveryScreen extends StatefulWidget {
  const PrintRecoveryScreen({super.key});
  @override State<PrintRecoveryScreen> createState()=>_PrintRecoveryScreenState();
}
class _PrintRecoveryScreenState extends State<PrintRecoveryScreen>{
  static const _channel=MethodChannel('wepos/printer');
  List<Map<String,dynamic>> _rows=[];
  int? _before;
  bool _busy=false;
  String? _error;
  @override void initState(){super.initState();_load();}
  Future<void> _load({bool more=false})async{
    if(_busy||(more&&_before==null))return;
    setState((){_busy=true;_error=null;});
    try{
      final data=await _channel.invokeMapMethod<String,dynamic>('printJournalHistory',{'limit':30,if(more)'before':_before});
      if(data==null||data['rows'] is! List)throw const FormatException('History unavailable');
      final rows=(data['rows'] as List).map((r)=>Map<String,dynamic>.from(r as Map)).toList();
      final cursor=data['next_before'] as int;
      if(mounted)setState((){_rows=more?[..._rows,...rows]:rows;_before=data['has_more']==true&&cursor>0?cursor:null;});
    }catch(_){if(mounted)setState(()=>_error='Jurnal printer tidak tersedia pada perangkat ini.');}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _ack(Map<String,dynamic> row)async{
    final id=row['id'];if(id is! String||_busy)return;
    final ok=await showDialog<bool>(context:context,builder:(c)=>AlertDialog(title:const Text('Periksa struk fisik'),content:const Text('Pengakuan ini hanya membuka blokir percobaan yang telah Anda periksa. Bukan bukti cetak dan tidak mengirim ulang struk.'),actions:[TextButton(onPressed:()=>Navigator.pop(c,false),child:const Text('Batal')),FilledButton(onPressed:()=>Navigator.pop(c,true),child:const Text('Sudah diperiksa'))]));
    if(ok!=true||!mounted||_busy)return;setState(()=>_busy=true);
    try{await _channel.invokeMethod<bool>('ackPrintAttempt',{'id':id});}
    catch(_){if(mounted)setState(()=>_error='Percobaan belum dapat diakui.');return;}
    finally{if(mounted)setState(()=>_busy=false);}
    if(mounted)await _load();
  }
  @override Widget build(BuildContext context){
    final theme=Theme.of(context);
    return Scaffold(appBar:AppBar(title:const Text('Recovery printer'),actions:[IconButton(tooltip:'Muat ulang',onPressed:_busy?null:()=>_load(),icon:const Icon(Icons.refresh))]),
      body:SafeArea(child:Column(children:[
        Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text('Histori percobaan cetak',style:theme.textTheme.headlineSmall),
          const Text('WePOS by WFS Project · metadata lokal · tanpa isi struk'),
          const SizedBox(height:8),const Text('Transport tidak membuktikan cetak fisik. Tidak ada retry otomatis. Jurnal menyimpan hingga 100.000 percobaan tanpa penghapusan otomatis.'),
          if(_error!=null)Text(_error!,style:TextStyle(color:theme.colorScheme.error)),
        ])),
        if(_busy)const LinearProgressIndicator(),
        Expanded(child:ListView.builder(padding:const EdgeInsets.symmetric(horizontal:16),itemCount:_rows.length+1,itemBuilder:(c,i){
          if(i==_rows.length)return _before!=null?OutlinedButton(onPressed:_busy?null:()=>_load(more:true),child:const Text('Muat histori sebelumnya')):Padding(padding:const EdgeInsets.all(16),child:Text(_rows.isEmpty?'Belum ada percobaan.':'Akhir histori.'));
          final r=_rows[i],state=r['state'].toString();final time=DateTime.fromMillisecondsSinceEpoch(r['created_at'] as int).toLocal();
          return Card(child:ListTile(leading:Icon(state=='uncertain'?Icons.warning_amber:Icons.receipt_long_outlined),title:Text(state),subtitle:Text(time.toString()+'\n'+r['id'].toString()),isThreeLine:true,
            trailing:['uncertain','sent_unverified'].contains(state)?TextButton(onPressed:_busy?null:()=>_ack(r),child:const Text('Akui')):null));
        }))
      ])));
  }
}
