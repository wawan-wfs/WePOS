import 'dart:convert';
import 'package:sqflite/sqflite.dart';
import 'checkout_outbox.dart';

/// Read-only cache of catalog projections for an already authenticated session.
/// Never caches customers, vouchers, financial responses, credentials or tokens.
class CatalogSnapshot {
  CatalogSnapshot._();
  static final instance=CatalogSnapshot._();
  static const maxAge=Duration(hours:24);
  static const _scope='origin=? AND store_id=? AND user_id=?';
  late final Future<Database> _db=_open();
  Future<Database> _open()async=>openDatabase(
    (await getDatabasesPath())+'/wepos_catalog_snapshot_v1.db',version:1,
    onCreate:(db,_)=>db.execute('''
      CREATE TABLE snapshots(origin TEXT NOT NULL, store_id INTEGER NOT NULL,
      user_id INTEGER NOT NULL, cache_key TEXT NOT NULL, captured INTEGER NOT NULL,
      payload TEXT NOT NULL, PRIMARY KEY(origin,store_id,user_id,cache_key))
    '''));
  static String pageKey(String search,int page)=>jsonEncode(['page',search.trim(),page]);
  static String detailKey(int id)=>jsonEncode(['detail',id]);
  static bool fresh(int captured,int now)=>captured<=now&&now-captured<=maxAge.inMilliseconds;

  static Map<String,dynamic> projectPage(Map raw){
    final rows=raw['data'],meta=raw['meta'];
    if(rows is! List||rows.length>100||meta is! Map||meta['current_page'] is! int||
      meta['last_page'] is! int||meta['current_page']<=0||meta['last_page']<=0){
      throw const FormatException('Invalid catalog page');
    }
    return {'data':rows.map((p)=>_product(p as Map)).toList(),
      'meta':{'current_page':meta['current_page'],'last_page':meta['last_page']}};
  }

  static Map<String,dynamic> _product(Map p){
    if(p['id'] is! int||p['id']<=0||p['name'] is! String||p['name'].length>255||
      num.tryParse(p['price'].toString())==null||!num.parse(p['price'].toString()).isFinite){
      throw const FormatException('Invalid catalog product');
    }
    return {for(final k in ['id','name','sku','price','stock','track_stock','has_variants','has_modifiers'])k:p[k]};
  }

  static Map<String,dynamic> projectDetail(Map raw){
    final p=_product(raw);
    final variants=raw['variants'],mods=raw['modifiers'];
    if(variants is! List||variants.length>500||mods is! List||mods.length>100){
      throw const FormatException('Invalid catalog options');
    }
    Map<String,dynamic> option(Map x){
      if(x['id'] is! int||x['id']<=0||x['name'] is! String||x['name'].length>255||
        num.tryParse(x['price'].toString())==null||!num.parse(x['price'].toString()).isFinite){
        throw const FormatException('Invalid option');
      }
      return {'id':x['id'],'name':x['name'],'price':x['price']};
    }
    p['variants']=variants.map((v){
      final row=v as Map;final projected=option(row);final ids=row['modifier_group_ids'];
      if(ids!=null){
        if(ids is! List||ids.length>100||ids.any((id)=>id is! int||id<1)||ids.toSet().length!=ids.length)throw const FormatException('Invalid variant groups');
        projected['modifier_group_ids']=ids;
      }
      final opts=row['modifier_option_ids'];
      if(opts!=null){
        if(opts is! List||opts.length>1000||opts.any((id)=>id is! int||id<1)||opts.toSet().length!=opts.length)throw const FormatException('Invalid variant options');
        projected['modifier_option_ids']=opts;
      }
      return projected;
    }).toList();
    p['modifiers']=mods.map((m){
      if(m is! Map||m['id'] is! int||m['name'] is! String||m['options'] is! List||m['options'].length>500){
        throw const FormatException('Invalid modifier');
      }
      return {'id':m['id'],'name':m['name'],'is_required':m['is_required']==true,
        'min_selections':m['min_selections'],'max_selections':m['max_selections'],
        'options':(m['options'] as List).map((o)=>option(o as Map)).toList()};
    }).toList();
    return p;
  }

  Future<void> save(CheckoutScope scope,String key,Map<String,dynamic> payload)async{
    if(scope.storeId<=0||scope.userId<=0)throw const FormatException('Invalid scope');
    final encoded=jsonEncode(payload);
    if(utf8.encode(encoded).length>256000)return;
    final db=await _db;
    final now=DateTime.now().millisecondsSinceEpoch;
    await db.transaction((tx)async{
      await tx.delete('snapshots',where:'captured < ? OR captured > ?',whereArgs:[now-maxAge.inMilliseconds,now]);
      await tx.insert('snapshots',{'origin':scope.origin.toString(),'store_id':scope.storeId,'user_id':scope.userId,
        'cache_key':key,'captured':now,'payload':encoded},conflictAlgorithm:ConflictAlgorithm.replace);
      // Bound disk usage across all accounts; no unbounded cache accumulation.
      await tx.execute('DELETE FROM snapshots WHERE rowid IN (SELECT rowid FROM snapshots ORDER BY captured DESC,rowid DESC LIMIT -1 OFFSET 300)');
    });
  }
  Future<Map<String,dynamic>?> load(CheckoutScope scope,String key)async{
    final db=await _db;
    final rows=await db.query('snapshots',where:'$_scope AND cache_key=?',whereArgs:[...scope.args,key],limit:1);
    if(rows.isEmpty)return null;
    final row=rows.first;
    if(!fresh(row['captured'] as int,DateTime.now().millisecondsSinceEpoch))return null;
    try{return Map<String,dynamic>.from(jsonDecode(row['payload'] as String) as Map);}
    catch(_){return null;}
  }
  Future<void> clear(CheckoutScope scope)async{
    final db=await _db;
    await db.delete('snapshots',where:_scope,whereArgs:scope.args);
  }
}
