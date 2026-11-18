import 'dart:async';
import 'dart:io';
import 'package:flutter/foundation.dart';
import 'package:connectivity_plus/connectivity_plus.dart';
import '../config/app_config.dart';
import 'api_service.dart';
import 'database_service.dart';

class SyncService {
  static final SyncService _instance = SyncService._internal();
  factory SyncService() => _instance;
  SyncService._internal();

  final ApiService _api = ApiService();
  final DatabaseService _db = DatabaseService();
  final Connectivity _connectivity = Connectivity();

  bool _isOnline = false;
  bool _isInitialized = false;
  Timer? _syncTimer;

  // Stream controller for connectivity status
  final _statusController = StreamController<bool>.broadcast();
  Stream<bool> get onlineStatus => _statusController.stream;
  bool get isOnline => _isOnline;

  void init() {
    if (_isInitialized) return;
    _isInitialized = true;

    // Initial check
    _checkConnectivity();

    // Listen for connectivity changes
    _connectivity.onConnectivityChanged.listen((results) {
      _checkConnectivity();
    });

    // Periodic sync
    _syncTimer = Timer.periodic(
      Duration(seconds: AppConfig.syncIntervalSeconds),
      (_) => syncAll(),
    );
  }

  Future<bool> checkConnectivity() async {
    return await _checkConnectivity();
  }

  Future<bool> _checkConnectivity() async {
    try {
      // First check network connectivity
      final result = await _connectivity.checkConnectivity();

      if (result.contains(ConnectivityResult.none)) {
        _updateStatus(false);
        return false;
      }

      // Then try to actually reach the server
      final canReachServer = await _pingServer();
      _updateStatus(canReachServer);
      return canReachServer;
    } catch (e) {
      debugPrint('Connectivity check error: $e');
      _updateStatus(false);
      return false;
    }
  }

  Future<bool> _pingServer() async {
    try {
      // Extract host from API URL
      final uri = Uri.parse(AppConfig.webBaseUrl);
      final host = uri.host;
      final port = uri.port;

      // Try to connect to the server
      final socket = await Socket.connect(
        host,
        port,
        timeout: const Duration(seconds: 3),
      );
      socket.destroy();
      return true;
    } catch (e) {
      debugPrint('Server ping failed: $e');
      return false;
    }
  }

  void _updateStatus(bool online) {
    if (_isOnline != online) {
      _isOnline = online;
      _statusController.add(online);
      debugPrint('Connection status: ${online ? "ONLINE" : "OFFLINE"}');

      if (online) {
        // Sync when coming back online
        syncAll();
      }
    }
  }

  Future<void> syncAll() async {
    if (!_isOnline) {
      await _checkConnectivity();
      if (!_isOnline) return;
    }

    try {
      await syncOrders();
      await syncAttendance();
      await refreshCache();
    } catch (e) {
      debugPrint('Sync error: $e');
    }
  }

  Future<void> syncOrders() async {
    try {
      final unsyncedOrders = await _db.getUnsyncedOrders();

      for (final order in unsyncedOrders) {
        try {
          final response = await _api.createOrder(order);
          if (response.statusCode == 200 || response.statusCode == 201) {
            await _db.markOrderSynced(order['id']);
            debugPrint('Order synced: ${order['order_number']}');
          }
        } catch (e) {
          debugPrint('Failed to sync order: $e');
        }
      }
    } catch (e) {
      debugPrint('Sync orders error: $e');
    }
  }

  Future<void> syncAttendance() async {
    try {
      final unsyncedLogs = await _db.getUnsyncedAttendance();

      for (final log in unsyncedLogs) {
        try {
          // Sync logic here
          await _db.markAttendanceSynced(log['id']);
        } catch (e) {
          debugPrint('Failed to sync attendance: $e');
        }
      }
    } catch (e) {
      debugPrint('Sync attendance error: $e');
    }
  }

  Future<void> refreshCache() async {
    if (!_isOnline) return;

    try {
      // Refresh products
      final productsResponse = await _api.getProducts();
      if (productsResponse.statusCode == 200) {
        final rawData = productsResponse.data;
        List<dynamic> dataList;

        if (rawData is Map && rawData.containsKey('data')) {
          dataList = rawData['data'] as List<dynamic>;
        } else if (rawData is List) {
          dataList = rawData;
        } else {
          dataList = [];
        }

        final data = dataList.map((e) => e as Map<String, dynamic>).toList();
        await _db.cacheProducts(data);
      }

      // Refresh categories
      final categoriesResponse = await _api.getCategories();
      if (categoriesResponse.statusCode == 200) {
        final rawData = categoriesResponse.data;
        List<dynamic> dataList;

        if (rawData is Map && rawData.containsKey('data')) {
          dataList = rawData['data'] as List<dynamic>;
        } else if (rawData is List) {
          dataList = rawData;
        } else {
          dataList = [];
        }

        final data = dataList.map((e) => e as Map<String, dynamic>).toList();
        await _db.cacheCategories(data);
      }

      debugPrint('Cache refreshed successfully');
    } catch (e) {
      debugPrint('Refresh cache error: $e');
    }
  }

  void dispose() {
    _syncTimer?.cancel();
    _statusController.close();
  }
}
