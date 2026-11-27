import 'dart:convert';
import 'checkout_outbox.dart';
import 'financial_journal_db.dart';

class RecoveryEntry{
  const RecoveryEntry({required this.key,required this.kind,required this.operation,required this.state,required this.created,required this.outcome});
  final String key,kind,operation,state,created,outcome;
  bool get pending=>state=='pending';
  static RecoveryEntry fromRow(Map<String,Object?> row){
    final key=row['request_key'] as String;
    if(!CheckoutScope.validEpoch(key)||!['checkout','operation'].contains(row['kind'])||
      !['pending','confirmed'].contains(row['state']))throw const FormatException('Invalid journal entry');
    String outcome='belum terkonfirmasi';
    if(row['state']=='confirmed'){
      final raw=jsonDecode(row['receipt'] as String) as Map;
      if(raw['request_key']!=key)throw const FormatException('Receipt key mismatch');
      outcome=raw['outcome']=='abandoned'?'ditutup tanpa aksi':
        raw['payment_status']=='paid'?'bukti penjualan historis':
        raw['outcome']=='recorded'?'operasi tercatat':'bukti perlu diperiksa';
    }
    return RecoveryEntry(key:key,kind:row['kind'] as String,operation:row['operation'] as String,
      state:row['state'] as String,created:row['created_at'] as String,outcome:outcome);
  }
}
class RecoveryHistory{
  static const pageSize=30;
  static Future<List<RecoveryEntry>> list(CheckoutScope scope,{required bool pendingOnly,int page=1})async{
    if(scope.storeId<=0||scope.userId<=0||page<1||page>1000)throw const FormatException('Invalid journal query');
    final db=await FinancialJournalDb.instance.database;
    // Projection excludes raw payment payload and customer details.
    final rows=await db.rawQuery('''
      SELECT request_key,'checkout' AS kind,'checkout' AS operation,state,created_at,receipt
      FROM checkout_outbox WHERE origin=? AND store_id=? AND user_id=? AND (?=0 OR state='pending')
      UNION ALL
      SELECT request_key,'operation' AS kind,operation,state,created_at,receipt
      FROM operations WHERE origin=? AND store_id=? AND user_id=? AND (?=0 OR state='pending')
      ORDER BY created_at DESC,kind,request_key LIMIT ? OFFSET ?
    ''',[...scope.args,pendingOnly?1:0,...scope.args,pendingOnly?1:0,pageSize+1,(page-1)*pageSize]);
    return rows.map(RecoveryEntry.fromRow).toList();
  }
}
