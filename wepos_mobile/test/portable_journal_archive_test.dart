import 'dart:convert';
import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/portable_journal_archive.dart';
void main(){
  final scope=CheckoutScope(Uri.parse('https://example.test'),1,2);
  const key='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
  final row={'request_key':key,'origin':scope.origin.toString(),'store_id':1,'user_id':2,'state':'pending','receipt':null,'created_at':'2026-01-01T00:00:00Z',
    'payload':jsonEncode({'request_key':key,'epoch':key,'shift_id':1,'items':[{'product_id':1,'quantity':1}],'expected_total':1000,'cash_tendered':1000})};
  Map manifest(List records)=>{'version':1,'origin':scope.origin.toString(),'store_id':1,'user_id':2,'count':records.length,'records':records};
  final record={'table':'checkout_outbox','row':row};
  test('complete manifest scope and identity',(){
    expect(PortableJournalArchive.validateArchive(manifest([record]),scope),hasLength(1));
    expect(()=>PortableJournalArchive.validateArchive({...manifest([record]),'count':2},scope),throwsFormatException);
    expect(()=>PortableJournalArchive.validateArchive(manifest([record,record]),scope),throwsFormatException);
    expect(()=>PortableJournalArchive.validateArchive({...manifest([record]),'user_id':3},scope),throwsFormatException);
  });
  test('terminal receipt comparison ignores only top-level replay flag',(){
    expect(PortableJournalArchive.sameReceipt({'a':1,'b':{'x':2,'y':3}},{'b':{'y':3,'x':2},'a':1,'replayed':true}),isTrue);
    expect(PortableJournalArchive.sameReceipt({'a':1},{'a':2}),isFalse);
  });
}
