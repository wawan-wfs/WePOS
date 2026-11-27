import 'dart:convert';
import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/portable_journal.dart';
void main(){
  final scope=CheckoutScope(Uri.parse('https://example.test'),1,2);
  const key='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
  final row={'request_key':key,'origin':scope.origin.toString(),'store_id':1,'user_id':2,'state':'pending','receipt':null,'created_at':'2026-01-01T00:00:00Z',
    'payload':jsonEncode({'request_key':key,'epoch':key,'shift_id':1,'items':[{'product_id':1,'quantity':1}],'expected_total':1000,'cash_tendered':1000})};
  test('portable pending scope and identity',(){
    PortableJournal.validate('checkout_outbox',row,scope);
    expect(()=>PortableJournal.validate('checkout_outbox',{...row,'store_id':3},scope),throwsFormatException);
    expect(()=>PortableJournal.validate('checkout_outbox',{...row,'state':'confirmed'},scope),throwsFormatException);
    expect(()=>PortableJournal.validate('unknown',row,scope),throwsFormatException);
  });
  test('abandoned evidence must bind original scope',(){
    final receipt={'request_key':key,'store_id':1,'user_id':2,'outcome':'abandoned'};
    expect(PortableJournal.receiptMatches('checkout_outbox',scope,row,receipt),isTrue);
    expect(PortableJournal.receiptMatches('checkout_outbox',scope,row,{...receipt,'user_id':4}),isFalse);
  });
}
