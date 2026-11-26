import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/config/app_config.dart';
import 'package:wepos_mobile/providers/auth_provider.dart';
import 'package:wepos_mobile/services/api_service.dart';

import 'support/mobile_test_doubles.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('normalizes HTTPS origin and refuses HTTP outside debug', () {
    expect(AppConfig.serverOrigin(' https://Toko.Example/ ').toString(), 'https://toko.example');
    expect(AppConfig.serverOrigin('http://127.0.0.1:8000', allowHttp: true).port, 8000);
    for (final value in ['http://toko.example', 'https://a@toko.example',
      'https://toko.example/?q=1', 'https://toko.example/#x', 'https://toko.example/api',
      'https://toko.example:70000', 'https://toko.example bad']) {
      expect(() => AppConfig.serverOrigin(value, allowHttp: false), throwsFormatException);
    }
  });

  test('startup reads saved origin first and discards the old plaintext token', () async {
    SharedPreferences.setMockInitialValues({
      AppConfig.originKey: 'https://saved.example',
      AppConfig.legacyApiKey: 'https://older.example/api',
      'auth_token': 'do-not-migrate',
    });
    final prefs = await SharedPreferences.getInstance();
    final api = ApiService.withDependencies(store: MemorySessionStore());
    await api.init(prefs);
    await api.restoreToken();
    expect(api.origin?.host, 'saved.example');
    expect(prefs.containsKey('auth_token'), isFalse);
    expect(api.isAuthenticated, isFalse);
  });

  test('login stores a scoped token and restart restores it only for the same origin', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: 'https://old.example'});
    final prefs = await SharedPreferences.getInstance();
    final store = MemorySessionStore();
    final adapter = RecordingAdapter((options) => jsonBody(
      options.path.endsWith('/login') ? {'token': fakeToken, 'user': fakeProfile} : fakeProfile, 200,
    ));
    ApiService build() => ApiService.withDependencies(store: store, dio: Dio()..httpClientAdapter = adapter);
    final api = build();
    await api.init(prefs);
    final auth = AuthProvider(api: api);
    expect(await auth.login('kasir@example.test', 'test-only'), isTrue);
    expect(auth.user?.storeName, 'Toko Uji');
    expect(adapter.requests.single.uri.path, '/api/v1/auth/login');
    expect(adapter.requests.single.headers['Authorization'], isNull);
    expect(adapter.requests.single.followRedirects, isFalse);
    expect(jsonDecode(store.value!)['origin'], 'https://old.example');
    expect(prefs.getString('auth_token'), isNull);

    final same = build();
    await same.init(prefs);
    await same.restoreToken();
    await same.getProfile();
    expect(adapter.requests.last.headers['Authorization'], 'Bearer $fakeToken');

    await same.configureServer('https://new.example:8443', prefs);
    expect(store.value, isNull);
    await same.getProfile();
    expect(adapter.requests.last.uri.host, 'new.example');
    expect(adapter.requests.last.uri.port, 8443);
    expect(adapter.requests.last.headers['Authorization'], isNull);
    await expectLater(same.get('https://elsewhere.example/collect'), throwsFormatException);
    auth.dispose();
  });

  test('a login response arriving after a server change cannot install its bearer', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: 'https://old.example'});
    final prefs = await SharedPreferences.getInstance();
    final response = Completer<ResponseBody>();
    final started = Completer<void>();
    final adapter = RecordingAdapter((_) {
      started.complete();
      return response.future;
    });
    final store = MemorySessionStore();
    final api = ApiService.withDependencies(store: store, dio: Dio()..httpClientAdapter = adapter);
    await api.init(prefs);
    final login = api.login('kasir@example.test', 'test-only');
    final rejection = expectLater(login, throwsStateError);
    await started.future;
    await api.configureServer('https://new.example', prefs);
    response.complete(jsonBody({'token': fakeToken, 'user': fakeProfile}, 200));
    await rejection;
    expect(api.isAuthenticated, isFalse);
    expect(store.value, isNull);
  });

  test('a restored token with a mismatched origin is cleared before requests', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: 'https://new.example'});
    final store = MemorySessionStore()..value = jsonEncode({'origin': 'https://old.example', 'token': fakeToken});
    final api = ApiService.withDependencies(store: store);
    await api.init(await SharedPreferences.getInstance());
    await api.restoreToken();
    expect(api.isAuthenticated, isFalse);
    expect(store.value, isNull);
  });
  test('checkout refuses an old session before sending any request', () async {
    SharedPreferences.setMockInitialValues({AppConfig.originKey: 'https://old.example'});
    final prefs = await SharedPreferences.getInstance();
    final adapter = RecordingAdapter((_) => jsonBody({'token': fakeToken, 'user': fakeProfile}, 200));
    final api = ApiService.withDependencies(store: MemorySessionStore(), dio: Dio()..httpClientAdapter = adapter);
    await api.init(prefs);
    await api.login('kasir@example.test', 'test-only');
    final origin = api.origin!;
    final epoch = api.sessionEpoch;
    await api.configureServer('https://new.example', prefs);
    expect(() => api.checkoutRequest('POST', '/checkout', origin: origin, epoch: epoch), throwsStateError);
    expect(adapter.requests.length, 1);
  });
}
