import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../config/app_config.dart';

class ApiService {
  static final ApiService _instance = ApiService._internal();
  factory ApiService() => _instance;
  ApiService._internal();

  late Dio _dio;
  String? _token;
  String _baseUrl = AppConfig.apiBaseUrl;

  void init() {
    _dio = Dio(
      BaseOptions(
        baseUrl: _baseUrl,
        connectTimeout: const Duration(seconds: 15),
        receiveTimeout: const Duration(seconds: 15),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
      ),
    );

    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          // Always use latest base URL
          options.baseUrl = _baseUrl;
          if (_token != null) {
            options.headers['Authorization'] = 'Bearer $_token';
          }
          return handler.next(options);
        },
        onError: (error, handler) {
          return handler.next(error);
        },
      ),
    );
  }

  void setBaseUrl(String url) {
    _baseUrl = url;
    _dio.options.baseUrl = url;
  }

  String get baseUrl => _baseUrl;

  Future<void> setToken(String token) async {
    _token = token;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('auth_token', token);
  }

  Future<void> loadToken() async {
    final prefs = await SharedPreferences.getInstance();
    _token = prefs.getString('auth_token');
  }

  Future<void> clearToken() async {
    _token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
  }

  bool get isAuthenticated => _token != null;

  // Generic request methods
  Future<Response> get(String path, {Map<String, dynamic>? queryParams}) async {
    return _dio.get(path, queryParameters: queryParams);
  }

  Future<Response> post(String path, {Map<String, dynamic>? data}) async {
    return _dio.post(path, data: data);
  }

  Future<Response> put(String path, {Map<String, dynamic>? data}) async {
    return _dio.put(path, data: data);
  }

  Future<Response> delete(String path) async {
    return _dio.delete(path);
  }

  // Auth
  Future<Response> login(String email, String password) async {
    return _dio.post(
      '/auth/login',
      data: {'email': email, 'password': password},
    );
  }

  Future<Response> getProfile() async {
    return _dio.get('/auth/user');
  }

  // Products
  Future<Response> getProducts() async {
    return _dio.get('/products');
  }

  Future<Response> getCategories() async {
    return _dio.get('/categories');
  }

  // Orders
  Future<Response> createOrder(Map<String, dynamic> orderData) async {
    return _dio.post('/orders', data: orderData);
  }

  Future<Response> getOrders({int page = 1, String? status}) async {
    return _dio.get(
      '/orders',
      queryParameters: {'page': page, if (status != null) 'status': status},
    );
  }

  // Customers
  Future<Response> getCustomers({String? search}) async {
    return _dio.get(
      '/customers',
      queryParameters: {if (search != null) 'search': search},
    );
  }

  Future<Response> createCustomer(Map<String, dynamic> data) async {
    return _dio.post('/customers', data: data);
  }

  // Store Settings
  Future<Response> getStoreSettings() async {
    return _dio.get('/store/settings');
  }

  // Discounts
  Future<Response> getDiscounts() async {
    return _dio.get('/discounts');
  }

  Future<Response> validateVoucher(String code, double subtotal) async {
    return _dio.post(
      '/discounts/validate',
      data: {'code': code, 'subtotal': subtotal},
    );
  }

  // Attendance
  Future<Response> getEmployees() async {
    return _dio.get('/employees');
  }

  Future<Response> faceCheckIn(int employeeId, String mode) async {
    return _dio.post(
      '/attendance/face',
      data: {'employee_id': employeeId, 'mode': mode},
    );
  }

  Future<Response> pinCheckIn(
    String employeeCode,
    String pin,
    String mode,
  ) async {
    return _dio.post(
      '/attendance/pin',
      data: {'employee_code': employeeCode, 'pin': pin, 'mode': mode},
    );
  }

  // Reports (Owner only)
  Future<Response> getDashboardStats({String period = 'today'}) async {
    return _dio.get('/dashboard/stats', queryParameters: {'period': period});
  }

  Future<Response> getSalesReport({String? period}) async {
    return _dio.get(
      '/reports/sales',
      queryParameters: {if (period != null) 'period': period},
    );
  }

  Future<Response> getProductReport({String? period}) async {
    return _dio.get(
      '/reports/products',
      queryParameters: {if (period != null) 'period': period},
    );
  }

  // Shift Management
  Future<Response> getCurrentShift() async {
    return _dio.get('/shift/current');
  }

  Future<Response> openShift(double openingCash, {String? notes}) async {
    return _dio.post(
      '/shift/open',
      data: {'opening_cash': openingCash, if (notes != null) 'notes': notes},
    );
  }

  Future<Response> closeShift(double closingCash, {String? notes}) async {
    return _dio.post(
      '/shift/close',
      data: {'closing_cash': closingCash, if (notes != null) 'notes': notes},
    );
  }

  Future<Response> getShiftSummary() async {
    return _dio.get('/shift/summary');
  }
}
