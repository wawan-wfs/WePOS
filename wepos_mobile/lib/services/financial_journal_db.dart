import 'package:sqflite/sqflite.dart';
import 'journal_codec.dart';

/// Version 3 seals every row before network use. A failed upgrade rolls back.
/// No database reset, no key regeneration for an already encrypted database.
class FinancialJournalDb {
  FinancialJournalDb._();
  static final instance=FinancialJournalDb._();
  late final Future<Database> database=_open();
  static const tables=['checkout_outbox','operations'];

  Future<Database> _open() async {
    final root=await getDatabasesPath();
    final legacyPath='$root/wepos_operation_journal_v1.db';
    final currentPath='$root/wepos_checkout_v1.db';
    var version=0;
    if(await databaseExists(currentPath)){
      final current=await openReadOnlyDatabase(currentPath);
      try{version=await current.getVersion();}
      finally{await current.close();}
      if(version<1||version>3)throw StateError('Unsupported financial journal version');
    }
    await JournalCodec.ensure(create:version<3);
    Database? legacy;
    if(await databaseExists(legacyPath))legacy=await openReadOnlyDatabase(legacyPath);
    Database? opened;
    try{
      final old=legacy;
      Future<void> createOperations(Database db)async{
        await db.execute('''
          CREATE TABLE IF NOT EXISTS operations (request_key TEXT PRIMARY KEY,
            origin TEXT NOT NULL,store_id INTEGER NOT NULL,user_id INTEGER NOT NULL,
            epoch TEXT NOT NULL,operation TEXT NOT NULL,created_at TEXT NOT NULL,
            receipt TEXT,state TEXT NOT NULL CHECK(state IN ('pending','confirmed')))
        ''');
        await db.execute("CREATE UNIQUE INDEX IF NOT EXISTS operation_one_pending ON operations(origin,store_id,user_id) WHERE state='pending'");
        if(old!=null)await _scan(old,'operations',(row)=>db.insert('operations',row).then((_){}));
      }
      Future<void> sealAll(Database db)async{
        for(final table in tables){
          await db.execute('ALTER TABLE $table ADD COLUMN sealed TEXT');
          await _scan(db,table,(row)async{
            final sealed=await JournalCodec.sealRow(table,row);
            final decoded=await JournalCodec.openRow(table,sealed);
            if(JournalCodec.fields(table).any((k)=>decoded[k]!=row[k]))throw StateError('Migration verification failed');
            if(await db.update(table,sealed,where:'request_key=?',whereArgs:[row['request_key']])!=1)throw StateError('Journal migration failed');
          });
        }
        await db.execute('CREATE TABLE journal_migration (id INTEGER PRIMARY KEY, sanitized INTEGER NOT NULL)');
        await db.insert('journal_migration',{'id':1,'sanitized':0});
      }
      opened=await openDatabase(currentPath,version:3,
        onConfigure:(db)async{
          await db.rawQuery('PRAGMA journal_mode=DELETE');
          await db.execute('PRAGMA secure_delete=ON');
          await db.execute('PRAGMA synchronous=FULL');
        },
        onCreate:(db,_)async{
          await db.execute('''
            CREATE TABLE checkout_outbox (
              request_key TEXT PRIMARY KEY,origin TEXT NOT NULL,store_id INTEGER NOT NULL,user_id INTEGER NOT NULL,
              payload TEXT NOT NULL,receipt TEXT,created_at TEXT NOT NULL,
              state TEXT NOT NULL CHECK(state IN ('pending','confirmed')))
          ''');
          await db.execute('CREATE INDEX checkout_scope ON checkout_outbox(origin,store_id,user_id,state)');
          await db.execute("CREATE UNIQUE INDEX checkout_one_pending ON checkout_outbox(origin,store_id,user_id) WHERE state='pending'");
          await createOperations(db);await sealAll(db);
        },
        onUpgrade:(db,oldVersion,newVersion)async{
          if(newVersion!=3||oldVersion<1||oldVersion>2)throw StateError('Unsupported journal upgrade');
          if(oldVersion==1)await createOperations(db);
          await sealAll(db);
        });
      final db=opened;
      // Verify every record before enabling financial actions, including terminal state metadata.
      for(final table in tables){await _scan(db,table,(r)=>JournalCodec.openRow(table,r).then((_){}));}
      if(old!=null){
        // v2 may have confirmed a formerly pending v1 row. Preserve and compare its identity.
        await _scan(old,'operations',(row)async{
          final matches=await db.query('operations',where:'request_key=?',whereArgs:[row['request_key']],limit:1);
          if(matches.length!=1)throw StateError('Legacy operation missing');
          final current=await JournalCodec.openRow('operations',matches.single);
          for(final k in ['request_key','origin','store_id','user_id','epoch','operation','created_at']){
            if(current[k]!=row[k])throw StateError('Legacy operation differs');
          }
          if(row['state']=='confirmed'&&(current['state']!='confirmed'||current['receipt']!=row['receipt'])){
            throw StateError('Legacy terminal operation differs');
          }
        });
        await old.close();legacy=null;
        await deleteDatabase(legacyPath);
      }
      final marker=await db.query('journal_migration',where:'id=1');
      if(marker.length!=1)throw StateError('Missing migration marker');
      if(marker.single['sanitized']!=1){
        // Rebuild current DB after verified migration. Flash-level secure erasure is not guaranteed.
        await db.execute('VACUUM');
        await db.update('journal_migration',{'sanitized':1},where:'id=1');
      }
      return db;
    }catch(_){
      await opened?.close();rethrow;
    }finally{await legacy?.close();}
  }

  static Future<void> _scan(DatabaseExecutor db,String table,Future<void> Function(Map<String,Object?>) visit)async{
    String? last;
    while(true){
      final rows=await db.query(table,where:last==null?null:'request_key > ?',whereArgs:last==null?null:[last],orderBy:'request_key',limit:100);
      if(rows.isEmpty)return;
      for(final row in rows){await visit(row);}
      last=rows.last['request_key'] as String;
    }
  }

  /// Called ONLY inside the transaction that inserts a new pending intent.
  static Future<void> assertFree(Transaction tx,List<Object> args)async{
    for(final table in tables){
      final rows=await tx.query(table,where:"origin=? AND store_id=? AND user_id=? AND state='pending'",whereArgs:args,limit:1);
      if(rows.isNotEmpty){await JournalCodec.openRow(table,rows.first);throw StateError('Selesaikan transaksi atau operasi tertunda dahulu.');}
    }
  }
}
