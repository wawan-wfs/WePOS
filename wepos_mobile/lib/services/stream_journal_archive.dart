import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';
import 'package:dio/dio.dart';
import 'package:path_provider/path_provider.dart';
import 'package:uuid/uuid.dart';
import 'api_service.dart';
import 'checkout_outbox.dart';
import 'chunked_journal_envelope.dart';
import 'financial_journal_db.dart';
import 'journal_codec.dart';
import 'portable_journal.dart';
import 'portable_journal_archive.dart';
import 'stream_journal_file.dart';

/// Streaming snapshot, read-only server reconciliation, then a single local transaction.
class StreamJournalArchive {
  static bool _running=false;
  static const _scope='origin=? AND store_id=? AND user_id=?';
  static void _session(CheckoutScope scope,ApiService api,int epoch){
    if(api.origin!=scope.origin||api.sessionEpoch!=epoch||!api.isAuthenticated)throw StateError('Session changed');
  }
  static Future<File> _file()async{
    final root=await getTemporaryDirectory();
    return File(root.path+'/wepos-wa3-'+const Uuid().v4()+'.wa3');
  }
  static Future<void> discard(String? path)async{
    if(path==null)return;
    final root=await getTemporaryDirectory();final f=File(path);
    if(await f.parent.resolveSymbolicLinks()==await root.resolveSymbolicLinks()&&RegExp(r'^wepos-wa3-[A-Za-z0-9-]+\.wa3$').hasMatch(f.uri.pathSegments.last)){
      if(await f.exists())await f.delete();
    }
  }
  static Map<String,dynamic> _record(Map item,CheckoutScope scope){
    if(item['table'] is! String||item['row'] is! Map)throw const FormatException('Record');
    final t=item['table'] as String,r=Map<String,dynamic>.from(item['row'] as Map);
    PortableJournalArchive.validateRecord(t,r,scope);return {'table':t,'row':r};
  }
  static Future<Map<String,String>> export(CheckoutScope scope,ApiService api,int epoch)async{
    if(_running)throw StateError('Archive busy');_running=true;
    final key=ChunkedJournalEnvelope.randomBytes(32);File? file;
    try{
      _session(scope,api,epoch);file=await _file();final db=await FinancialJournalDb.instance.database;
      await db.transaction((tx)async{
        Stream<Map<String,dynamic>> records()async*{
          var pending=0;
          for(final table in FinancialJournalDb.tables){
            String? cursor;
            while(true){
              _session(scope,api,epoch);
              final rows=await tx.query(table,where:cursor==null?_scope:_scope+' AND request_key>?',whereArgs:[...scope.args,if(cursor!=null)cursor],orderBy:'request_key',limit:25);
              if(rows.isEmpty)break;
              for(final raw in rows){
                final row=await JournalCodec.openRow(table,raw);PortableJournalArchive.validateRecord(table,row,scope);
                if(row['state']=='pending'&&++pending>1)throw StateError('Multiple pending intents');
                yield {'table':table,'row':row};
              }
              cursor=rows.last['request_key'] as String;if(rows.length<25)break;
            }
          }
        }
        await StreamJournalFile.write(file!,scope,key,records());_session(scope,api,epoch);
      });
      return {'path':file.path,'key':base64UrlEncode(key)};
    }catch(_){await discard(file?.path);rethrow;}
    finally{key.fillRange(0,key.length,0);_running=false;}
  }
  static Future<List<Map<String,dynamic>>> _reconcile(List<Map<String,dynamic>> batch,CheckoutScope scope,ApiService api,int epoch)async{
    _session(scope,api,epoch);
    Response? response;
    final payload={'records':[for(final r in batch){'table':r['table'],'request_key':r['row']['request_key']}]};
    // One bounded retry on a read-only rate-limit response. Never retry financial writes.
    for(var attempt=0;attempt<2;attempt++){
      try{response=await api.checkoutRequest('POST','/journal/reconcile-archive',origin:scope.origin,epoch:epoch,data:payload);break;}
      on DioException catch(e){
        if(e.response?.statusCode!=429||attempt!=0)rethrow;
        final seconds=int.tryParse(e.response?.headers.value('retry-after')??'60')??60;
        if(seconds<0||seconds>65)rethrow;
        await Future<void>.delayed(Duration(seconds:seconds+1));_session(scope,api,epoch);
      }
    }
    final d=response?.data;
    if(d is! Map||d['read_only']!=true||d['store_id']!=scope.storeId||d['user_id']!=scope.userId||d['records'] is! List||(d['records'] as List).length!=batch.length)
      throw const FormatException('Server reconciliation');
    final out=<Map<String,dynamic>>[];
    for(var j=0;j<batch.length;j++){
      final item=batch[j],server=(d['records'] as List)[j],table=item['table'] as String,row=Map<String,dynamic>.from(item['row'] as Map);
      if(server is! Map||server['table']!=table||server['request_key']!=row['request_key']||!server.containsKey('receipt'))throw const FormatException('Server identity');
      final receipt=server['receipt'];
      if(receipt==null){if(row['state']=='confirmed')throw StateError('Terminal receipt missing');}
      else{
        if(receipt is! Map||!PortableJournal.receiptMatches(table,scope,row,receipt))throw const FormatException('Receipt differs');
        if(row['state']=='confirmed'&&!PortableJournalArchive.sameReceipt(jsonDecode(row['receipt'] as String) as Map,receipt))throw StateError('Terminal receipt differs');
        row['state']='confirmed';row['receipt']=jsonEncode(receipt);
      }
      out.add({'table':table,'row':row});
    }
    _session(scope,api,epoch);return out;
  }
  static Future<Map<String,int>> restore(String path,String recoveryKey,CheckoutScope scope,ApiService api,int epoch)async{
    if(_running)throw StateError('Archive busy');_running=true;
    Uint8List? key;final stageKey=ChunkedJournalEnvelope.randomBytes(32);File? stage;
    try{
      _session(scope,api,epoch);key=base64Url.decode(recoveryKey);
      if(key.length!=32||recoveryKey.length!=44)throw const FormatException('Key');
      final archive=File(path);final seen=<String>{};var pending=0;
      // Authenticate the entire input including footer before server calls or local mutation.
      await for(final raw in StreamJournalFile.read(archive,scope,key)){
        _session(scope,api,epoch);final r=_record(raw,scope);
        if(!seen.add(PortableJournalArchive.identity(r['table'] as String,r['row'] as Map)))throw const FormatException('Duplicate record');
        if(r['row']['state']=='pending'&&++pending>1)throw const FormatException('Multiple pending intents');
      }
      stage=await _file();
      final archiveKey=key;
      Stream<Map<String,dynamic>> targets()async*{
        final batch=<Map<String,dynamic>>[];final again=<String>{};var inputPending=0;
        await for(final raw in StreamJournalFile.read(archive,scope,archiveKey)){
          final r=_record(raw,scope);final id=PortableJournalArchive.identity(r['table'] as String,r['row'] as Map);
          if(!seen.contains(id)||!again.add(id))throw const FormatException('Input changed');
          if(r['row']['state']=='pending'&&++inputPending>1)throw const FormatException('Pending changed');
          batch.add(r);
          if(batch.length==50){for(final x in await _reconcile(batch,scope,api,epoch))yield x;batch.clear();}
        }
        if(again.length!=seen.length||inputPending!=pending)throw const FormatException('Input changed');
        if(batch.isNotEmpty)for(final x in await _reconcile(batch,scope,api,epoch))yield x;
      }
      // Temporary stage is encrypted with a fresh ephemeral key; no plaintext on disk.
      await StreamJournalFile.write(stage,scope,stageKey,targets());_session(scope,api,epoch);
      final db=await FinancialJournalDb.instance.database;
      return await db.transaction((tx)async{
        var inserted=0,updated=0,existing=0,pendingCount=0,visited=0;
        // Confirmed records first, then a possible pending intent. Both passes authenticate the footer.
        for(final state in ['confirmed','pending']){
          await for(final raw in StreamJournalFile.read(stage!,scope,stageKey)){
            _session(scope,api,epoch);final item=_record(raw,scope),table=item['table'] as String,row=item['row'] as Map;
            if(row['state']!=state)continue;visited++;if(state=='pending'&&++pendingCount>1)throw const FormatException('Pending conflict');
            final rows=await tx.query(table,where:'request_key=?',whereArgs:[row['request_key']],limit:1);
            final stored=rows.isEmpty?null:await JournalCodec.openRow(table,rows.single);
            if(stored!=null){
              for(final k in ['request_key','origin','store_id','user_id','created_at',...JournalCodec.fields(table).where((f)=>f!='receipt')]){
                if(stored[k]!=row[k])throw StateError('Local identity differs');
              }
              if(stored['state']=='confirmed'){
                if(state!='confirmed'||!PortableJournalArchive.sameReceipt(jsonDecode(stored['receipt'] as String) as Map,jsonDecode(row['receipt'] as String) as Map))throw StateError('Local receipt differs');
                existing++;continue;
              }
              if(state=='pending'){existing++;continue;}
            }else if(state=='pending'){await FinancialJournalDb.assertFree(tx,scope.args);}
            final sealed=await JournalCodec.sealRow(table,row);_session(scope,api,epoch);
            if(stored==null){await tx.insert(table,sealed);inserted++;}
            else{if(await tx.update(table,sealed,where:"request_key=? AND state='pending'",whereArgs:[row['request_key']])!=1)throw StateError('Local intent changed');updated++;}
          }
        }
        if(visited!=seen.length)throw StateError('Stage record count');_session(scope,api,epoch);
        return {'inserted':inserted,'updated':updated,'existing':existing,'pending':pendingCount};
      });
    }finally{
      if(key!=null)key.fillRange(0,key.length,0);stageKey.fillRange(0,stageKey.length,0);
      try{await discard(stage?.path);}finally{_running=false;}
    }
  }
}
