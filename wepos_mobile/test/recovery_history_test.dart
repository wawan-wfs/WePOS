import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/recovery_history.dart';
void main(){
  const key='f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
  final row=<String,Object?>{'request_key':key,'kind':'checkout','operation':'checkout','state':'pending','created_at':'2026-11-25T00:00:00Z','receipt':null};
  test('pending never inferred as failed',(){
    final entry=RecoveryEntry.fromRow(row);
    expect(entry.pending,isTrue);expect(entry.outcome,'belum terkonfirmasi');
  });
  test('paid receipt is historical, not current settlement',(){
    final entry=RecoveryEntry.fromRow({...row,'state':'confirmed','receipt':'{"request_key":"$key","payment_status":"paid"}'});
    expect(entry.pending,isFalse);expect(entry.outcome,'bukti penjualan historis');
  });
  test('mismatched receipt key rejected',(){
    expect(()=>RecoveryEntry.fromRow({...row,'state':'confirmed','receipt':'{"request_key":"other","payment_status":"paid"}'}),throwsFormatException);
  });
  test('unexpected state rejected',(){
    expect(()=>RecoveryEntry.fromRow({...row,'state':'failed'}),throwsFormatException);
  });
}
