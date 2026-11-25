import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/sale_draft.dart';
void main(){
  test('draft round trips without client price or identity',(){
    final d=SaleDraft.fromJson({'items':[{'product_id':1,'quantity':2,'variant_id':3,
      'modifiers':[{'modifier_option_id':4}], 'price':1}], 'discount_id':5,'token':'ignored'});
    expect(d.toJson(),{'items':[{'product_id':1,'quantity':2,'variant_id':3,'modifiers':[{'modifier_option_id':4}]}],'discount_id':5});
  });
  test('draft rejects invalid and duplicate ids',(){
    for(final line in [
      {'product_id':0,'quantity':1},
      {'product_id':1,'quantity':0},
      {'product_id':1,'quantity':1000},
      {'product_id':1,'quantity':1,'modifiers':[{'modifier_option_id':4},{'modifier_option_id':4}]},
    ]){
      expect(()=>SaleDraft.fromJson({'items':[line]}),throwsFormatException);
    }
  });

  test('draft record preserves key but API cart omits it',(){
    final d=SaleDraft(items:[{'product_id':1,'quantity':1}]);
    final loaded=SaleDraft.fromJson(d.toRecord());
    expect(loaded.requestKey,d.requestKey);
    expect(loaded.toJson().containsKey('draft_key'),isFalse);
    expect(SaleDraft(items:d.items).requestKey,isNot(d.requestKey));
  });
}
