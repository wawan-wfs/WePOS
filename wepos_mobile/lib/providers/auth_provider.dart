import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../models/user.dart';
import '../services/api_service.dart';

class AuthProvider with ChangeNotifier {
  final ApiService _api = ApiService();

  User? _user;
  bool _isLoading = false;
  String? _error;

  User? get user => _user;
  bool get isLoading => _isLoading;
  String? get error => _error;
  bool get isAuthenticated => _user != null;
  bool get isOwner => _user?.isOwner ?? false;

  Future<bool> init() async {
    await _api.loadToken();
    if (_api.isAuthenticated) {
      return await loadUser();
    }
    return false;
  }

  Future<bool> login(String email, String password) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final response = await _api.login(email, password);

      if (response.statusCode == 200) {
        final data = response.data;
        await _api.setToken(data['token']);
        _user = User.fromJson(data['user']);

        // Save user data
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('user_name', _user!.name);
        await prefs.setString('user_role', _user!.role ?? '');

        _isLoading = false;
        notifyListeners();
        return true;
      }
    } catch (e) {
      _error = 'Login gagal. Periksa email dan password.';
    }

    _isLoading = false;
    notifyListeners();
    return false;
  }

  Future<bool> loadUser() async {
    try {
      final response = await _api.getProfile();
      if (response.statusCode == 200) {
        _user = User.fromJson(response.data);
        notifyListeners();
        return true;
      }
    } catch (e) {
      // Token invalid
      await logout();
    }
    return false;
  }

  Future<void> logout() async {
    await _api.clearToken();
    _user = null;

    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('user_name');
    await prefs.remove('user_role');

    notifyListeners();
  }
}
