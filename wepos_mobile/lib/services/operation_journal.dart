import 'dart:convert';
import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';
import 'checkout_outbox.dart';

/// Stores only an opaque operation key, scope and epoch before the HTTP write.
/// No raw financial instructions, notes or customer details are persisted.
class OperationJournal {
  OperationJournal._();
  static final instance=OperationJournal._();
  static const _scope='origin=? AND store_id=? AND user_id=?';
  late final Future<Database> _db=_open();
  Future<Database> _open()async=>openDatabase((await getDatabasesPath())+'/wepos_operation_journal_v1.db',version:1,
    onCreate:(db,_)async{
      await db.execute('''
        CREATE TABLE operations (request_key TEXT PRIMARY KEY, origin TEXT NOT NULL,
        store_id INTEGER NOT NULL,user_id INTEGER NOT NULL,epoch TEXT NOT NULL,
        operation TEXT NOT NULL,created_at TEXT NOT NULL,receipt TEXT,
        state TEXT NOT NULL CHECK(state IN ('pending','confirmed')))
      ''');
      await db.execute("CREATE UNIQUE INDEX operation_one_pending ON operations(origin,store_id,user_id) WHERE state='pending'");
    });
  static bool accepts(CheckoutScope scope,Map pending,Map receipt)=>
    receipt['request_key']==pending['request_key']&&receipt['store_id']==scope.storeId&&receipt['user_id']==scope.userId&&
    ((receipt['outcome']=='recorded'&&receipt['operation']==pending['operation']&&receipt['result'] is Map)||
      (receipt['outcome']=='abandoned'&&receipt['operation']=='abandoned'&&receipt['result']==null));
  Future<Map<String,dynamic>?> pending(CheckoutScope scope)async{
    final db=await _db;
    final rows=await db.query('operations',where:"$_scope AND state='pending'",whereArgs:scope.args,limit:1);
    return rows.isEmpty?null:Map<String,dynamic>.from(rows.first);
  }
  Future<Map<String,dynamic>> enqueue(CheckoutScope scope,String operation,String epoch)async{
    if(!CheckoutScope.validEpoch(epoch)||scope.storeId<=0||scope.userId<=0||
      !['shift_open','shift_close','cash_refund','stock_count','purchase_receive','purchase_create'].contains(operation)){
      throw const FormatException('Invalid operation');
    }
    final row=<String,dynamic>{'request_key':const Uuid().v4(),'origin':scope.origin.toString(),
      'store_id':scope.storeId,'user_id':scope.userId,'epoch':epoch,'operation':operation,
      'created_at':DateTime.now().toUtc().toIso8601String(),'state':'pending'};
    final db=await _db;
    await db.insert('operations',row); // partial unique index protects pending even across screens
    return row;
  }
  Future<void> confirm(CheckoutScope scope,Map pending,Map receipt)async{
    if(!accepts(scope,pending,receipt))throw const FormatException('Operation receipt mismatch');
    final db=await _db;
    await db.transaction((tx)async{
      final args=[...scope.args,pending['request_key']];
      final rows=await tx.query('operations',where:'$_scope AND request_key=?',whereArgs:args,limit:1);
      if(rows.isEmpty||!accepts(scope,rows.first,receipt))throw StateError('Local operation mismatch');
      if(rows.first['state']=='confirmed'){
        final old=jsonDecode(rows.first['receipt'] as String) as Map;
        if(old['outcome']!=receipt['outcome']||old['operation']!=receipt['operation']||
          jsonEncode(old['result'])!=jsonEncode(receipt['result']))throw StateError('Contradictory outcome');
        return;
      }
      if(await tx.update('operations',{'state':'confirmed','receipt':jsonEncode(receipt)},
        where:"$_scope AND request_key=? AND state='pending'",whereArgs:args)!=1)throw StateError('Local confirmation failed');
    });
  }
}
