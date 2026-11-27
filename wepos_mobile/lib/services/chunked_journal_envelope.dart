import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';
import 'package:flutter/services.dart';

/// WA2 encrypts independent bounded chunks. All chunk identities and counts are
/// authenticated inside the plaintext. No plaintext is written to disk.
class ChunkedJournalEnvelope {
  static const prefix='WA2:';
  static const maxBytes=8*1024*1024;
  static const chunkBytes=180000;
  static const maxChunks=47;
  static const maxBundleChars=16500000;
  static const _channel=MethodChannel('wepos/financial-journal');
  static Uint8List randomBytes(int count){
    final rng=Random.secure();
    return Uint8List.fromList(List.generate(count,(_)=>rng.nextInt(256)));
  }
  static Future<String> seal(Uint8List bytes,Uint8List key)async{
    if(bytes.isEmpty||bytes.length>maxBytes||key.length!=32)throw const FormatException('Archive bounds');
    final archive=base64UrlEncode(randomBytes(24));
    final count=(bytes.length+chunkBytes-1)~/chunkBytes;
    if(count>maxChunks)throw const FormatException('Chunk limit');
    final chunks=<String>[];
    for(var i=0;i<count;i++){
      final start=i*chunkBytes,end=min(start+chunkBytes,bytes.length);
      final plain=Uint8List.fromList(utf8.encode(jsonEncode({'v':2,'archive':archive,'index':i,'count':count,'length':bytes.length,
        'data':base64UrlEncode(Uint8List.sublistView(bytes,start,end))})));
      try{
        final cipher=await _channel.invokeMethod<Uint8List>('portableSeal',{'key':key,'data':plain});
        if(cipher==null||cipher.length!=plain.length+28)throw StateError('Chunk encryption failed');
        chunks.add(base64UrlEncode(cipher));
      }finally{plain.fillRange(0,plain.length,0);}
    }
    final bundle=prefix+jsonEncode(chunks);
    if(bundle.length>maxBundleChars)throw const FormatException('Bundle limit');
    return bundle;
  }
  static Future<Uint8List> open(String bundle,Uint8List key)async{
    if(!bundle.startsWith(prefix)||bundle.length>maxBundleChars||key.length!=32)throw const FormatException('Archive bounds');
    final chunks=jsonDecode(bundle.substring(prefix.length));
    if(chunks is! List||chunks.isEmpty||chunks.length>maxChunks)throw const FormatException('Invalid chunks');
    Uint8List? output;String? archive;var offset=0;
    try{
      for(var i=0;i<chunks.length;i++){
        final raw=chunks[i];if(raw is! String||raw.length>350000)throw const FormatException('Invalid chunk');
        final plain=await _channel.invokeMethod<Uint8List>('portableOpen',{'key':key,'data':base64Url.decode(raw)});
        if(plain==null)throw const FormatException('Chunk decrypt failed');
        try{
          final decoded=jsonDecode(utf8.decode(plain));
          if(decoded is! Map||decoded['v']!=2||decoded['archive'] is! String||decoded['index']!=i||decoded['count']!=chunks.length||
            decoded['length'] is! int||decoded['length']<1||decoded['length']>maxBytes||decoded['data'] is! String)
            throw const FormatException('Invalid authenticated chunk identity');
          final length=decoded['length'] as int;
          if((length+chunkBytes-1)~/chunkBytes!=chunks.length)throw const FormatException('Invalid authenticated count');
          archive??=decoded['archive'] as String;
          if(archive!=decoded['archive']||base64Url.decode(archive).length!=24)throw const FormatException('Archive mix');
          output??=Uint8List(length);
          if(output.length!=length)throw const FormatException('Archive length conflict');
          final data=base64Url.decode(decoded['data'] as String);
          try{
            if(data.length!=min(chunkBytes,length-offset)||data.isEmpty)throw const FormatException('Chunk size mismatch');
            output.setRange(offset,offset+data.length,data);offset+=data.length;
          }finally{data.fillRange(0,data.length,0);}
        }finally{plain.fillRange(0,plain.length,0);}
      }
      if(output==null||offset!=output.length)throw const FormatException('Incomplete archive');
      return output;
    }catch(_){if(output!=null)output.fillRange(0,output.length,0);rethrow;}
  }
}
