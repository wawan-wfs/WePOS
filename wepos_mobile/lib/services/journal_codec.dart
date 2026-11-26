import 'dart:convert';
import 'dart:typed_data';
import 'package:flutter/services.dart';

/// Authenticated payload/receipt envelope. Indexed scope and state remain visible.
/// No key bytes cross the platform channel; missing native key is a hard failure.
class JournalCodec {
  static const _channel=MethodChannel('wepos/financial-journal');
  static const _prefix='WJ1:';
  static const _metadata=['request_key','origin','store_id','user_id','created_at','state'];
  static List<String> fields(String table)=>switch(table){
    'checkout_outbox'=>['payload','receipt'],
    'operations'=>['epoch','operation','receipt'],
    _=>throw const FormatException('Unknown journal table'),
  };
  static Uint8List aad(String table,Map row){
    fields(table);
    if(row['request_key'] is! String||row['origin'] is! String||row['store_id'] is! int||
      row['user_id'] is! int||row['created_at'] is! String||!['pending','confirmed'].contains(row['state'])){
      throw const FormatException('Invalid journal scope');
    }
    return Uint8List.fromList(utf8.encode(jsonEncode(['wepos-journal-v1',table,..._metadata.map((k)=>row[k])])));
  }
  static Future<void> ensure({required bool create})async{
    if(await _channel.invokeMethod<bool>('ensure',{'create':create})!=true)throw StateError('Journal key unavailable');
  }
  static void validate(String table,Map row){
    for(final f in fields(table)){
      if(f=='receipt'){
        if(row['state']=='pending'?(row[f]!=null):(row[f] is! String||jsonDecode(row[f] as String) is! Map)){
          throw const FormatException('Invalid receipt state');
        }
      }else if(row[f] is! String||(row[f] as String).isEmpty){throw const FormatException('Invalid journal value');}
    }
    if(table=='checkout_outbox'){
      final p=jsonDecode(row['payload'] as String);
      if(p is! Map||p['request_key']!=row['request_key'])throw const FormatException('Invalid intent identity');
    }
    if(row['receipt']!=null){
      final r=jsonDecode(row['receipt'] as String) as Map;
      if(r['request_key']!=row['request_key']||r['store_id']!=row['store_id']||r['user_id']!=row['user_id']){
        throw const FormatException('Invalid receipt identity');
      }
    }
  }
  static Future<Map<String,Object?>> sealRow(String table,Map row)async{
    final binding=aad(table,row);validate(table,row);
    final content=Uint8List.fromList(utf8.encode(jsonEncode({for(final k in fields(table))k:row[k]})));
    final sealed=await _channel.invokeMethod<Uint8List>('seal',{'aad':binding,'data':content});
    if(sealed==null||sealed.length!=content.length+28)throw StateError('Journal seal failed');
    return {for(final k in _metadata)k:row[k] as Object?,
      for(final f in fields(table))f:f=='receipt'?null:'',
      'sealed':_prefix+base64Encode(sealed)};
  }
  static Future<Map<String,dynamic>> openRow(String table,Map row)async{
    final raw=row['sealed'];
    if(raw is! String||!raw.startsWith(_prefix)||raw.length>350000)throw const FormatException('Journal envelope missing');
    for(final f in fields(table)){
      if(row[f]!=(f=='receipt'?null:''))throw const FormatException('Plaintext journal residue');
    }
    final plain=await _channel.invokeMethod<Uint8List>('open',{'aad':aad(table,row),'data':base64Decode(raw.substring(_prefix.length))});
    if(plain==null)throw StateError('Journal open failed');
    final content=jsonDecode(utf8.decode(plain));
    if(content is! Map||content.length!=fields(table).length||!fields(table).every(content.containsKey))throw const FormatException('Invalid journal envelope');
    final result=<String,dynamic>{for(final k in _metadata)k:row[k],for(final k in fields(table))k:content[k]};
    validate(table,result);return result;
  }
}
