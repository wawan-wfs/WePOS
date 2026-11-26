import 'dart:convert';
import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';
import 'financial_journal_db.dart';
import 'journal_codec.dart';

/// No migration from the legacy unscoped offline_orders table.
class CheckoutScope {
  const CheckoutScope(this.origin, this.storeId, this.userId);
  final Uri origin;
  final int storeId;
  final int userId;

  static bool validEpoch(String value) =>
      value.length == 36 &&
      RegExp(r'^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$').hasMatch(value);

  List<Object> get args => [origin.toString(), storeId, userId];

  bool acceptsAbandoned(Map receipt, Map payload) =>
      receipt['request_key'] == payload['request_key'] &&
      receipt['store_id'] == storeId &&
      receipt['user_id'] == userId &&
      receipt['outcome'] == 'abandoned' &&
      !receipt.containsKey('order_id') &&
      !receipt.containsKey('payment_status');

  bool accepts(Map receipt, Map payload) =>
      receipt['request_key'] == payload['request_key'] &&
      (receipt['contract_version'] ?? 1) == (payload['contract_version'] ?? 1) &&
      receipt['store_id'] == storeId &&
      receipt['user_id'] == userId &&
      receipt['shift_id'] == payload['shift_id'] &&
      receipt['warehouse_id'] == payload['warehouse_id'] &&
      receipt['total'] == payload['expected_total'] &&
      receipt['cash_tendered'] == payload['cash_tendered'] &&
      receipt['change'] == (payload['cash_tendered'] as int) - (payload['expected_total'] as int) &&
      receipt['payment_status'] == 'paid' &&
      receipt['order_id'] is int &&
      (receipt['order_id'] as int) > 0 &&
      receipt['order_number'] is String &&
      (receipt['order_number'] as String).isNotEmpty;
}

class CheckoutOutbox {
  CheckoutOutbox._();
  static final CheckoutOutbox instance = CheckoutOutbox._();
  Future<Database> get _database => FinancialJournalDb.instance.database;
  static const _scope = 'origin = ? AND store_id = ? AND user_id = ?';

  Future<Map<String, dynamic>?> pending(CheckoutScope scope) async {
    final db = await _database;
    final rows = await db.query('checkout_outbox',
        where: "$_scope AND state = 'pending'", whereArgs: scope.args,
        orderBy: 'created_at', limit: 1);
    return rows.isEmpty ? null : _decode((await JournalCodec.openRow('checkout_outbox',rows.first))['payload']);
  }

  /// Commit to disk BEFORE the network request. Never overwrite a pending sale.
  Future<Map<String, dynamic>> enqueue(CheckoutScope scope,
      {required String epoch, required int shiftId, required Map<int, int> quantities,
       required int total, required int cash, int discount = 0}) async {
    if (!CheckoutScope.validEpoch(epoch) || scope.storeId <= 0 || scope.userId <= 0 || shiftId <= 0 ||
        total <= 0 || cash < total || discount < 0 || quantities.isEmpty ||
        quantities.length > 100 || quantities.entries.any((e) =>
            e.key <= 0 || e.value <= 0 || e.value > 999)) {
      throw ArgumentError('Data transaksi tidak valid.');
    }
    final payload = <String, dynamic>{
      'request_key': const Uuid().v4(),
      'epoch': epoch,
      'shift_id': shiftId,
      'items': quantities.entries.map((e) =>
          {'product_id': e.key, 'quantity': e.value}).toList(),
      'discount_amount': discount,
      'expected_total': total,
      'cash_tendered': cash,
    };
    await _persist(scope,payload);
    return payload;
  }

  Future<Map<String,dynamic>> enqueueExpanded(CheckoutScope scope,
      {required String requestKey,required String epoch,required int shiftId,
       required List<Map<String,dynamic>> items, int? voucherId,int? customerId,
       required String orderType,String? tableNumber,int? warehouseId,required int total,required int cash}) async {
    if(!CheckoutScope.validEpoch(epoch)||!CheckoutScope.validEpoch(requestKey)||
      scope.storeId<=0||scope.userId<=0||shiftId<=0||total<=0||cash<total||
      cash>100000000000||items.isEmpty||items.length>100||(warehouseId!=null&&warehouseId<=0)||
      !['takeaway','dine_in','delivery'].contains(orderType)||
      (orderType=='dine_in'?(tableNumber==null||tableNumber.trim().isEmpty):tableNumber!=null)){
      throw ArgumentError('Data transaksi tidak valid.');
    }
    final payload=<String,dynamic>{
      'contract_version':2,'request_key':requestKey,'epoch':epoch,'shift_id':shiftId,
      'items':items,'discount_id':voucherId,'customer_id':customerId,
      'order_type':orderType,'table_number':tableNumber,if(warehouseId!=null)'warehouse_id':warehouseId,'expected_total':total,'cash_tendered':cash,
    };
    await _persist(scope,payload);
    return payload;
  }

  Future<Map<String,dynamic>?> terminal(CheckoutScope scope,String key) async {
    final db=await _database;
    final rows=await db.query('checkout_outbox',
      where:"$_scope AND request_key=? AND state='confirmed'",whereArgs:[...scope.args,key],limit:1);
    return rows.isEmpty?null:_decode((await JournalCodec.openRow('checkout_outbox',rows.first))['receipt']);
  }

  Future<void> _persist(CheckoutScope scope,Map<String,dynamic> payload) async {
    final db = await _database;
    await db.transaction((tx) async {
      await FinancialJournalDb.assertFree(tx,scope.args);
      await tx.insert('checkout_outbox', await JournalCodec.sealRow('checkout_outbox', {
        'request_key': payload['request_key'],
        'origin': scope.origin.toString(),
        'store_id': scope.storeId,
        'user_id': scope.userId,
        'payload': jsonEncode(payload),
        'state': 'pending',
        'created_at': DateTime.now().toUtc().toIso8601String(),
      }));
    });
  }

  Future<void> confirm(CheckoutScope scope, Map<String, dynamic> payload,
      Map<String, dynamic> receipt) async {
    if (!scope.accepts(receipt, payload) && !scope.acceptsAbandoned(receipt, payload)) throw const FormatException('Konfirmasi tidak cocok.');
    final db = await _database;
    await db.transaction((tx) async {
      final args = [...scope.args, payload['request_key']];
      final rows = await tx.query('checkout_outbox',
          where: '$_scope AND request_key = ?', whereArgs: args, limit: 1);
      if(rows.isEmpty)throw StateError('Transaksi lokal tidak ditemukan.');
      final row=await JournalCodec.openRow('checkout_outbox',rows.first);
      if (!scope.accepts(receipt, _decode(row['payload'])) &&
          !scope.acceptsAbandoned(receipt, _decode(row['payload']))) {
        throw StateError('Transaksi lokal tidak cocok.');
      }
      if (row['state'] == 'confirmed') {
        final stored = _decode(row['receipt']);
        if (stored['outcome'] != receipt['outcome'] ||
            stored['order_id'] != receipt['order_id']) {
          throw StateError('Konfirmasi terminal bertentangan.');
        }
        return;
      }
      final count = await tx.update('checkout_outbox',
          await JournalCodec.sealRow('checkout_outbox',{...row,'state':'confirmed','receipt':jsonEncode(receipt)}),
          where: "$_scope AND request_key = ? AND state = 'pending'", whereArgs: args);
      if (count != 1) throw StateError('Konfirmasi lokal gagal.');
    });
  }

  static Map<String, dynamic> _decode(Object? raw) =>
      Map<String, dynamic>.from(jsonDecode(raw as String) as Map);
}
