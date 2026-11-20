import 'dart:async';
import 'dart:io';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'api_service.dart';

/// Legacy screens only consult connectivity. Do not send or acknowledge queued
/// events before a store-scoped, replay-safe write API is available.
class SyncService {
  static final SyncService _instance = SyncService._internal();
  factory SyncService() => _instance;
  SyncService._internal();

  bool _isOnline = false;
  final _statusController = StreamController<bool>.broadcast();
  Stream<bool> get onlineStatus => _statusController.stream;
  bool get isOnline => _isOnline;

  Future<bool> checkConnectivity() async {
    var reachable = false;
    final origin = ApiService().origin;
    try {
      if (origin != null &&
          !(await Connectivity().checkConnectivity()).contains(ConnectivityResult.none)) {
        final socket = await Socket.connect(origin.host, origin.port,
          timeout: const Duration(seconds: 3));
        socket.destroy();
        reachable = true;
      }
    } catch (_) {
      // The legacy screens treat failed probes as offline.
    }
    if (_isOnline != reachable) {
      _isOnline = reachable;
      _statusController.add(reachable);
    }
    return reachable;
  }
}
