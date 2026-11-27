import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';
import 'package:flutter/services.dart';
import 'chunked_journal_envelope.dart';
import 'checkout_outbox.dart';

/// WA3 binary framing; every frame is independently AEAD authenticated with archive ID, scope and sequence.
class StreamJournalFile {
  static const magic='WA3:';
  static const maxBytes=64*1024*1024, maxRecords=5000, maxPlain=260000;
  static const _channel=MethodChannel('wepos/financial-journal');
  static Future<void> write(File file,CheckoutScope scope,Uint8List key,Stream<Map<String,dynamic>> records)async{
    if(key.length!=32)throw const FormatException('Key');
    final id=base64UrlEncode(ChunkedJournalEnvelope.randomBytes(24));
    final out=await file.open(mode:FileMode.writeOnly);
    var seq=0,bytes=4;
    Future<void> frame(String kind,Map<String,dynamic> data)async{
      final plain=Uint8List.fromList(utf8.encode(jsonEncode({'v':3,'archive':id,'seq':seq,'kind':kind,
        'origin':scope.origin.toString(),'store_id':scope.storeId,'user_id':scope.userId,'data':data})));
      try{
        if(plain.length>maxPlain)throw const FormatException('Frame too large');
        final cipher=await _channel.invokeMethod<Uint8List>('portableSeal',{'key':key,'data':plain});
        if(cipher==null||cipher.length!=plain.length+28||bytes+4+cipher.length>maxBytes)throw StateError('Archive size or seal');
        final size=ByteData(4)..setUint32(0,cipher.length,Endian.big);
        await out.writeFrom(size.buffer.asUint8List());await out.writeFrom(cipher);bytes+=4+cipher.length;seq++;
      }finally{plain.fillRange(0,plain.length,0);}
    }
    try{
      await out.writeString(magic);await frame('header',{'format':'wepos-stream-journal'});
      await for(final r in records){
        if(seq>maxRecords)throw StateError('Record limit');
        await frame('record',r);
      }
      if(seq<2)throw StateError('Empty archive');
      await frame('footer',{'count':seq-1});await out.flush();
    }finally{await out.close();}
  }
  static Stream<Map<String,dynamic>> read(File file,CheckoutScope scope,Uint8List key)async*{
    if(key.length!=32||await file.length()>maxBytes)throw const FormatException('Archive bound');
    final input=await file.open();
    String? id;var seq=0;
    try{
      if(ascii.decode(await input.read(4))!=magic)throw const FormatException('Archive magic');
      while(true){
        final prefix=await input.read(4);
        if(prefix.length!=4)throw const FormatException('Missing authenticated footer');
        final n=ByteData.sublistView(prefix).getUint32(0,Endian.big);
        if(n<29||n>maxPlain+28||seq>maxRecords+1)throw const FormatException('Frame bounds');
        final cipher=await input.read(n);
        if(cipher.length!=n)throw const FormatException('Truncated frame');
        final plain=await _channel.invokeMethod<Uint8List>('portableOpen',{'key':key,'data':cipher});
        if(plain==null||plain.length!=n-28)throw const FormatException('Frame authentication');
        Map data;
        try{final decoded=jsonDecode(utf8.decode(plain));if(decoded is! Map)throw const FormatException('Frame');data=decoded;}
        finally{plain.fillRange(0,plain.length,0);}
        if(data['v']!=3||data['seq']!=seq||data['archive'] is! String||data['origin']!=scope.origin.toString()||
            data['store_id']!=scope.storeId||data['user_id']!=scope.userId||data['data'] is! Map)throw const FormatException('Frame identity');
        id??=data['archive'] as String;
        if(id!=data['archive']||base64Url.decode(id).length!=24)throw const FormatException('Archive identity');
        final content=Map<String,dynamic>.from(data['data'] as Map);
        if(seq==0){if(data['kind']!='header'||content['format']!='wepos-stream-journal')throw const FormatException('Header');}
        else if(data['kind']=='footer'){
          if(seq<2||content['count']!=seq-1||await input.readByte()!=-1)throw const FormatException('Footer or trailing bytes');
          return;
        }else{
          if(data['kind']!='record'||seq>maxRecords)throw const FormatException('Record sequence');
          yield content;
        }
        seq++;
      }
    }finally{await input.close();}
  }
}
