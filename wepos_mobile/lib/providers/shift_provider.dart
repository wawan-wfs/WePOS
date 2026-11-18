import 'package:flutter/foundation.dart';
import '../models/shift.dart';
import '../services/api_service.dart';

class ShiftProvider with ChangeNotifier {
  final ApiService _api = ApiService();

  Shift? _currentShift;
  ShiftSummary? _summary;
  bool _isLoading = false;
  String? _error;

  Shift? get currentShift => _currentShift;
  ShiftSummary? get summary => _summary;
  bool get isLoading => _isLoading;
  String? get error => _error;
  bool get hasActiveShift => _currentShift != null && _currentShift!.isOpen;

  Future<void> loadCurrentShift() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final response = await _api.getCurrentShift();
      if (response.statusCode == 200) {
        final hasShift = response.data['has_shift'] ?? false;
        if (hasShift) {
          _currentShift = Shift.fromJson(response.data['shift']);
        } else {
          _currentShift = null;
        }
      }
    } catch (e) {
      _error = 'Gagal memuat shift: $e';
      debugPrint(_error);
    }

    _isLoading = false;
    notifyListeners();
  }

  Future<bool> openShift(double openingCash, {String? notes}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final response = await _api.openShift(openingCash, notes: notes);
      if (response.statusCode == 201) {
        _currentShift = Shift.fromJson(response.data['shift']);
        _isLoading = false;
        notifyListeners();
        return true;
      } else {
        _error = response.data['message'] ?? 'Gagal membuka shift';
      }
    } catch (e) {
      _error = 'Gagal membuka shift: $e';
      debugPrint(_error);
    }

    _isLoading = false;
    notifyListeners();
    return false;
  }

  Future<bool> closeShift(double closingCash, {String? notes}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final response = await _api.closeShift(closingCash, notes: notes);
      if (response.statusCode == 200) {
        _currentShift = Shift.fromJson(response.data['shift']);
        _isLoading = false;
        notifyListeners();
        return true;
      } else {
        _error = response.data['message'] ?? 'Gagal menutup shift';
      }
    } catch (e) {
      _error = 'Gagal menutup shift: $e';
      debugPrint(_error);
    }

    _isLoading = false;
    notifyListeners();
    return false;
  }

  Future<void> loadSummary() async {
    _isLoading = true;
    notifyListeners();

    try {
      final response = await _api.getShiftSummary();
      if (response.statusCode == 200) {
        _summary = ShiftSummary.fromJson(response.data);
      }
    } catch (e) {
      debugPrint('Load summary error: $e');
    }

    _isLoading = false;
    notifyListeners();
  }

  void clearShift() {
    _currentShift = null;
    _summary = null;
    notifyListeners();
  }
}
