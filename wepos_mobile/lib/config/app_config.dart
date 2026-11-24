import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

class AppConfig {
  static const originKey = 'wepos_server_origin';
  static const legacyApiKey = 'api_base_url';
  static const legacyWebKey = 'web_base_url';
  static const defaultOrigin = String.fromEnvironment('WEPOS_SERVER_ORIGIN');

  static const appVersion = '1.0.0';
  static const syncIntervalSeconds = 30;
  static const maxOfflineOrders = 100;
  static const faceMatchThreshold = 0.5;
  static const pinLength = 6;

  static Uri serverOrigin(String input, {bool allowHttp = kDebugMode}) {
    final value = input.trim();
    final uri = Uri.tryParse(value);
    if (uri == null ||
        value.contains(RegExp(r'[\s\\]')) ||
        uri.host.isEmpty ||
        uri.authority.contains('@') ||
        uri.hasQuery ||
        uri.hasFragment ||
        (uri.path.isNotEmpty && uri.path != '/') ||
        !(uri.scheme == 'https' || (allowHttp && uri.scheme == 'http')) ||
        uri.port < 1 ||
        uri.port > 65535) {
      throw const FormatException('Masukkan alamat server HTTPS tanpa path.');
    }

    return Uri(
      scheme: uri.scheme,
      host: uri.host.toLowerCase(),
      port: uri.hasPort ? uri.port : null,
    );
  }

  static Future<Uri?> loadOrigin(SharedPreferences prefs) async {
    for (final key in ['auth_token', 'user_name', 'user_role']) {
      if (prefs.containsKey(key)) await prefs.remove(key);
    }
    final saved = prefs.getString(originKey);
    final legacyApi = prefs.getString(legacyApiKey);
    final legacyWeb = prefs.getString(legacyWebKey);
    final legacyOrigin = legacyApi?.replaceFirst(RegExp(r'/api(?:/v1)?/?$'), '');
    for (final address in [saved, legacyOrigin, legacyWeb, defaultOrigin]) {
      if (address == null || address.isEmpty) continue;
      try {
        return serverOrigin(address);
      } on FormatException {
        continue;
      }
    }
    return null;
  }
}
