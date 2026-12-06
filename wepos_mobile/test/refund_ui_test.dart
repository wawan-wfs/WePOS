import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/config/app_config.dart';
import 'package:wepos_mobile/providers/auth_provider.dart';
import 'package:wepos_mobile/screens/cashier/orders_screen.dart';
import 'package:wepos_mobile/services/api_service.dart';

import 'support/mobile_test_doubles.dart';

const _managerProfile = {
  'id': 1,
  'name': 'Manajer Uji',
  'email': 'manajer@example.test',
  'role': 'manager',
  'is_owner': false,
  'can_refund': true,
  'store_id': 1,
  'store_name': 'Toko Uji',
};

const _cashierProfile = {
  'id': 2,
  'name': 'Kasir Uji',
  'email': 'kasir@example.test',
  'role': 'cashier',
  'is_owner': false,
  'can_refund': false,
  'store_id': 1,
  'store_name': 'Toko Uji',
};

const _paidOrder = {
  'id': 7,
  'order_number': 'INV-007',
  'status': 'completed',
  'payment_status': 'paid',
  'order_type': 'sale',
  'items_count': 2,
  'total': 25000,
  'created_at': '2026-11-28T09:00:00+07:00',
};

Map<String, dynamic> _history(List<Map<String, dynamic>> orders) => {
  'data': orders,
  'meta': {'current_page': 1, 'last_page': 1},
};

Future<ApiService> _buildApi({
  required Map<String, dynamic> profile,
  required Map<String, Object> routes,
}) async {
  SharedPreferences.setMockInitialValues({
    AppConfig.originKey: 'https://uji.example',
  });
  final prefs = await SharedPreferences.getInstance();
  final adapter = RecordingAdapter((options) {
    final path = options.uri.path;
    if (path.endsWith('/auth/login')) {
      return jsonBody({'token': fakeToken, 'user': profile}, 200);
    }
    final reply = routes[path];
    return reply is ResponseBody ? reply : jsonBody({'message': 'Tidak ada rute'}, 404);
  });
  final api = ApiService.withDependencies(
    store: MemorySessionStore(),
    dio: Dio()..httpClientAdapter = adapter,
  );
  await api.init(prefs);
  return api;
}

Future<AuthProvider> _signIn(ApiService api) async {
  final auth = AuthProvider(api: api);
  expect(await auth.login('uji@example.test', 'test-only'), isTrue);
  return auth;
}

Future<void> _pump(WidgetTester tester, ApiService api, AuthProvider auth) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(
    ChangeNotifierProvider<AuthProvider>.value(
      value: auth,
      child: MaterialApp(home: OrdersScreen(api: api)),
    ),
  );
  await _settle(tester);
}

/// Dio replies arrive through real async streams, so a plain pump loop would
/// spin on the loading indicator forever inside fake async.
Future<void> _settle(WidgetTester tester) async {
  await tester.pump();
  await tester.runAsync(
    () => Future<void>.delayed(const Duration(milliseconds: 50)),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 300));
}

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  test('refund key is stable per order and reason', () {
    final first = refundKeyFor(7, 'Barang rusak');
    expect(first, refundKeyFor(7, '  Barang rusak  '));
    expect(first, startsWith('m-refund-7-'));
    expect(first, isNot(refundKeyFor(8, 'Barang rusak')));
    expect(first, isNot(refundKeyFor(7, 'Salah pesan')));
  });

  testWidgets('manager refunds a paid order through the dialog', (tester) async {
    late ApiService api;
    late AuthProvider auth;
    await tester.runAsync(() async {
      api = await _buildApi(
        profile: _managerProfile,
        routes: {
          '/api/v1/orders': jsonBody(_history([_paidOrder]), 200),
          '/api/v1/orders/7/refund': jsonBody({
            'data': {..._paidOrder, 'status': 'refunded'},
            'meta': {'replayed': false},
          }, 200),
        },
      );
      auth = await _signIn(api);
    });

    await _pump(tester, api, auth);
    expect(find.text('INV-007'), findsOneWidget);

    await tester.tap(find.byTooltip('Refund order'));
    await tester.pumpAndSettle();
    expect(find.text('Refund INV-007'), findsOneWidget);

    await tester.enterText(find.byType(TextField), 'Barang rusak');
    await tester.tap(find.text('Kirim'));
    await _settle(tester);

    expect(find.textContaining('direfund'), findsOneWidget);
    auth.dispose();
  });

  testWidgets('cashier sees no refund action', (tester) async {
    late ApiService api;
    late AuthProvider auth;
    await tester.runAsync(() async {
      api = await _buildApi(
        profile: _cashierProfile,
        routes: {'/api/v1/orders': jsonBody(_history([_paidOrder]), 200)},
      );
      auth = await _signIn(api);
    });

    await _pump(tester, api, auth);
    expect(find.text('INV-007'), findsOneWidget);
    expect(find.byTooltip('Refund order'), findsNothing);
    auth.dispose();
  });
}
