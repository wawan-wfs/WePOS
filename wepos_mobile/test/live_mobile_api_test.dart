import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/config/app_config.dart';
import 'package:wepos_mobile/models/product.dart';
import 'package:wepos_mobile/models/store_settings.dart';
import 'package:wepos_mobile/providers/auth_provider.dart';
import 'package:wepos_mobile/services/api_service.dart';

import 'support/mobile_test_doubles.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  HttpOverrides.global = null;
  const origin = String.fromEnvironment('WEPOS_TEST_ORIGIN');

  test('Flutter authenticates to Laravel and reads real catalog and store settings', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: origin});
    final store = MemorySessionStore();
    final api = ApiService.withDependencies(store: store);
    await api.init(await SharedPreferences.getInstance());
    final auth = AuthProvider(api: api);

    expect(await auth.login('cashier@wepos.test', 'password'), isTrue, reason: auth.error);
    final profile = await api.getProfile();
    final categories = (await api.getCategories()).data['data'] as List;
    final response = await api.getProducts();
    final products = response.data['data'] as List;
    final settings = StoreSettings.fromJson(
      Map<String, dynamic>.from((await api.getStoreSettings()).data as Map),
    );
    final first = Product.fromJson(Map<String, dynamic>.from(products.first as Map));

    expect(profile.data['store_id'], settings.id);
    expect(auth.user?.storeName, settings.name);
    expect(first.name, isNotEmpty);
    expect(first.price, greaterThan(0));
    expect(categories, isNotEmpty);
    expect(response.data['meta']['current_page'], 1);
    final second = ApiService.withDependencies(store: MemorySessionStore()..value = store.value);
    await second.init(await SharedPreferences.getInstance());
    await second.restoreToken();
    await auth.logout();
    expect(auth.error, isNull);
    expect(store.value, isNull);
    await expectLater(second.getProfile(), throwsA(isA<DioException>()
      .having((error) => error.response?.statusCode, 'status', 401)));
    auth.dispose();
  }, skip: origin.isEmpty ? 'Requires the seeded Laravel CI test server' : false);
}
