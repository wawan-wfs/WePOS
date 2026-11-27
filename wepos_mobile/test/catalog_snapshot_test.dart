import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/catalog_snapshot.dart';
void main(){
  test('cache is bounded by age and rejects future timestamp',(){
    final now=100000000;
    expect(CatalogSnapshot.fresh(now,now),isTrue);
    expect(CatalogSnapshot.fresh(now-86400000,now),isTrue);
    expect(CatalogSnapshot.fresh(now-86400001,now),isFalse);
    expect(CatalogSnapshot.fresh(now+1,now),isFalse);
  });
  test('cache projection excludes noncatalog fields',(){
    final page=CatalogSnapshot.projectPage({'data':[{'id':1,'name':'Item','price':'10000','token':'bad',
      'cost_price':3,'customer':'bad'}],'meta':{'current_page':1,'last_page':1}});
    final row=(page['data'] as List).single as Map;
    expect(row.containsKey('token'),isFalse);
    expect(row.containsKey('cost_price'),isFalse);
    expect(row.containsKey('customer'),isFalse);
    expect(CatalogSnapshot.pageKey(' x ',1),CatalogSnapshot.pageKey('x',1));
    expect(CatalogSnapshot.pageKey('x',1),isNot(CatalogSnapshot.pageKey('x',2)));
  });
}
