import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';
import 'package:flutter/services.dart';
import 'api_service.dart';
import 'checkout_outbox.dart';
import 'financial_journal_db.dart';
import 'journal_codec.dart';
import 'portable_journal.dart';
import 'chunked_journal_envelope.dart';

/// Complete scoped snapshot within explicit bounds. No truncation, no deletion, no send.
class PortableJournalArchive {
  static const _channel=MethodChannel('wepos/financial-journal');
  static const prefix='WA1:';
  static const maxRecords=100;
  static const maxLargeRecords=1000;
  static const maxPlainBytes=240000;
  static const _scope='origin=? AND store_id=? AND user_id=?';
  static bool _validSession(CheckoutScope scope,ApiService api,int session)=>
      api.origin==scope.origin&&api.sessionEpoch==session&&api.isAuthenticated;
  static String identity(String table,Map row)=>table+':'+row['request_key'].toString();

  static dynamic _canonical(dynamic value){
    if(value is Map){
      final keys=value.keys.map((k)=>k as String).toList()..sort();
      return {for(final key in keys)key:_canonical(value[key])};
    }
    if(value is List)return value.map(_canonical).toList();
    return value;
  }
  static bool sameReceipt(Map a,Map b){
    final x=Map<String,dynamic>.from(a)..remove('replayed');
    final y=Map<String,dynamic>.from(b)..remove('replayed');
    return jsonEncode(_canonical(x))==jsonEncode(_canonical(y));
  }
  static void validateRecord(String table,Map row,CheckoutScope scope){
    if(!['pending','confirmed'].contains(row['state']))throw const FormatException('Invalid archive state');
    JournalCodec.validate(table,row);
    PortableJournal.validate(table,{...row,'state':'pending','receipt':null},scope);
    if(row['state']=='confirmed'&&!PortableJournal.receiptMatches(table,scope,row,jsonDecode(row['receipt'] as String) as Map))
      throw const FormatException('Invalid archive receipt');
  }
  static List<Map<String,dynamic>> validateArchive(Map data,CheckoutScope scope,{int limit=maxRecords}){
    if(data['version']!=1||data['origin']!=scope.origin.toString()||data['store_id']!=scope.storeId||data['user_id']!=scope.userId||
      data['records'] is! List||data['count'] is! int||data['count']!=(data['records'] as List).length||
      data['count']<1||data['count']>limit)throw const FormatException('Invalid archive scope or count');
    final result=<Map<String,dynamic>>[];final seen=<String>{};var pending=0;
    for(final item in data['records'] as List){
      if(item is! Map||item['table'] is! String||item['row'] is! Map)throw const FormatException('Invalid archive record');
      final table=item['table'] as String,row=Map<String,dynamic>.from(item['row'] as Map);
      validateRecord(table,row,scope);
      if(!seen.add(identity(table,row)))throw const FormatException('Duplicate archive record');
      if(row['state']=='pending'&&++pending>1)throw const FormatException('Multiple pending intents');
      result.add({'table':table,'row':row});
    }
    return result;
  }
  static Future<Map<String,String>> exportAll(CheckoutScope scope,{bool large=false})async{
    final limit=large?maxLargeRecords:maxRecords;
    final db=await FinancialJournalDb.instance.database;
    final byteLimit=large?ChunkedJournalEnvelope.maxBytes:maxPlainBytes;
    final records=await db.transaction((tx)async{
      final result=<Map<String,dynamic>>[];
      var byteCount=0;
      for(final table in FinancialJournalDb.tables){
        String? cursor;
        while(true){
          final rows=await tx.query(table,where:cursor==null?_scope:_scope+' AND request_key>?',
            whereArgs:[...scope.args,if(cursor!=null)cursor],orderBy:'request_key',limit:25);
          if(rows.isEmpty)break;
          if(result.length+rows.length>limit)throw StateError('Archive record limit exceeded; nothing exported');
          for(final raw in rows){
            final row=await JournalCodec.openRow(table,raw);validateRecord(table,row,scope);
            final item={'table':table,'row':row};
            byteCount+=utf8.encode(jsonEncode(item)).length+1;
            if(byteCount>byteLimit)throw StateError('Archive size exceeded; nothing exported');
            result.add(item);
          }
          cursor=rows.last['request_key'] as String;
          if(rows.length<25)break;
        }
      }
      return result;
    });
    final manifest={'version':1,'origin':scope.origin.toString(),'store_id':scope.storeId,'user_id':scope.userId,'count':records.length,'records':records};
    validateArchive(manifest,scope,limit:limit);
    final bytes=Uint8List.fromList(utf8.encode(jsonEncode(manifest)));
    if(bytes.length>(large?ChunkedJournalEnvelope.maxBytes:maxPlainBytes)){bytes.fillRange(0,bytes.length,0);throw StateError('Archive size exceeded; nothing exported');}
    final rng=Random.secure(),key=Uint8List.fromList(List.generate(32,(_)=>rng.nextInt(256)));
    try{
      if(large)return {'bundle':await ChunkedJournalEnvelope.seal(bytes,key),'key':base64UrlEncode(key)};
      final cipher=await _channel.invokeMethod<Uint8List>('portableSeal',{'key':key,'data':bytes});
      if(cipher==null||cipher.length!=bytes.length+28)throw StateError('Archive seal failed');
      return {'bundle':prefix+base64UrlEncode(cipher),'key':base64UrlEncode(key)};
    }finally{bytes.fillRange(0,bytes.length,0);key.fillRange(0,key.length,0);}
  }
  static Future<Map<String,int>> restoreAll(CheckoutScope scope,ApiService api,int session,String bundle,String recoveryKey)async{
    final large=bundle.startsWith(ChunkedJournalEnvelope.prefix);
    if((!large&&!bundle.startsWith(prefix))||bundle.length>(large?ChunkedJournalEnvelope.maxBundleChars:350000)||recoveryKey.length!=44||!_validSession(scope,api,session))
      throw const FormatException('Invalid archive or session');
    final key=base64Url.decode(recoveryKey);
    if(key.length!=32)throw const FormatException('Invalid recovery key');
    Uint8List? plain;
    try{
      plain=large?await ChunkedJournalEnvelope.open(bundle,key):await _channel.invokeMethod<Uint8List>('portableOpen',{'key':key,'data':base64Url.decode(bundle.substring(prefix.length))});
      if(plain==null||plain.length>(large?ChunkedJournalEnvelope.maxBytes:maxPlainBytes))throw const FormatException('Archive open failed');
      final data=jsonDecode(utf8.decode(plain));
      if(data is! Map)throw const FormatException('Invalid archive');
      final records=validateArchive(data,scope,limit:large?maxLargeRecords:maxRecords);
      final targets=<Map<String,dynamic>>[];
      final batchSize=large?100:20;
      for(var i=0;i<records.length;i+=batchSize){
        if(!_validSession(scope,api,session))throw StateError('Session changed');
        final batch=records.skip(i).take(batchSize).toList();
        final result=await api.checkoutRequest('POST',large?'/journal/reconcile-archive':'/journal/reconcile',origin:scope.origin,epoch:session,data:{'records':[
          for(final r in batch){'table':r['table'],'request_key':r['row']['request_key']}
        ]});
        final response=result.data;
        if(response is! Map||response['read_only']!=true||response['store_id']!=scope.storeId||response['user_id']!=scope.userId||
          response['records'] is! List||(response['records'] as List).length!=batch.length)throw const FormatException('Invalid reconciliation result');
        for(var j=0;j<batch.length;j++){
          final item=batch[j],server=(response['records'] as List)[j];
          final table=item['table'] as String,row=Map<String,dynamic>.from(item['row'] as Map);
          if(server is! Map||server['table']!=table||server['request_key']!=row['request_key']||!server.containsKey('receipt'))
            throw const FormatException('Server identity mismatch');
          final receipt=server['receipt'];
          if(receipt==null){
            if(row['state']=='confirmed')throw StateError('Terminal archive receipt missing on server');
          }else{
            if(receipt is! Map||!PortableJournal.receiptMatches(table,scope,row,receipt))throw const FormatException('Server receipt mismatch');
            if(row['state']=='confirmed'&&!sameReceipt(jsonDecode(row['receipt'] as String) as Map,receipt))throw StateError('Terminal archive receipt differs');
            row['state']='confirmed';row['receipt']=jsonEncode(receipt);
          }
          targets.add({'table':table,'row':row});
        }
      }
      if(!_validSession(scope,api,session))throw StateError('Session changed');
      final db=await FinancialJournalDb.instance.database;
      return await db.transaction((tx)async{
        if(!_validSession(scope,api,session))throw StateError('Session changed');
        var inserted=0,updated=0,existing=0;
        // Resolve terminal evidence first so matching pending rows can be closed before admitting a pending intent.
        final ordered=[...targets.where((x)=>x['row']['state']=='confirmed'),...targets.where((x)=>x['row']['state']=='pending')];
        for(final item in ordered){
          final table=item['table'] as String,row=Map<String,dynamic>.from(item['row'] as Map);
          final rows=await tx.query(table,where:'request_key=?',whereArgs:[row['request_key']],limit:1);
          final stored=rows.isEmpty?null:await JournalCodec.openRow(table,rows.single);
          if(stored!=null){
            for(final k in ['request_key','origin','store_id','user_id','created_at',...JournalCodec.fields(table).where((f)=>f!='receipt')]){
              if(stored[k]!=row[k])throw StateError('Local archive identity differs');
            }
            if(stored['state']=='confirmed'){
              if(row['state']!='confirmed'||!sameReceipt(jsonDecode(stored['receipt'] as String) as Map,jsonDecode(row['receipt'] as String) as Map))throw StateError('Local terminal receipt differs');
              existing++;continue;
            }
            if(row['state']=='pending'){existing++;continue;}
          }else if(row['state']=='pending'){await FinancialJournalDb.assertFree(tx,scope.args);}
          final sealed=await JournalCodec.sealRow(table,row);
          if(!_validSession(scope,api,session))throw StateError('Session changed');
          if(stored==null){await tx.insert(table,sealed);inserted++;}
          else{
            if(await tx.update(table,sealed,where:"request_key=? AND state='pending'",whereArgs:[row['request_key']])!=1)throw StateError('Local intent changed');
            updated++;
          }
        }
        if(!_validSession(scope,api,session))throw StateError('Session changed');
        return {'inserted':inserted,'updated':updated,'existing':existing,'pending':targets.where((r)=>r['row']['state']=='pending').length};
      });
    }finally{key.fillRange(0,key.length,0);if(plain!=null)plain.fillRange(0,plain.length,0);}
  }
}
