import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';

void main(){
  test('receipt binds requested warehouse, legacy absence remains valid',(){
    final scope=CheckoutScope(Uri.parse('https://example.test'),1,2);
    final p=<String,dynamic>{'request_key':'key','contract_version':2,'shift_id':3,'expected_total':100,'cash_tendered':120};
    final r=<String,dynamic>{'request_key':'key','contract_version':2,'store_id':1,'user_id':2,'shift_id':3,
      'total':100,'cash_tendered':120,'change':20,'payment_status':'paid','order_id':4,'order_number':'ORDER'};
    expect(scope.accepts(r,p),isTrue);
    p['warehouse_id']=7;
    expect(scope.accepts(r,p),isFalse);
    r['warehouse_id']=8;
    expect(scope.accepts(r,p),isFalse);
    r['warehouse_id']=7;
    expect(scope.accepts(r,p),isTrue);
  });
}
