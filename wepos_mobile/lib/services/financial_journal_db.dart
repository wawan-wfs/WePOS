import 'package:sqflite/sqflite.dart';

/// Upgrade checkout DB in place; copy legacy operation journal without deleting it.
/// An interrupted migration rolls back; historic pending records are never dropped.
class FinancialJournalDb {
  FinancialJournalDb._();
  static final instance=FinancialJournalDb._();
  late final Future<Database> database=_open();

  Future<Database> _open() async {
    final root=await getDatabasesPath();
    final legacyPath='$root/wepos_operation_journal_v1.db';
    List<Map<String,Object?>> legacy=[];
    final currentPath='$root/wepos_checkout_v1.db';
    var needsUpgrade=true;
    if(await databaseExists(currentPath)){
      final current=await openReadOnlyDatabase(currentPath);
      try{needsUpgrade=await current.getVersion()<2;}
      finally{await current.close();}
    }
    if(needsUpgrade&&await databaseExists(legacyPath)){
      final old=await openReadOnlyDatabase(legacyPath);
      try{legacy=await old.query('operations');}
      finally{await old.close();}
    }
    Future<void> upgrade(Database db) async{
      await db.execute('''
        CREATE TABLE IF NOT EXISTS operations (request_key TEXT PRIMARY KEY,
          origin TEXT NOT NULL,store_id INTEGER NOT NULL,user_id INTEGER NOT NULL,
          epoch TEXT NOT NULL,operation TEXT NOT NULL,created_at TEXT NOT NULL,
          receipt TEXT,state TEXT NOT NULL CHECK(state IN ('pending','confirmed')))
      ''');
      await db.execute("CREATE UNIQUE INDEX IF NOT EXISTS operation_one_pending ON operations(origin,store_id,user_id) WHERE state='pending'");
      for(final row in legacy){
        // No ignore: a malformed or conflicting legacy row must fail migration.
        await db.insert('operations',row);
      }
    }
    return openDatabase(currentPath,version:2,
      onCreate:(db,_)async{
        await db.execute('''
          CREATE TABLE checkout_outbox (
            request_key TEXT PRIMARY KEY,
            origin TEXT NOT NULL,store_id INTEGER NOT NULL,user_id INTEGER NOT NULL,
            payload TEXT NOT NULL,receipt TEXT,created_at TEXT NOT NULL,
            state TEXT NOT NULL CHECK(state IN ('pending','confirmed')))
        ''');
        await db.execute('CREATE INDEX checkout_scope ON checkout_outbox(origin,store_id,user_id,state)');
        await db.execute("CREATE UNIQUE INDEX checkout_one_pending ON checkout_outbox(origin,store_id,user_id) WHERE state='pending'");
        await upgrade(db);
      },
      onUpgrade:(db,old,newVersion)async{
        if(old==1&&newVersion==2){await upgrade(db);}
        else{throw StateError('Unsupported financial journal version');}
      });
  }
  /// Called ONLY inside the transaction that inserts a new pending intent.
  static Future<void> assertFree(Transaction tx,List<Object> args)async{
    for(final table in ['checkout_outbox','operations']){
      final rows=await tx.query(table,columns:['request_key'],
        where:"origin=? AND store_id=? AND user_id=? AND state='pending'",whereArgs:args,limit:1);
      if(rows.isNotEmpty)throw StateError('Selesaikan transaksi atau operasi tertunda dahulu.');
    }
  }
}
