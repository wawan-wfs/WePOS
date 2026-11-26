import 'dart:convert';
import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';
import 'checkout_outbox.dart';
import 'financial_journal_db.dart';
import 'journal_codec.dart';

/// Stores only an opaque operation key, scope and epoch before the HTTP write.
/// No raw financial instructions, notes or customer details are persisted.
class OperationJournal {
  OperationJournal._();
  static final instance=OperationJournal._();
  static const _scope='origin=? AND store_id=? AND user_id=?';
  Future<Database> get _db=>FinancialJournalDb.instance.database;
  static bool accepts(CheckoutScope scope,Map pending,Map receipt)=>
    receipt['request_key']==pending['request_key']&&receipt['store_id']==scope.storeId&&receipt['user_id']==scope.userId&&
    ((receipt['outcome']=='recorded'&&receipt['operation']==pending['operation']&&receipt['result'] is Map)||
      (receipt['outcome']=='abandoned'&&receipt['operation']=='abandoned'&&receipt['result']==null));
  Future<Map<String,dynamic>?> pending(CheckoutScope scope)async{
    final db=await _db;
    final rows=await db.query('operations',where:"$_scope AND state='pending'",whereArgs:scope.args,limit:1);
    return rows.isEmpty?null:await JournalCodec.openRow('operations',rows.first);
  }
  Future<Map<String,dynamic>> enqueue(CheckoutScope scope,String operation,String epoch)async{
    if(!CheckoutScope.validEpoch(epoch)||scope.storeId<=0||scope.userId<=0||
      !['shift_open','shift_close','cash_refund','stock_count','purchase_receive','purchase_partial_receive','supplier_return_draft','supplier_return_approve','supplier_return_decision','warehouse_activate','warehouse_opening','warehouse_transfer','purchase_create','variant_activate','variant_count','variant_opening'].contains(operation)){
      throw const FormatException('Invalid operation');
    }
    final row=<String,dynamic>{'request_key':const Uuid().v4(),'origin':scope.origin.toString(),
      'store_id':scope.storeId,'user_id':scope.userId,'epoch':epoch,'operation':operation,
      'created_at':DateTime.now().toUtc().toIso8601String(),'state':'pending'};
    final db=await _db;
    await db.transaction((tx)async{
      await FinancialJournalDb.assertFree(tx,scope.args);
      await tx.insert('operations',await JournalCodec.sealRow('operations',row));
    });
    return row;
  }
  Future<void> confirm(CheckoutScope scope,Map pending,Map receipt)async{
    if(!accepts(scope,pending,receipt))throw const FormatException('Operation receipt mismatch');
    final db=await _db;
    await db.transaction((tx)async{
      final args=[...scope.args,pending['request_key']];
      final rows=await tx.query('operations',where:'$_scope AND request_key=?',whereArgs:args,limit:1);
      if(rows.isEmpty)throw StateError('Local operation missing');
      final row=await JournalCodec.openRow('operations',rows.first);
      if(!accepts(scope,row,receipt))throw StateError('Local operation mismatch');
      if(row['state']=='confirmed'){
        final old=jsonDecode(row['receipt'] as String) as Map;
        if(old['outcome']!=receipt['outcome']||old['operation']!=receipt['operation']||
          jsonEncode(old['result'])!=jsonEncode(receipt['result']))throw StateError('Contradictory outcome');
        return;
      }
      if(await tx.update('operations',await JournalCodec.sealRow('operations',{...row,'state':'confirmed','receipt':jsonEncode(receipt)}),
        where:"$_scope AND request_key=? AND state='pending'",whereArgs:args)!=1)throw StateError('Local confirmation failed');
    });
  }
}
