import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../services/api_service.dart';
import '../../utils/money.dart';

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key, required this.api});

  final ApiService api;

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  final List<Map<String, dynamic>> _orders = [];
  int _page = 1;
  int _lastPage = 1;
  bool _busy = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load({bool reset = false}) async {
    setState(() {
      _busy = true;
      _error = null;
      if (reset) {
        _orders.clear();
        _page = 1;
      }
    });
    try {
      final response = await widget.api.getOrderHistory(page: _page);
      final data = response.data as Map;
      if (!mounted) return;
      setState(() {
        _orders.addAll(
          (data['data'] as List).map(
            (row) => Map<String, dynamic>.from(row as Map),
          ),
        );
        _lastPage = (data['meta']?['last_page'] as num?)?.toInt() ?? 1;
      });
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Riwayat order tidak dapat dimuat.');
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _next() async {
    if (_page >= _lastPage) return;
    _page++;
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Riwayat order'),
        actions: [
          IconButton(
            tooltip: 'Muat ulang',
            onPressed: _busy ? null : () => _load(reset: true),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: _error != null
          ? Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(_error!),
                  const SizedBox(height: 8),
                  FilledButton(
                    onPressed: () => _load(reset: true),
                    child: const Text('Coba lagi'),
                  ),
                ],
              ),
            )
          : _orders.isEmpty
          ? Center(
              child: _busy
                  ? const CircularProgressIndicator()
                  : const Text('Belum ada order.'),
            )
          : ListView.separated(
              padding: const EdgeInsets.all(12),
              itemCount: _orders.length + (_page < _lastPage ? 1 : 0),
              separatorBuilder: (_, __) => const Divider(height: 1),
              itemBuilder: (context, index) {
                if (index == _orders.length) {
                  return Padding(
                    padding: const EdgeInsets.all(12),
                    child: Center(
                      child: _busy
                          ? const CircularProgressIndicator()
                          : OutlinedButton(
                              onPressed: _next,
                              child: const Text('Muat lagi'),
                            ),
                    ),
                  );
                }
                final order = _orders[index];
                final createdAt = DateTime.tryParse(
                  '${order['created_at'] ?? ''}',
                )?.toLocal();
                return ListTile(
                  title: Text('${order['order_number'] ?? '-'}'),
                  subtitle: Text(
                    [
                      if (createdAt != null)
                        DateFormat('dd MMM yyyy HH:mm').format(createdAt),
                      '${order['items_count'] ?? 0} item',
                      '${order['status'] ?? ''}',
                    ].join(' • '),
                    style: theme.textTheme.bodySmall,
                  ),
                  trailing: Text(
                    formatMoney((order['total'] as num?) ?? 0),
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                );
              },
            ),
    );
  }
}
