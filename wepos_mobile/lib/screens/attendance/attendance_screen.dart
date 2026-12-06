import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';

import '../../services/api_service.dart';

class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key, required this.api});

  final ApiService api;

  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  final _notesController = TextEditingController();
  String _pin = '';
  bool _submitting = false;
  bool _loadingEmployees = true;
  String? _loadError;
  List<Map<String, dynamic>> _employees = const [];

  bool? _feedbackSuccess;
  String? _feedbackMessage;

  @override
  void initState() {
    super.initState();
    _fetchEmployees();
  }

  @override
  void dispose() {
    _notesController.dispose();
    super.dispose();
  }

  Future<void> _fetchEmployees() async {
    setState(() {
      _loadingEmployees = true;
      _loadError = null;
    });

    try {
      final res = await widget.api.getEmployees();
      final body = res.data;
      final list = body is Map && body['data'] is List
          ? List<Map<String, dynamic>>.from(
              (body['data'] as List).map(
                (item) => Map<String, dynamic>.from(item as Map),
              ),
            )
          : <Map<String, dynamic>>[];

      if (!mounted) return;
      setState(() {
        _employees = list;
        _loadingEmployees = false;
      });
    } on DioException catch (e) {
      if (!mounted) return;
      setState(() {
        _loadingEmployees = false;
        _loadError = _extractDioError(e, 'Gagal memuat daftar staf.');
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _loadingEmployees = false;
        _loadError = 'Gagal memuat daftar staf.';
      });
    }
  }

  String _extractDioError(DioException e, String fallback) {
    final data = e.response?.data;
    if (data is Map && data['message'] is String) {
      return data['message'] as String;
    }
    return fallback;
  }

  void _appendDigit(String digit) {
    if (_pin.length >= 6) return;
    setState(() {
      _pin += digit;
      _feedbackMessage = null;
    });
  }

  void _backspace() {
    if (_pin.isEmpty) return;
    setState(() {
      _pin = _pin.substring(0, _pin.length - 1);
    });
  }

  Future<void> _submitPin(String mode) async {
    if (_submitting || _pin.length != 6) {
      setState(() {
        _feedbackSuccess = false;
        _feedbackMessage = 'Masukkan tepat 6 digit PIN karyawan.';
      });
      return;
    }

    setState(() {
      _submitting = true;
      _feedbackMessage = null;
    });

    try {
      final notes = _notesController.text.trim();
      final res = await widget.api.pinCheckIn(
        _pin,
        mode,
        notes: notes.isEmpty ? null : notes,
      );
      final data = res.data is Map && (res.data as Map)['data'] is Map
          ? (res.data as Map)['data'] as Map
          : null;
      final name = data?['user_name']?.toString() ?? 'Karyawan';

      if (!mounted) return;
      setState(() {
        _pin = '';
        _notesController.clear();
        _feedbackSuccess = true;
        _feedbackMessage = mode == 'in'
            ? 'Clock-in PIN berhasil untuk $name.'
            : 'Clock-out PIN berhasil untuk $name.';
      });
      await _fetchEmployees();
    } on DioException catch (e) {
      if (!mounted) return;
      setState(() {
        _feedbackSuccess = false;
        _feedbackMessage = _extractDioError(e, 'PIN tidak valid atau gagal diproses.');
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _feedbackSuccess = false;
        _feedbackMessage = 'Terjadi kesalahan saat memproses PIN.';
      });
    } finally {
      if (mounted) {
        setState(() {
          _submitting = false;
        });
      }
    }
  }

  Future<void> _submitFaceCheckIn(
    int employeeId,
    String employeeName,
    String mode,
  ) async {
    if (_submitting) return;
    setState(() {
      _submitting = true;
      _feedbackMessage = null;
    });

    try {
      await widget.api.faceCheckIn(
        employeeId,
        mode,
        matchScore: 1.0,
      );
      if (!mounted) return;
      setState(() {
        _feedbackSuccess = true;
        _feedbackMessage = mode == 'in'
            ? 'Face check-in berhasil untuk $employeeName.'
            : 'Face check-out berhasil untuk $employeeName.';
      });
      await _fetchEmployees();
    } on DioException catch (e) {
      if (!mounted) return;
      setState(() {
        _feedbackSuccess = false;
        _feedbackMessage = _extractDioError(e, 'Absensi wajah gagal diproses.');
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _feedbackSuccess = false;
        _feedbackMessage = 'Absensi wajah gagal diproses.';
      });
    } finally {
      if (mounted) {
        setState(() {
          _submitting = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final colors = theme.colorScheme;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Absensi & Kiosk Staf'),
          bottom: const TabBar(
            tabs: [
              Tab(icon: Icon(Icons.dialpad_outlined), text: 'Keypad PIN'),
              Tab(icon: Icon(Icons.face_retouching_natural), text: 'Staf & Face'),
            ],
          ),
        ),
        body: Column(
          children: [
            if (_feedbackMessage != null)
              Container(
                width: double.infinity,
                margin: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: (_feedbackSuccess == true ? colors.primary : colors.error)
                      .withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(
                    color: _feedbackSuccess == true ? colors.primary : colors.error,
                  ),
                ),
                child: Row(
                  children: [
                    Icon(
                      _feedbackSuccess == true
                          ? Icons.check_circle_outline
                          : Icons.error_outline,
                      color: _feedbackSuccess == true ? colors.primary : colors.error,
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        _feedbackMessage!,
                        style: theme.textTheme.bodyMedium?.copyWith(
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            Expanded(
              child: TabBarView(
                children: [
                  _buildPinTab(theme, colors),
                  _buildRosterTab(theme, colors),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildPinTab(ThemeData theme, ColorScheme colors) {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 400),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                'Masukkan 6 Digit PIN Staf',
                textAlign: TextAlign.center,
                style: theme.textTheme.titleMedium?.copyWith(
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: 16),
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: List.generate(6, (idx) {
                  final filled = idx < _pin.length;
                  return Container(
                    width: 42,
                    height: 48,
                    margin: const EdgeInsets.symmetric(horizontal: 4),
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: colors.surfaceContainerHighest,
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(
                        color: filled ? colors.primary : colors.outline,
                        width: filled ? 1.6 : 1,
                      ),
                    ),
                    child: Text(
                      filled ? '•' : '',
                      style: theme.textTheme.headlineSmall?.copyWith(
                        color: colors.primary,
                      ),
                    ),
                  );
                }),
              ),
              const SizedBox(height: 18),
              GridView.count(
                crossAxisCount: 3,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: 10,
                crossAxisSpacing: 10,
                childAspectRatio: 1.5,
                children: [
                  for (final d in ['1', '2', '3', '4', '5', '6', '7', '8', '9'])
                    OutlinedButton(
                      onPressed: _submitting ? null : () => _appendDigit(d),
                      child: Text(
                        d,
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                      ),
                    ),
                  OutlinedButton(
                    onPressed: _submitting
                        ? null
                        : () => setState(() {
                              _pin = '';
                            }),
                    child: const Text('Clear'),
                  ),
                  OutlinedButton(
                    onPressed: _submitting ? null : () => _appendDigit('0'),
                    child: const Text(
                      '0',
                      style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                    ),
                  ),
                  OutlinedButton(
                    onPressed: _submitting ? null : _backspace,
                    child: const Icon(Icons.backspace_outlined, size: 20),
                  ),
                ],
              ),
              const SizedBox(height: 14),
              TextField(
                controller: _notesController,
                decoration: const InputDecoration(
                  labelText: 'Catatan shift (opsional)',
                  hintText: 'Mis. Shift pagi',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 16),
              Row(
                children: [
                  Expanded(
                    child: FilledButton.icon(
                      onPressed:
                          _submitting || _pin.length != 6 ? null : () => _submitPin('in'),
                      icon: const Icon(Icons.login),
                      label: const Text('Masuk'),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed:
                          _submitting || _pin.length != 6 ? null : () => _submitPin('out'),
                      icon: const Icon(Icons.logout),
                      label: const Text('Keluar'),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildRosterTab(ThemeData theme, ColorScheme colors) {
    if (_loadingEmployees) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_loadError != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_loadError!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              FilledButton(
                onPressed: _fetchEmployees,
                child: const Text('Muat Ulang'),
              ),
            ],
          ),
        ),
      );
    }

    if (_employees.isEmpty) {
      return RefreshIndicator(
        onRefresh: _fetchEmployees,
        child: ListView(
          children: const [
            SizedBox(height: 120),
            Center(child: Text('Belum ada daftar staf aktif di outlet ini.')),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _fetchEmployees,
      child: ListView.separated(
        padding: const EdgeInsets.all(16),
        itemCount: _employees.length,
        separatorBuilder: (_, _) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          final staff = _employees[index];
          final id = (staff['id'] as num).toInt();
          final name = staff['name']?.toString() ?? 'Staf';
          final hasPin = staff['has_pin'] == true;
          final hasFace = staff['has_face'] == true;
          final clockedIn = staff['is_clocked_in'] == true;

          return Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Row(
                children: [
                  CircleAvatar(
                    backgroundColor: colors.primaryContainer,
                    child: Text(
                      name.isNotEmpty ? name.substring(0, 1).toUpperCase() : '?',
                      style: TextStyle(
                        color: colors.onPrimaryContainer,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          name,
                          style: theme.textTheme.titleSmall?.copyWith(
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Wrap(
                          spacing: 6,
                          runSpacing: 4,
                          children: [
                            _StatusChip(
                              label: clockedIn ? 'Bertugas' : 'Off Shift',
                              color: clockedIn ? colors.primary : colors.outline,
                            ),
                            if (hasFace)
                              _StatusChip(
                                label: 'Wajah Siap',
                                color: colors.secondary,
                              ),
                            if (hasPin)
                              _StatusChip(
                                label: 'PIN Aktif',
                                color: colors.outline,
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  FilledButton(
                    onPressed: _submitting
                        ? null
                        : () => _submitFaceCheckIn(
                              id,
                              name,
                              clockedIn ? 'out' : 'in',
                            ),
                    child: Text(clockedIn ? 'Keluar' : 'Masuk'),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _StatusChip extends StatelessWidget {
  const _StatusChip({required this.label, required this.color});

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: color.withValues(alpha: 0.5)),
      ),
      child: Text(
        label,
        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: color),
      ),
    );
  }
}
