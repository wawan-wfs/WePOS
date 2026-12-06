import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../config/app_config.dart';
import 'mobile_session_store.dart';

class ApiService {
  static final ApiService _instance = ApiService.withDependencies(
    store: PlatformMobileSessionStore(),
  );
  factory ApiService() => _instance;

  ApiService.withDependencies({required MobileSessionStore store, Dio? dio})
    : _store = store,
      _dio = dio ?? Dio(BaseOptions(
        connectTimeout: const Duration(seconds: 15),
        receiveTimeout: const Duration(seconds: 15),
      )) {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onError: (error, handler) {
          final isAuthRequest = error.requestOptions.headers.containsKey('Authorization');
          if (isAuthRequest && error.response?.statusCode == 401) {
            _onUnauthorized?.call();
          }
          handler.next(error);
        },
      ),
    );
  }

  final Dio _dio;
  final MobileSessionStore _store;
  void Function()? _onUnauthorized;
  Future<void> _storage = Future<void>.value();
  Uri? _origin;
  String? _token;
  int _generation = 0;
  Uri? get origin => _origin;
  bool get isAuthenticated => _token != null;

  void setUnauthorizedHandler(void Function()? handler) {
    _onUnauthorized = handler;
  }

  Future<void> init(SharedPreferences prefs) async {
    _origin = await AppConfig.loadOrigin(prefs);
  }

  Future<void> configureServer(String input, SharedPreferences prefs) async {
    final origin = AppConfig.serverOrigin(input);
    if (origin != _origin) {
      _origin = origin;
      await clearToken();
    }
    await prefs.setString(AppConfig.originKey, origin.toString());
  }

  Future<void> _serializeStorage(Future<void> Function() operation) {
    final run = _storage.then((_) => operation());
    _storage = run.then<void>((_) {}, onError: (Object _, StackTrace _) {});
    return run;
  }

  Future<void> restoreToken() => _serializeStorage(() async {
    final generation = _generation;
    final raw = await _store.read();
    if (generation != _generation || raw == null) return;
    try {
      final record = jsonDecode(raw);
      if (_origin != null && record is Map &&
          record['origin'] == _origin.toString() && record['token'] is String &&
          RegExp(r'^[a-f0-9]{64}$').hasMatch(record['token'] as String)) {
        _token = record['token'] as String;
        return;
      }
    } on FormatException {
      // Corrupt or legacy records must not be sent.
    }
    await _store.clear();
  });

  Future<void> clearToken() {
    _token = null;
    _generation++;
    return _serializeStorage(_store.clear);
  }

  Future<Response> _request(
    String method,
    String path, {
    Map<String, dynamic>? data,
    Map<String, dynamic>? queryParams,
    bool authenticate = true,
    Map<String, String>? headers,
  }) async {
    final origin = _origin;
    if (origin == null) throw StateError('Alamat server belum diatur.');
    if (!RegExp(r'^/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+$').hasMatch(path)) {
      throw const FormatException('Rute API tidak valid.');
    }
    final token = _token;
    return _dio.requestUri(
      origin.replace(path: '/api/v1$path', queryParameters: queryParams?.map(
        (key, value) => MapEntry(key, value.toString()),
      )),
      data: data,
      options: Options(
        method: method,
        followRedirects: false,
        headers: {
          'Accept': 'application/json',
          ...?headers,
          if (authenticate && token != null) 'Authorization': 'Bearer $token',
        },
      ),
    );
  }

  Future<Response> get(String path, {Map<String, dynamic>? queryParams}) =>
      _request('GET', path, queryParams: queryParams);

  Future<Response> post(String path, {Map<String, dynamic>? data}) =>
      _request('POST', path, data: data);

  Future<Response> put(String path, {Map<String, dynamic>? data}) =>
      _request('PUT', path, data: data);

  Future<Response> delete(String path) => _request('DELETE', path);

  Future<Response> submitCheckout(Map<String, dynamic> payload, String idempotencyKey) =>
      _request(
        'POST',
        '/orders/checkout',
        data: {...payload, 'idempotency_key': idempotencyKey},
        headers: {'Idempotency-Key': idempotencyKey},
      );

  Future<Response> getOrderById(int id) => get('/orders/$id');

  Future<Response> getOrderHistory({int page = 1, String? status, int perPage = 20}) =>
      get('/orders', queryParams: {
        'page': page,
        'per_page': perPage,
        if (status != null && status.isNotEmpty) 'status': status,
      });

  Future<Response> refundOrder(int orderId, String reason, String idempotencyKey) =>
      _request(
        'POST',
        '/orders/$orderId/refund',
        data: {'reason': reason, 'idempotency_key': idempotencyKey},
        headers: {'Idempotency-Key': idempotencyKey},
      );

  Future<Map<String, dynamic>> login(String email, String password) async {
    final generation = _generation;
    final origin = _origin;
    final response = await _request('POST', '/auth/login',
      authenticate: false, data: {'email': email, 'password': password});
    final result = Map<String, dynamic>.from(response.data as Map);
    final token = result['token'];
    final user = Map<String, dynamic>.from(result['user'] as Map);
    if (token is! String || !RegExp(r'^[a-f0-9]{64}$').hasMatch(token)) {
      throw const FormatException('Respons sesi server tidak valid.');
    }
    await _serializeStorage(() async {
      if (generation != _generation) throw StateError('Server sudah berubah.');
      await _store.write(jsonEncode({'origin': origin.toString(), 'token': token}));
      if (generation != _generation) throw StateError('Server sudah berubah.');
      _token = token;
    });
    return user;
  }

  Future<Response> getProfile() => get('/auth/user');

  Future<void> revokeSession() async {
    try {
      if (_token != null) await post('/auth/logout');
    } finally {
      await clearToken();
    }
  }

  Future<Response> getProducts({int page = 1, int? categoryId}) => get('/products',
    queryParams: {'page': page, if (categoryId != null) 'category_id': categoryId});

  Future<Response> getCategories() => get('/categories');

  // Orders
  Future<Response> createOrder(Map<String, dynamic> orderData) async {
    return post('/orders', data: orderData);
  }

  Future<Response> getOrders({int page = 1, String? status}) async {
    return get(
      '/orders',
      queryParams: {'page': page, if (status != null) 'status': status},
    );
  }

  // Customers
  Future<Response> getCustomers({String? search}) async {
    return get(
      '/customers',
      queryParams: {if (search != null) 'search': search},
    );
  }

  Future<Response> createCustomer(Map<String, dynamic> data) async {
    return post('/customers', data: data);
  }

  // Store Settings
  Future<Response> getStoreSettings() async {
    return get('/store/settings');
  }

  // Discounts
  Future<Response> getDiscounts() async {
    return get('/discounts');
  }

  Future<Response> validateVoucher(String code, double subtotal) async {
    return post(
      '/discounts/validate',
      data: {'code': code, 'subtotal': subtotal},
    );
  }

  // Attendance
  Future<Response> getEmployees() async {
    return get('/employees');
  }

  Future<Response> faceCheckIn(
    int? employeeId,
    String mode, {
    List<double>? descriptor,
    double? matchScore,
    String? photo,
    String? notes,
  }) async {
    return post(
      '/attendance/face',
      data: {
        'mode': mode,
        if (employeeId != null) 'employee_id': employeeId,
        if (descriptor != null && descriptor.isNotEmpty)
          'descriptor': descriptor,
        if (matchScore != null) 'match_score': matchScore,
        if (photo != null && photo.isNotEmpty) 'photo': photo,
        if (notes != null && notes.isNotEmpty) 'notes': notes,
      },
    );
  }

  Future<Response> enrollFace({
    int? employeeId,
    String? pin,
    required List<double> descriptor,
    String? photo,
  }) async {
    return post(
      '/attendance/enroll-face',
      data: {
        if (employeeId != null) 'employee_id': employeeId,
        if (pin != null && pin.isNotEmpty) 'pin': pin,
        'descriptor': descriptor,
        if (photo != null && photo.isNotEmpty) 'photo': photo,
      },
    );
  }

  Future<Response> pinCheckIn(
    String pin,
    String mode, {
    String? notes,
  }) async {
    return post(
      '/attendance/pin',
      data: {
        'pin': pin,
        'mode': mode,
        if (notes != null && notes.isNotEmpty) 'notes': notes,
      },
    );
  }

  // Reports (Owner only)
  Future<Response> getDashboardStats({String period = 'today'}) async {
    return get('/dashboard/stats', queryParams: {'period': period});
  }

  Future<Response> getSalesReport({String? period}) async {
    return get(
      '/reports/sales',
      queryParams: {if (period != null) 'period': period},
    );
  }

  Future<Response> getProductReport({String? period}) async {
    return get(
      '/reports/products',
      queryParams: {if (period != null) 'period': period},
    );
  }

  // Shift Management
  Future<Response> getCurrentShift() async {
    return get('/shift/current');
  }

  Future<Response> openShift(double openingCash, {String? notes}) async {
    return post(
      '/shift/open',
      data: {'opening_cash': openingCash, if (notes != null) 'notes': notes},
    );
  }

  Future<Response> closeShift(double closingCash, {String? notes}) async {
    return post(
      '/shift/close',
      data: {'closing_cash': closingCash, if (notes != null) 'notes': notes},
    );
  }

  Future<Response> getShiftSummary() async {
    return get('/shift/summary');
  }

  Future<Response> generateOrderQris(int orderId, {double? amount}) async {
    return post(
      '/orders/$orderId/qris',
      data: {if (amount != null) 'amount': amount},
    );
  }

  Future<Response> getOrderQrisStatus(int orderId) async {
    return get('/orders/$orderId/qris/status');
  }

  Future<Response> addCashLog({
    required String type,
    required double amount,
    required String reason,
    String? notes,
  }) async {
    return post(
      '/shift/cash-log',
      data: {
        'type': type,
        'amount': amount,
        'reason': reason,
        if (notes != null && notes.isNotEmpty) 'notes': notes,
      },
    );
  }
}
