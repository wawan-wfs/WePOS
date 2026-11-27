import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../services/api_service.dart';
import '../../services/print_service.dart';
import 'printer_diagnostics_screen.dart';

class ReceiptCopyScreen extends StatefulWidget{
  const ReceiptCopyScreen({super.key,required this.api,required this.origin,required this.epoch,required this.orderId});
  final ApiService api;
  final Uri origin;
  final int epoch,orderId;
  @override
  State<ReceiptCopyScreen> createState()=>_ReceiptCopyScreenState();
}
class _ReceiptCopyScreenState extends State<ReceiptCopyScreen>{
  final _printer=PrintService();
  int _width=32;
  bool _busy=false;
  String? _text,_status,_message;
  bool get _valid=>mounted&&widget.api.origin==widget.origin&&widget.api.sessionEpoch==widget.epoch;
  @override
  void initState(){super.initState();_load();}
  Future<void> _run(Future<void> Function() action)async{
    if(_busy||!_valid)return;
    setState((){_busy=true;_message=null;});
    try{await action();}
    catch(_){if(_valid)_message='Operasi belum berhasil; periksa koneksi atau printer.';}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _fresh()async{
    _text=null;_status=null;
    final r=await widget.api.checkoutRequest('GET','/workspace/orders/'+widget.orderId.toString()+'/receipt',
      origin:widget.origin,epoch:widget.epoch,queryParams:{'width':_width});
    if(!_valid)return;
    final body=r.data as Map;
    if(body['internal_copy']!=true||body['text'] is! String)throw const FormatException('Invalid receipt');
    _text=body['text'] as String;_status=body['payment_status'].toString();
  }
  Future<void> _load()=>_run(_fresh);
  Future<void> _connect()=>_run(()async{
    final devices=await _printer.scanDevices();
    if(!_valid)return;
    if(devices.isEmpty){_message='Tidak ada perangkat Bluetooth terpasang atau izin belum diberikan.';return;}
    final selected=await showDialog<PrinterDevice>(context:context,builder:(ctx)=>SimpleDialog(
      title:const Text('Pilih printer Bluetooth'),children:devices.map((d)=>SimpleDialogOption(
        onPressed:()=>Navigator.pop(ctx,d),child:Text(d.name))).toList()));
    if(selected==null||!_valid)return;
    _message=await _printer.connect(selected)?'Koneksi printer berhasil; belum ada cetakan.':'Koneksi printer gagal.';
  });
  Future<void> _print()=>_run(()async{
    await _fresh();
    if(!_valid||_text==null)return;
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:const Text('Cetak salinan?'),content:Text('Status terbaru: '+(_status??'—')+'. Ini salinan internal, bukan konfirmasi settlement bank.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Kirim ke printer'))]));
    if(yes!=true||!_valid)return;
    _message=await _printer.printServerCopy(_text!)?'Data dikirim ke koneksi printer. Periksa kertas; hasil fisik belum terverifikasi.':
      'Pengiriman gagal atau tidak terkonfirmasi. Periksa cetakan sebelum mengulang.';
  });
  @override
  Widget build(BuildContext context)=>PopScope(canPop:!_busy,child:Scaffold(appBar:AppBar(title:const Text('Salinan struk')),
    body:SafeArea(child:ListView(padding:const EdgeInsets.all(20),children:[
      Text('Pratinjau cetak',style:Theme.of(context).textTheme.headlineSmall),
      const Text('Data server terbaru, dengan status pembayaran dan refund. Tidak dicetak otomatis.'),
      const SizedBox(height:12),
      SegmentedButton<int>(segments:const [ButtonSegment(value:32,label:Text('32 kolom')),ButtonSegment(value:48,label:Text('48 kolom'))],
        selected:{_width},onSelectionChanged:_busy?null:(v){setState(()=>_width=v.first);_load();}),
      if(_busy)const LinearProgressIndicator(),
      if(_message!=null)Padding(padding:const EdgeInsets.all(12),child:Text(_message!)),
      if(_valid&&_text!=null)Card(child:Padding(padding:const EdgeInsets.all(16),child:SingleChildScrollView(
        scrollDirection:Axis.horizontal,child:SelectableText(_text!,style:const TextStyle(fontFamily:'monospace',fontSize:13))))),
      TextButton.icon(onPressed:_busy||!_valid?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>const PrinterDiagnosticsScreen())),icon:const Icon(Icons.info_outline),label:const Text('Diagnostik printer')),
      OutlinedButton.icon(onPressed:_busy||!_valid?null:_connect,icon:const Icon(Icons.bluetooth),label:const Text('Pilih printer')),
      FilledButton.icon(onPressed:_busy||!_valid||_text==null?null:_print,icon:const Icon(Icons.print),label:const Text('Cetak salinan server')),
      OutlinedButton.icon(onPressed:_busy||!_valid||_text==null?null:()=>_run(()async{
        await _fresh();if(_valid&&_text!=null){await Clipboard.setData(ClipboardData(text:_text!));_message='Salinan terbaru disalin.';}
      }),icon:const Icon(Icons.copy),label:const Text('Salin teks')),
      TextButton(onPressed:_busy?null:_load,child:const Text('Muat ulang')),
    ]))));
}
