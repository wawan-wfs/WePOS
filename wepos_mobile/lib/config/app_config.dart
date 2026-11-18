import 'package:shared_preferences/shared_preferences.dart';

class AppConfig {
  // Default API Configuration
  static String _apiBaseUrl = 'http://192.168.1.5:8000/api';
  static String _webBaseUrl = 'http://192.168.1.5:8000';

  // Getters
  static String get apiBaseUrl => _apiBaseUrl;
  static String get webBaseUrl => _webBaseUrl;

  // Setters (for dynamic configuration)
  static Future<void> setUrls(String apiUrl, String webUrl) async {
    _apiBaseUrl = apiUrl;
    _webBaseUrl = webUrl;

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('api_base_url', apiUrl);
    await prefs.setString('web_base_url', webUrl);
  }

  static Future<void> loadSavedUrls() async {
    final prefs = await SharedPreferences.getInstance();
    _apiBaseUrl = prefs.getString('api_base_url') ?? _apiBaseUrl;
    _webBaseUrl = prefs.getString('web_base_url') ?? _webBaseUrl;
  }

  // App Info
  static const String appName = 'WePOS Mobile';
  static const String appVersion = '1.0.0';

  // Settings Password
  static const String settingsPassword = 'WePOSbyWFS';

  // Offline Sync
  static const int syncIntervalSeconds = 30;
  static const int maxOfflineOrders = 100;

  // Face Recognition
  static const double faceMatchThreshold = 0.5;

  // PIN
  static const int pinLength = 6;
}
