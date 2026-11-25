import 'dart:convert';
import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

/// Draft only, never a payment or queued request. No customer names or tokens.
class SaleDraft {
  SaleDraft({List<Map<String,dynamic>>? items, this.voucherId, String? requestKey})
      : items = items ?? [], requestKey = requestKey ?? const Uuid().v4();
  final String requestKey;
  final List<Map<String,dynamic>> items;
  final int? voucherId;

  Map<String,dynamic> toJson() => {
    'items': items,
    if (voucherId != null) 'discount_id': voucherId,
  };

  Map<String,dynamic> toRecord()=>{...toJson(),'draft_key':requestKey};

  factory SaleDraft.fromJson(Map<String,dynamic> data) {
    final raw = data['items'];
    if (raw is! List || raw.length > 100) throw const FormatException('Invalid draft lines');
    final lines = <Map<String,dynamic>>[];
    for (final item in raw) {
      if (item is! Map || item['product_id'] is! int || item['product_id'] <= 0 ||
          item['quantity'] is! int || item['quantity'] < 1 || item['quantity'] > 999) {
        throw const FormatException('Invalid draft item');
      }
      final variant = item['variant_id'];
      if (variant != null && (variant is! int || variant <= 0)) {
        throw const FormatException('Invalid draft variant');
      }
      final options = item['modifiers'] ?? [];
      if (options is! List || options.length > 30) throw const FormatException('Invalid modifiers');
      final ids = <int>{};
      for (final option in options) {
        if (option is! Map || option['modifier_option_id'] is! int ||
            option['modifier_option_id'] <= 0 || !ids.add(option['modifier_option_id'] as int)) {
          throw const FormatException('Invalid modifier id');
        }
      }
      lines.add({'product_id':item['product_id'],'quantity':item['quantity'],
        if (variant != null) 'variant_id':variant,
        'modifiers':ids.map((id)=>{'modifier_option_id':id}).toList()});
    }
    final voucher = data['discount_id'];
    if (voucher != null && (voucher is! int || voucher <= 0)) {
      throw const FormatException('Invalid voucher');
    }
    final key=data['draft_key'];
    if(key!=null&&(key is! String||key.length!=36||
      !RegExp(r'^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$').hasMatch(key))){
      throw const FormatException('Invalid draft key');
    }
    return SaleDraft(items:lines,voucherId:voucher as int?,requestKey:key as String?);
  }
}

class SaleDraftStore {
  SaleDraftStore._();
  static final instance = SaleDraftStore._();
  late final Future<Database> _db = _open();
  Future<Database> _open() async => openDatabase(
    (await getDatabasesPath())+'/wepos_sale_drafts_v1.db',
    version:1, onCreate:(db,_)=>db.execute('''
      CREATE TABLE sale_drafts (
        origin TEXT NOT NULL, store_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
        data TEXT NOT NULL, updated_at TEXT NOT NULL,
        PRIMARY KEY(origin,store_id,user_id)
      )
    '''));
  Future<SaleDraft> load(Uri origin,int store,int user) async {
    final db = await _db;
    final rows = await db.query('sale_drafts',where:'origin=? AND store_id=? AND user_id=?',
      whereArgs:[origin.toString(),store,user],limit:1);
    if (rows.isEmpty) return SaleDraft();
    return SaleDraft.fromJson(Map<String,dynamic>.from(jsonDecode(rows.first['data'] as String) as Map));
  }
  Future<void> save(Uri origin,int store,int user,SaleDraft draft) async {
    final canonical = SaleDraft.fromJson(draft.toRecord());
    final db = await _db;
    await db.insert('sale_drafts',{'origin':origin.toString(),'store_id':store,'user_id':user,
      'data':jsonEncode(canonical.toRecord()),'updated_at':DateTime.now().toUtc().toIso8601String()},
      conflictAlgorithm:ConflictAlgorithm.replace);
  }
}
