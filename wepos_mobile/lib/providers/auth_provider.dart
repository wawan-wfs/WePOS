import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../models/user.dart';
import '../services/api_service.dart';
import '../services/offline_cache.dart';

class AuthProvider with ChangeNotifier {
  AuthProvider({ApiService? api}) : _api = api ?? ApiService() {
    _api.setUnauthorizedHandler(() {
      if (_user != null && !_disposed) {
        expireSession();
      }
    });
  }

  final ApiService _api;
  User? _user;
  bool _isLoading = false;
  String? _error;
  bool _disposed = false;

  User? get user => _user;
  bool get isLoading => _isLoading;
  String? get error => _error;
  bool get isAuthenticated => _user != null;
  bool get isOwner => _user?.isOwner ?? false;
  Uri? get serverOrigin => _api.origin;

  @override
  void dispose() {
    _disposed = true;
    _api.setUnauthorizedHandler(null);
    super.dispose();
  }

  void _changed() {
    if (!_disposed) notifyListeners();
  }

  Future<bool> init() async {
    try {
      await _api.restoreToken();
      if (_api.isAuthenticated) return await loadUser();
    } catch (_) {
      _error = 'Sesi perangkat tidak bisa dibuka. Silakan masuk lagi.';
      _changed();
    }
    return false;
  }

  Future<void> configureServer(String input) async {
    if (_isLoading || _user != null) throw StateError('Akhiri sesi lebih dahulu.');
    final prefs = await SharedPreferences.getInstance();
    await _api.configureServer(input, prefs);
    _error = null;
    _changed();
  }

  Future<bool> login(String email, String password) async {
    if (_isLoading) return false;
    if (_api.origin == null) {
      _error = 'Atur alamat server sebelum masuk.';
      _changed();
      return false;
    }
    _isLoading = true;
    _error = null;
    _changed();
    try {
      final userJson = await _api.login(email, password);
      _user = User.fromJson(userJson);
      final origin = _api.origin?.toString();
      if (origin != null) {
        await OfflineCache.saveUser(origin, userJson);
      }
      return true;
    } on DioException catch (exception) {
      _error = switch (exception.response?.statusCode) {
        401 => 'Email, kata sandi, atau akun tidak valid.',
        422 => 'Periksa format email dan kata sandi.',
        429 => 'Terlalu banyak percobaan. Coba lagi dalam satu menit.',
        _ => 'Server tidak dapat dihubungi. Periksa koneksi dan alamat server.',
      };
      return false;
    } catch (_) {
      _error = 'Sesi tidak dapat disimpan di perangkat.';
      return false;
    } finally {
      _isLoading = false;
      _changed();
    }
  }

  Future<bool> loadUser() async {
    final origin = _api.origin?.toString();
    try {
      final response = await _api.getProfile();
      final userJson = Map<String, dynamic>.from(response.data as Map);
      _user = User.fromJson(userJson);
      _error = null;
      if (origin != null) {
        await OfflineCache.saveUser(origin, userJson);
      }
      _changed();
      return true;
    } on DioException catch (exception) {
      if (exception.response?.statusCode == 401) {
        await expireSession();
      } else {
        if (origin != null) {
          final cached = await OfflineCache.loadUser(origin);
          if (cached != null) {
            try {
              _user = User.fromJson(cached);
              _error = null;
              _changed();
              return true;
            } catch (_) {}
          }
        }
        _error = 'Server tidak tersambung. Masuk kembali saat online.';
        _changed();
      }
    } catch (_) {
      _error = 'Profil dari server tidak valid.';
      _changed();
    }
    return false;
  }

  Future<void> expireSession() async {
    final origin = _api.origin?.toString();
    try {
      await _api.clearToken();
      if (origin != null) await OfflineCache.clearUser(origin);
    } catch (_) {
      // The in-memory session is already cleared.
    } finally {
      _user = null;
      _error = 'Sesi berakhir. Silakan masuk lagi.';
      _changed();
    }
  }

  Future<void> logout() async {
    if (_isLoading) return;
    final origin = _api.origin?.toString();
    _isLoading = true;
    _changed();
    try {
      await _api.revokeSession();
      if (origin != null) await OfflineCache.clearUser(origin);
      _error = null;
    } catch (_) {
      if (origin != null) await OfflineCache.clearUser(origin);
      _error = 'Keluar dari aplikasi. Pencabutan sesi di server belum terkonfirmasi.';
    } finally {
      _user = null;
      _isLoading = false;
      _changed();
    }
  }
}
