import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/operation_journal.dart';
void main(){
  test('operation receipt is bound to account, key and action',(){
    final scope=CheckoutScope(Uri.parse('https://example.test'),1,2);
    final pending={'request_key':'k','operation':'stock_count'};
    final receipt={'request_key':'k','store_id':1,'user_id':2,'operation':'stock_count','outcome':'recorded','result':{'changes':[]}};
    expect(OperationJournal.accepts(scope,pending,receipt),isTrue);
    expect(OperationJournal.accepts(scope,pending,{...receipt,'store_id':3}),isFalse);
    expect(OperationJournal.accepts(scope,pending,{...receipt,'user_id':4}),isFalse);
    expect(OperationJournal.accepts(scope,pending,{...receipt,'operation':'shift_open'}),isFalse);
    expect(OperationJournal.accepts(scope,pending,{...receipt,'request_key':'other'}),isFalse);
    expect(OperationJournal.accepts(scope,pending,{...receipt,'outcome':'abandoned','operation':'abandoned','result':null}),isTrue);
  });
}
