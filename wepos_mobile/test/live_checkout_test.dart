import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:uuid/uuid.dart';
import 'package:wepos_mobile/config/app_config.dart';
import 'package:wepos_mobile/services/api_service.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'support/mobile_test_doubles.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  HttpOverrides.global = null;
  const origin = String.fromEnvironment('WEPOS_TEST_ORIGIN');
  const enabled = bool.fromEnvironment('WEPOS_CHECKOUT_TEST');

  test('real checkout, lost-response replay and stock/dashboard consistency', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: origin});
    final api = ApiService.withDependencies(store: MemorySessionStore());
    await api.init(await SharedPreferences.getInstance());
    final user = await api.login('manager@wepos.test', 'password');
    final scope = CheckoutScope(api.origin!, user['store_id'] as int, user['id'] as int);
    final epoch = api.sessionEpoch;
    Future<Response> request(String method, String path, [Map<String, dynamic>? data]) =>
      api.checkoutRequest(method, path, origin: scope.origin, epoch: epoch, data: data);
    Future<Map> fixture() async {
      final response = await request('GET', '/products');
      return (response.data['data'] as List).cast<Map>().singleWhere((p) => p['name'] == 'AAA Checkout fixture');
    }
    try {
      final cap = await request('GET', '/checkout/capabilities');
      expect(cap.data['checkout_enabled'], true);
      final shift = (await request('GET', '/shift/current')).data['shift'] as Map;
      final product = await fixture();
      final payload = <String, dynamic>{
        'request_key': const Uuid().v4(),
        'epoch': cap.data['epoch'],
        'shift_id': shift['id'],
        'items': [{'product_id': product['id'], 'quantity': 2}],
        'discount_amount': 0,
        'expected_total': 20000,
        'cash_tendered': 25000,
      };
      expect((await request('POST', '/checkout/quote', payload)).data['quote']['total'], 20000);
      final first = await request('POST', '/checkout', payload);
      expect(first.data['replayed'], false);
      final receipt = first.data['receipt'] as Map;
      expect(scope.accepts(receipt, payload), true);

      // The caller may have lost the first response; replay uses the saved key.
      final replay = await request('POST', '/checkout', payload);
      expect(replay.data['replayed'], true);
      expect(replay.data['receipt'], receipt);
      final lookup = await request('GET', '/checkout/${payload['request_key']}');
      expect(lookup.data['receipt'], receipt);
      expect((await fixture())['stock'], (product['stock'] as int) - 2);
      final after = (await request('GET', '/shift/current')).data['shift'];
      expect(after['transactions'], (shift['transactions'] as int) + 1);
      expect(after['sales'], (shift['sales'] as int) + 20000);
      await expectLater(request('POST', '/checkout', {...payload, 'cash_tendered': 26000}),
        throwsA(isA<DioException>().having((e) => e.response?.statusCode, 'status', 409)));
    } finally {
      await api.revokeSession();
    }
  }, skip: !enabled || origin.isEmpty ? 'Requires isolated Phase 3 CI fixture' : false);
}
