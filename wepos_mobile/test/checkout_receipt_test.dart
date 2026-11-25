import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';

void main() {
  final scope = CheckoutScope(Uri.parse('https://store.example'), 1, 2);
  final payload = {'request_key': 'test-key', 'shift_id': 3,
    'expected_total': 10000, 'cash_tendered': 15000};
  final receipt = {'request_key': 'test-key', 'store_id': 1, 'user_id': 2,
    'shift_id': 3, 'total': 10000, 'cash_tendered': 15000, 'change': 5000,
    'payment_status': 'paid', 'order_id': 4, 'order_number': 'ORD-01'};

  test('matching receipt accepted', () => expect(scope.accepts(receipt, payload), isTrue));
  test('foreign account, shop, shift and request cannot confirm', () {
    for (final field in ['store_id', 'user_id', 'shift_id', 'request_key']) {
      expect(scope.accepts({...receipt, field: 999}, payload), isFalse);
    }
  });
  test('unpaid, wrong amounts and invalid order cannot confirm', () {
    for (final field in ['total', 'cash_tendered', 'change', 'payment_status', 'order_id', 'order_number']) {
      expect(scope.accepts({...receipt, field: null}, payload), isFalse);
    }
  });
  test('only a scoped no-sale marker resolves without payment', () {
    final marker = {'request_key': 'test-key', 'store_id': 1, 'user_id': 2,
      'outcome': 'abandoned'};
    expect(scope.acceptsAbandoned(marker, payload), isTrue);
    expect(scope.acceptsAbandoned({...marker, 'user_id': 9}, payload), isFalse);
    expect(scope.acceptsAbandoned({...marker, 'order_id': 4}, payload), isFalse);
    expect(scope.acceptsAbandoned(receipt, payload), isFalse);
  });
  test('epoch must be a canonical UUID v4', () {
    const good = 'f0cc6a44-1273-4ae3-8caa-d92ac815b20a';
    expect(CheckoutScope.validEpoch(good), isTrue);
    for (final bad in ['', good.toUpperCase(), good+'\n', '------------------------------------',
      'f0cc6a44-1273-1ae3-8caa-d92ac815b20a', 'f0cc6a44-1273-4ae3-7caa-d92ac815b20a']) {
      expect(CheckoutScope.validEpoch(bad), isFalse);
    }
  });
}
