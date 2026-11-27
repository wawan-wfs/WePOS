import 'dart:convert';
import 'dart:math';
import 'dart:typed_data';
import 'package:dio/dio.dart';
import 'package:flutter/services.dart';
import 'api_service.dart';
import 'checkout_outbox.dart';
import 'financial_journal_db.dart';
import 'journal_codec.dart';
import 'operation_journal.dart';

/// Portable encrypted copy of one pending intent, never the device key or login token.
/// Recovery must perform a scoped receipt lookup before local admission. No auto-send.
class PortableJournal {
  static const _channel=MethodChannel('wepos/financial-journal');
  static const _prefix='WP1:';
  static const _scope='origin=? AND store_id=? AND user_id=?';

  static void validate(String table,Map row,CheckoutScope scope){
    if(!FinancialJournalDb.tables.contains(table)||row['origin']!=scope.origin.toString()||
      row['store_id']!=scope.storeId||row['user_id']!=scope.userId||scope.storeId<1||scope.userId<1||
      row['state']!='pending'||row['receipt']!=null||row['request_key'] is! String||
      !CheckoutScope.validEpoch(row['request_key'] as String)||row['created_at'] is! String||
      DateTime.tryParse(row['created_at'] as String)==null)throw const FormatException('Invalid recovery scope or state');
    JournalCodec.validate(table,row);
    if(table=='checkout_outbox'){
      final p=jsonDecode(row['payload'] as String) as Map;
      if(p['epoch'] is! String||!CheckoutScope.validEpoch(p['epoch'] as String)||
        ![1,2].contains(p['contract_version']??1)||p['shift_id'] is! int||p['shift_id']<=0||
        p['expected_total'] is! int||p['expected_total']<=0||p['cash_tendered'] is! int||
        p['cash_tendered']<p['expected_total']||p['cash_tendered']>100000000000||
        p['items'] is! List||(p['items'] as List).isEmpty||(p['items'] as List).length>100)throw const FormatException('Invalid checkout recovery intent');
    }else if(row['epoch'] is! String||!CheckoutScope.validEpoch(row['epoch'] as String)||
      !['shift_open','shift_close','cash_refund','stock_count','purchase_receive','purchase_partial_receive','supplier_return_draft','supplier_return_approve','supplier_return_decision','warehouse_activate','warehouse_opening','warehouse_transfer','purchase_create','variant_activate','variant_count','variant_opening'].contains(row['operation'])){
      throw const FormatException('Invalid operation recovery intent');
    }
  }
  static bool receiptMatches(String table,CheckoutScope scope,Map row,Map receipt){
    if(table=='operations')return OperationJournal.accepts(scope,row,receipt);
    final payload=jsonDecode(row['payload'] as String) as Map;
    return scope.accepts(receipt,payload)||scope.acceptsAbandoned(receipt,payload);
  }
  static Future<Map<String,String>> exportPending(CheckoutScope scope)async{
    final db=await FinancialJournalDb.instance.database;
    final saved=await db.transaction((tx)async{
      Map<String,dynamic>? found;
      for(final table in FinancialJournalDb.tables){
        final rows=await tx.query(table,where:"$_scope AND state='pending'",whereArgs:scope.args,limit:2);
        for(final raw in rows){
          if(found!=null)throw StateError('Multiple pending intents');
          final row=await JournalCodec.openRow(table,raw);
          validate(table,row,scope);found={'table':table,'row':row};
        }
      }
      if(found==null)throw StateError('No pending intent');
      return found;
    });
    final rng=Random.secure();
    final key=Uint8List.fromList(List.generate(32,(_)=>rng.nextInt(256)));
    try{
      final data=Uint8List.fromList(utf8.encode(jsonEncode({'version':1,...saved})));
      final cipher=await _channel.invokeMethod<Uint8List>('portableSeal',{'key':key,'data':data});
      if(cipher==null||cipher.length!=data.length+28)throw StateError('Recovery seal failed');
      return {'bundle':_prefix+base64UrlEncode(cipher),'key':base64UrlEncode(key)};
    }finally{key.fillRange(0,key.length,0);}
  }
  static Future<String> restore(CheckoutScope scope,ApiService api,int session,String bundle,String recoveryKey)async{
    if(!bundle.startsWith(_prefix)||bundle.length>350000||recoveryKey.length!=44)throw const FormatException('Invalid recovery bundle');
    final key=base64Url.decode(recoveryKey);
    if(key.length!=32)throw const FormatException('Invalid recovery key');
    Uint8List? plain;
    try{
      plain=await _channel.invokeMethod<Uint8List>('portableOpen',{'key':key,'data':base64Url.decode(bundle.substring(_prefix.length))});
      if(plain==null)throw StateError('Recovery open failed');
      final decoded=jsonDecode(utf8.decode(plain));
      if(decoded is! Map||decoded['version']!=1||decoded['table'] is! String||decoded['row'] is! Map)throw const FormatException('Invalid recovery record');
      final table=decoded['table'] as String;final row=Map<String,dynamic>.from(decoded['row'] as Map);
      validate(table,row,scope);
      if(api.origin!=scope.origin||api.sessionEpoch!=session||!api.isAuthenticated)throw StateError('Session changed');
      final path=table=='checkout_outbox'?'/checkout/'+row['request_key'].toString():'/operations/receipts/'+row['request_key'].toString();
      Map<String,dynamic>? receipt;
      try{
        final res=await api.checkoutRequest('GET',path,origin:scope.origin,epoch:session);
        final raw=res.data as Map;
        receipt=Map<String,dynamic>.from((table=='checkout_outbox'?raw['receipt']:raw) as Map);
        if(table=='operations')receipt.remove('replayed');
        if(!receiptMatches(table,scope,row,receipt))throw const FormatException('Server receipt mismatch');
      }on DioException catch(e){
        // Only an explicit HTTP 404 leaves the imported intent pending; all other failures abort.
        if(e.response?.statusCode!=404)rethrow;
      }
      if(api.origin!=scope.origin||api.sessionEpoch!=session||!api.isAuthenticated)throw StateError('Session changed');
      final serverReceipt=receipt;
      final db=await FinancialJournalDb.instance.database;
      return await db.transaction((tx)async{
        if(api.origin!=scope.origin||api.sessionEpoch!=session||!api.isAuthenticated)throw StateError('Session changed');
        final rows=await tx.query(table,where:'request_key=?',whereArgs:[row['request_key']],limit:1);
        final stored=rows.isEmpty?null:await JournalCodec.openRow(table,rows.single);
        if(stored!=null){
          for(final k in ['request_key','origin','store_id','user_id','created_at',...JournalCodec.fields(table).where((f)=>f!='receipt')]){
            if(stored[k]!=row[k])throw StateError('Local recovery intent differs');
          }
          if(stored['state']=='confirmed'){
            if(serverReceipt==null||!receiptMatches(table,scope,row,jsonDecode(stored['receipt'] as String) as Map))throw StateError('Local terminal receipt needs review');
            final old=jsonDecode(stored['receipt'] as String) as Map;
            if(old['outcome']!=serverReceipt['outcome']||old['order_id']!=serverReceipt['order_id']||old['operation']!=serverReceipt['operation']||
              jsonEncode(old['result'])!=jsonEncode(serverReceipt['result']))throw StateError('Conflicting terminal evidence');
            return 'confirmed';
          }
        }else{await FinancialJournalDb.assertFree(tx,scope.args);}
        final target={...row,if(serverReceipt!=null)'state':'confirmed',if(serverReceipt!=null)'receipt':jsonEncode(serverReceipt)};
        final sealed=await JournalCodec.sealRow(table,target);
        if(api.origin!=scope.origin||api.sessionEpoch!=session||!api.isAuthenticated)throw StateError('Session changed');
        if(stored==null){await tx.insert(table,sealed);}
        else if(await tx.update(table,sealed,where:"request_key=? AND state='pending'",whereArgs:[row['request_key']])!=1){throw StateError('Pending intent changed');}
        return serverReceipt==null?'pending':'confirmed';
      });
    }finally{key.fillRange(0,key.length,0);if(plain!=null)plain.fillRange(0,plain.length,0);}
  }
}
