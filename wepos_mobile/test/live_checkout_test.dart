import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/config/app_config.dart';
import 'package:wepos_mobile/models/order.dart';
import 'package:wepos_mobile/models/product.dart';
import 'package:wepos_mobile/providers/auth_provider.dart';
import 'package:wepos_mobile/services/api_service.dart';
import 'package:wepos_mobile/services/checkout_service.dart';

import 'support/mobile_test_doubles.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  HttpOverrides.global = null;
  const origin = String.fromEnvironment('WEPOS_TEST_ORIGIN');

  test('outbox checkout confirms, replays and lists on the real server', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: origin});
    final api = ApiService.withDependencies(store: MemorySessionStore());
    await api.init(await SharedPreferences.getInstance());
    final auth = AuthProvider(api: api);
    expect(await auth.login('cashier@wepos.test', 'password'), isTrue, reason: auth.error);

    final shift = await api.getCurrentShift();
    expect(
      (shift.data['data'] as Map)['shift'],
      isNotNull,
      reason: 'The live test server must have an open cashier shift.',
    );

    final catalog = await api.getProducts();
    final products = catalog.data['data'] as List;
    final product = Product.fromJson(
      Map<String, dynamic>.from(products.first as Map),
    );
    final user = auth.user!;

    final service = CheckoutService(api);
    final entry = await service.submit(
      items: [CartItem(product: product, quantity: 1)],
      origin: '${user.storeId}:${user.id}',
      orderType: 'takeaway',
      payments: [
        {'payment_method': 'cash', 'amount': 1000000},
      ],
    );

    expect(entry.isConfirmed, isTrue, reason: entry.lastError);
    expect(entry.orderId, isNotNull);
    expect(entry.orderNumber, isNotEmpty);
    expect(entry.total, greaterThan(0));
    expect(entry.change, greaterThanOrEqualTo(0));

    final replay = await api.submitCheckout(entry.payload, entry.idempotencyKey);
    expect(replay.statusCode, 200);
    expect(replay.data['meta']['replayed'], isTrue);
    expect(replay.data['data']['id'], entry.orderId);

    final detail = await api.getOrderById(entry.orderId!);
    expect(detail.data['data']['order_number'], entry.orderNumber);

    final history = await api.getOrderHistory();
    expect(
      (history.data['data'] as List).any(
        (row) => row['id'] == entry.orderId,
      ),
      isTrue,
    );

    await auth.logout();
    auth.dispose();
  }, skip: origin.isEmpty ? 'Requires the seeded Laravel test server' : false);
}
