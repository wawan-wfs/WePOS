import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// Origin-scoped offline snapshot for authenticated user profile and POS catalog.
/// Keeps the cashier terminal operable when the device starts or checks out offline.
class OfflineCache {
  OfflineCache._();

  static const _userPrefix = 'wepos.cache.user.v1.';
  static const _catalogPrefix = 'wepos.cache.catalog.v1.';

  static String _encodeKey(String value) => base64Url.encode(utf8.encode(value));

  static Future<void> saveUser(
    String serverOrigin,
    Map<String, dynamic> userJson,
  ) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(
        '$_userPrefix${_encodeKey(serverOrigin)}',
        jsonEncode(userJson),
      );
    } catch (_) {
      // Cache persistence is best-effort and must never fail login.
    }
  }

  static Future<Map<String, dynamic>?> loadUser(String serverOrigin) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString('$_userPrefix${_encodeKey(serverOrigin)}');
      if (raw == null || raw.isEmpty) return null;
      final decoded = jsonDecode(raw);
      if (decoded is Map) return Map<String, dynamic>.from(decoded);
    } catch (_) {
      // Ignore corrupt cache entries.
    }
    return null;
  }

  static Future<void> clearUser(String serverOrigin) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('$_userPrefix${_encodeKey(serverOrigin)}');
    } catch (_) {}
  }

  static Future<void> saveCatalog({
    required String serverOrigin,
    required String userScope,
    required List<Map<String, dynamic>> products,
    required List<Map<String, dynamic>> categories,
    required Map<String, dynamic> settings,
    Map<String, dynamic>? shift,
    List<Map<String, dynamic>>? discounts,
    List<Map<String, dynamic>>? customers,
  }) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final key = '$_catalogPrefix${_encodeKey('$serverOrigin|$userScope')}';
      await prefs.setString(
        key,
        jsonEncode({
          'products': products,
          'categories': categories,
          'settings': settings,
          'shift': shift,
          if (discounts != null) 'discounts': discounts,
          if (customers != null) 'customers': customers,
          'cached_at': DateTime.now().toIso8601String(),
        }),
      );
    } catch (_) {}
  }

  static Future<Map<String, dynamic>?> loadCatalog({
    required String serverOrigin,
    required String userScope,
  }) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final key = '$_catalogPrefix${_encodeKey('$serverOrigin|$userScope')}';
      final raw = prefs.getString(key);
      if (raw == null || raw.isEmpty) return null;
      final decoded = jsonDecode(raw);
      if (decoded is Map) return Map<String, dynamic>.from(decoded);
    } catch (_) {}
    return null;
  }

  static Future<void> clearCatalog({
    required String serverOrigin,
    required String userScope,
  }) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final key = '$_catalogPrefix${_encodeKey('$serverOrigin|$userScope')}';
      await prefs.remove(key);
    } catch (_) {}
  }
}
