import 'dart:convert';
import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

/// No migration from the legacy unscoped offline_orders table.
class CheckoutScope {
  const CheckoutScope(this.origin, this.storeId, this.userId);
  final Uri origin;
  final int storeId;
  final int userId;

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
      receipt['store_id'] == storeId &&
      receipt['user_id'] == userId &&
      receipt['shift_id'] == payload['shift_id'] &&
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
  late final Future<Database> _database = _open();
  static const _scope = 'origin = ? AND store_id = ? AND user_id = ?';

  Future<Database> _open() async => openDatabase(
    '${await getDatabasesPath()}/wepos_checkout_v1.db',
    version: 1,
    onCreate: (db, _) async {
      await db.execute('''
        CREATE TABLE checkout_outbox (
          request_key TEXT PRIMARY KEY,
          origin TEXT NOT NULL, store_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
          payload TEXT NOT NULL, receipt TEXT, created_at TEXT NOT NULL,
          state TEXT NOT NULL CHECK(state IN ('pending','confirmed'))
        )
      ''');
      await db.execute('CREATE INDEX checkout_scope ON checkout_outbox(origin,store_id,user_id,state)');
      await db.execute("CREATE UNIQUE INDEX checkout_one_pending ON checkout_outbox(origin,store_id,user_id) WHERE state = 'pending'");
    },
  );

  Future<Map<String, dynamic>?> pending(CheckoutScope scope) async {
    final db = await _database;
    final rows = await db.query('checkout_outbox',
        where: "$_scope AND state = 'pending'", whereArgs: scope.args,
        orderBy: 'created_at', limit: 1);
    return rows.isEmpty ? null : _decode(rows.first['payload']);
  }

  /// Commit to disk BEFORE the network request. Never overwrite a pending sale.
  Future<Map<String, dynamic>> enqueue(CheckoutScope scope,
      {required String epoch, required int shiftId, required Map<int, int> quantities,
       required int total, required int cash, int discount = 0}) async {
    if (!RegExp(r'^[a-f0-9-]{36} || scope.userId <= 0 || shiftId <= 0 ||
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
    final db = await _database;
    await db.transaction((tx) async {
      final existing = await tx.query('checkout_outbox',
        where: "$_scope AND state = 'pending'", whereArgs: scope.args, limit: 1);
      if (existing.isNotEmpty) throw StateError('Selesaikan transaksi tertunda dahulu.');
      await tx.insert('checkout_outbox', {
        'request_key': payload['request_key'],
        'origin': scope.origin.toString(),
        'store_id': scope.storeId,
        'user_id': scope.userId,
        'payload': jsonEncode(payload),
        'state': 'pending',
        'created_at': DateTime.now().toUtc().toIso8601String(),
      });
    });
    return payload;
  }

  Future<void> confirm(CheckoutScope scope, Map<String, dynamic> payload,
      Map<String, dynamic> receipt) async {
    if (!scope.accepts(receipt, payload) && !scope.acceptsAbandoned(receipt, payload)) throw const FormatException('Konfirmasi tidak cocok.');
    final db = await _database;
    await db.transaction((tx) async {
      final args = [...scope.args, payload['request_key']];
      final rows = await tx.query('checkout_outbox',
          where: '$_scope AND request_key = ?', whereArgs: args, limit: 1);
      if (rows.isEmpty || (!scope.accepts(receipt, _decode(rows.first['payload'])) &&
          !scope.acceptsAbandoned(receipt, _decode(rows.first['payload'])))) {
        throw StateError('Transaksi lokal tidak cocok.');
      }
      if (rows.first['state'] == 'confirmed') {
        final stored = _decode(rows.first['receipt']);
        if (stored['outcome'] != receipt['outcome'] ||
            stored['order_id'] != receipt['order_id']) {
          throw StateError('Konfirmasi terminal bertentangan.');
        }
        return;
      }
      final count = await tx.update('checkout_outbox',
          {'state': 'confirmed', 'receipt': jsonEncode(receipt)},
          where: "$_scope AND request_key = ? AND state = 'pending'", whereArgs: args);
      if (count != 1) throw StateError('Konfirmasi lokal gagal.');
    });
  }

  static Map<String, dynamic> _decode(Object? raw) =>
      Map<String, dynamic>.from(jsonDecode(raw as String) as Map);
}
).hasMatch(epoch) || scope.storeId <= 0 || scope.userId <= 0 || shiftId <= 0 ||
        total <= 0 || cash < total || discount < 0 || quantities.isEmpty ||
        quantities.length > 100 || quantities.entries.any((e) =>
            e.key <= 0 || e.value <= 0 || e.value > 999)) {
      throw ArgumentError('Data transaksi tidak valid.');
    }
    final payload = <String, dynamic>{
      'request_key': const Uuid().v4(),
      'shift_id': shiftId,
      'items': quantities.entries.map((e) =>
          {'product_id': e.key, 'quantity': e.value}).toList(),
      'discount_amount': discount,
      'expected_total': total,
      'cash_tendered': cash,
    };
    final db = await _database;
    await db.transaction((tx) async {
      final existing = await tx.query('checkout_outbox',
        where: "$_scope AND state = 'pending'", whereArgs: scope.args, limit: 1);
      if (existing.isNotEmpty) throw StateError('Selesaikan transaksi tertunda dahulu.');
      await tx.insert('checkout_outbox', {
        'request_key': payload['request_key'],
        'origin': scope.origin.toString(),
        'store_id': scope.storeId,
        'user_id': scope.userId,
        'payload': jsonEncode(payload),
        'state': 'pending',
        'created_at': DateTime.now().toUtc().toIso8601String(),
      });
    });
    return payload;
  }

  Future<void> confirm(CheckoutScope scope, Map<String, dynamic> payload,
      Map<String, dynamic> receipt) async {
    if (!scope.accepts(receipt, payload) && !scope.acceptsAbandoned(receipt, payload)) throw const FormatException('Konfirmasi tidak cocok.');
    final db = await _database;
    await db.transaction((tx) async {
      final args = [...scope.args, payload['request_key']];
      final rows = await tx.query('checkout_outbox',
          where: '$_scope AND request_key = ?', whereArgs: args, limit: 1);
      if (rows.isEmpty || (!scope.accepts(receipt, _decode(rows.first['payload'])) &&
          !scope.acceptsAbandoned(receipt, _decode(rows.first['payload'])))) {
        throw StateError('Transaksi lokal tidak cocok.');
      }
      if (rows.first['state'] == 'confirmed') {
        final stored = _decode(rows.first['receipt']);
        if (stored['outcome'] != receipt['outcome'] ||
            stored['order_id'] != receipt['order_id']) {
          throw StateError('Konfirmasi terminal bertentangan.');
        }
        return;
      }
      final count = await tx.update('checkout_outbox',
          {'state': 'confirmed', 'receipt': jsonEncode(receipt)},
          where: "$_scope AND request_key = ? AND state = 'pending'", whereArgs: args);
      if (count != 1) throw StateError('Konfirmasi lokal gagal.');
    });
  }

  static Map<String, dynamic> _decode(Object? raw) =>
      Map<String, dynamic>.from(jsonDecode(raw as String) as Map);
}
