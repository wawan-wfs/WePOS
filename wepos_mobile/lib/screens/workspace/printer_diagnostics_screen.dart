import 'package:flutter/material.dart';
import '../../services/print_service.dart';

/// Device-local diagnostics. Never prints, connects automatically or posts a sale.
class PrinterDiagnosticsScreen extends StatefulWidget {
  const PrinterDiagnosticsScreen({super.key});
  @override State<PrinterDiagnosticsScreen> createState()=>_PrinterDiagnosticsScreenState();
}
class _PrinterDiagnosticsScreenState extends State<PrinterDiagnosticsScreen>{
  final _printer=PrintService();
  Map<String,dynamic>? _report;
  List<PrinterDevice> _devices=[];
  bool _busy=false;
  String? _message;
  @override void initState(){super.initState();_run(_refresh);}
  Future<void> _refresh()async{
    final result=await _printer.diagnostics();
    if(mounted)_report=result;
  }
  Future<void> _run(Future<void> Function() action)async{
    if(_busy||!mounted)return;
    setState((){_busy=true;_message=null;});
    try{await action();}
    catch(_){if(mounted){_report=null;_devices=[];_message='Diagnostik tidak dapat dikonfirmasi.';}}
    finally{if(mounted)setState(()=>_busy=false);}
  }
  Future<void> _scan()=>_run(()async{
    final result=await _printer.scanDevices();
    if(!mounted)return;
    _devices=result;
    await _refresh();
    if(result.isEmpty)_message='Tidak ada perangkat yang terdaftar atau akses Bluetooth tidak tersedia.';
  });
  Future<void> _connect(PrinterDevice device)async{
    final yes=await showDialog<bool>(context:context,builder:(ctx)=>AlertDialog(
      title:const Text('Ubah printer terpilih?'),content:Text(device.name+' — tidak mengirim data cetak.'),
      actions:[TextButton(onPressed:()=>Navigator.pop(ctx,false),child:const Text('Batal')),
        FilledButton(onPressed:()=>Navigator.pop(ctx,true),child:const Text('Hubungkan'))]));
    if(yes!=true||!mounted)return;
    await _run(()async{
      final ok=await _printer.connect(device);
      await _refresh();
      if(mounted)_message=ok?'Koneksi dilaporkan berhasil; cetakan fisik belum diuji.':'Koneksi tidak berhasil.';
    });
  }
  Widget _fact(String title,String value,IconData icon)=>ListTile(leading:Icon(icon),title:Text(title),subtitle:Text(value));
  @override Widget build(BuildContext context){
    final r=_report;
    return PopScope(canPop:!_busy,child:Scaffold(
      appBar:AppBar(title:const Text('Diagnostik printer'),actions:[
        IconButton(onPressed:_busy?null:()=>_run(_refresh),icon:const Icon(Icons.refresh),tooltip:'Periksa ulang')]),
      body:SafeArea(child:ListView(padding:const EdgeInsets.all(16),children:[
        Card(child:Padding(padding:const EdgeInsets.all(20),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
          Text('Kesiapan printer',style:Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height:8),
          const Text('Pemeriksaan lokal Bluetooth, tanpa order, data pelanggan, atau pembayaran. Koneksi tidak membuktikan cetakan berhasil.'),
          if(_busy)const Padding(padding:EdgeInsets.symmetric(vertical:12),child:LinearProgressIndicator()),
          if(_message!=null)Text(_message!),
        ]))),
        if(r!=null)Card(child:Column(children:[
          _fact('Android SDK',r['sdk']?.toString()??'Tidak diketahui',Icons.phone_android),
          _fact('Izin Bluetooth',r['permission_granted']==true?'Diizinkan':'Belum tersedia',Icons.security),
          _fact('Printer tersimpan',r['saved_printer']?.toString()??'Belum dipilih',Icons.print_outlined),
          _fact('Koneksi',r['connected']==true?'Terhubung menurut native bridge':'Belum terkonfirmasi',Icons.bluetooth),
          _fact('Cetak fisik','Belum diuji',Icons.receipt_long),
        ])),
        const SizedBox(height:12),
        OutlinedButton.icon(onPressed:_busy?null:()=>_run(()async{await _printer.requestBluetoothPermissions();await _refresh();}),
          icon:const Icon(Icons.security),label:const Text('Periksa / minta izin')),
        FilledButton.icon(onPressed:_busy?null:_scan,icon:const Icon(Icons.search),label:const Text('Daftar perangkat terpasang')),
        OutlinedButton.icon(onPressed:_busy?null:()=>_run(()async{await _printer.disconnect();await _refresh();}),
          icon:const Icon(Icons.bluetooth_disabled),label:const Text('Putus koneksi')),
        const SizedBox(height:16),
        Text('Perangkat Bluetooth',style:Theme.of(context).textTheme.titleMedium),
        for(final device in _devices)Card(child:ListTile(leading:const Icon(Icons.print_outlined),
          title:Text(device.name),trailing:TextButton(onPressed:_busy?null:()=>_connect(device),child:const Text('Hubungkan')))),
        const SizedBox(height:12),
        const Text('Untuk menguji cetakan gunakan salinan struk server dengan konfirmasi eksplisit. Jangan mengulang cetak jika kertas sudah keluar.'),
      ]))));
  }
}
