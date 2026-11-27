import 'dart:convert';
import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/journal_codec.dart';

void main(){
  final row=<String,dynamic>{'request_key':'request','origin':'https://example.test','store_id':1,'user_id':2,
    'created_at':'2026-01-01T00:00:00Z','state':'pending','payload':jsonEncode({'request_key':'request'}),'receipt':null};
  test('AAD separates table, scope, record and state',(){
    final a=JournalCodec.aad('checkout_outbox',row);
    for(final e in {'origin':'https://other.test','store_id':9,'user_id':10,'request_key':'other','state':'confirmed'}.entries){
      expect(JournalCodec.aad('checkout_outbox',{...row,e.key:e.value}),isNot(equals(a)));
    }
    expect(JournalCodec.aad('operations',row),isNot(equals(a)));
  });
  test('validation fails closed on mismatched identity and terminal state',(){
    JournalCodec.validate('checkout_outbox',row);
    expect(()=>JournalCodec.validate('checkout_outbox',{...row,'state':'confirmed'}),throwsFormatException);
    expect(()=>JournalCodec.validate('checkout_outbox',{...row,'request_key':'wrong'}),throwsFormatException);
    expect(()=>JournalCodec.validate('checkout_outbox',{...row,'state':'confirmed','receipt':jsonEncode({'request_key':'request','store_id':2,'user_id':2})}),throwsFormatException);
  });
}
