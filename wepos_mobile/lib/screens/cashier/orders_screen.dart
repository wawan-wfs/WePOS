import 'dart:convert';

import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../../models/store_settings.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../services/thermal_printer_service.dart';
import '../../utils/money.dart';

/// Deterministic key: retrying the same reason for the same order reuses the
/// checkpoint on the server, so a lost response cannot refund twice.
String refundKeyFor(int orderId, String reason) {
  var hash = 0x811c9dc5;
  for (final unit in utf8.encode(reason.trim())) {
    hash = ((hash ^ unit) * 0x01000193) & 0xffffffff;
  }
  return 'm-refund-$orderId-${hash.toRadixString(16).padLeft(8, '0')}';
}

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({
    super.key,
    required this.api,
    this.settings,
    this.printer,
  });

  final ApiService api;
  final StoreSettings? settings;
  final ThermalPrinterService? printer;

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
    } on DioException catch (exception) {
      if (!mounted) return;
      if (exception.response?.statusCode == 401) {
        await context.read<AuthProvider>().expireSession();
        return;
      }
      setState(() => _error = 'Riwayat order tidak dapat dimuat.');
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

  bool _canRefund(Map<String, dynamic> order, AuthProvider auth) {
    if (!(auth.user?.canRefund ?? false)) return false;
    if (order['payment_status'] != 'paid') return false;
    if (order['status'] != 'completed') return false;
    return order['order_type'] != 'refund';
  }

  Future<void> _openRefund(Map<String, dynamic> order) async {
    final reason = await showDialog<String>(
      context: context,
      builder: (_) => _RefundDialog(orderNumber: '${order['order_number'] ?? '-'}'),
    );
    if (reason == null || !mounted) return;

    final orderId = (order['id'] as num).toInt();
    final key = refundKeyFor(orderId, reason);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await widget.api.refundOrder(orderId, reason, key);
      if (!mounted) return;
      messenger.showSnackBar(
        SnackBar(content: Text('Order ${order['order_number'] ?? orderId} direfund.')),
      );
      await _load(reset: true);
    } on DioException catch (exception) {
      if (!mounted) return;
      final status = exception.response?.statusCode;
      if (status == 401) {
        await context.read<AuthProvider>().expireSession();
        return;
      }
      final data = exception.response?.data;
      final message = data is Map && data['message'] is String
          ? data['message'] as String
          : 'Refund gagal. Periksa koneksi lalu coba lagi.';
      messenger.showSnackBar(SnackBar(content: Text(message)));
    } catch (_) {
      if (!mounted) return;
      messenger.showSnackBar(
        const SnackBar(content: Text('Refund gagal. Coba lagi.')),
      );
    }
  }

  Future<void> _openOrderDetail(Map<String, dynamic> summary) async {
    final orderId = (summary['id'] as num?)?.toInt();
    if (orderId == null) return;
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _OrderDetailSheet(
        api: widget.api,
        orderId: orderId,
        summary: summary,
        settings: widget.settings,
        printer: widget.printer ?? ThermalPrinterService(),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final auth = context.watch<AuthProvider>();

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
      body: SafeArea(
        child: _error != null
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
            : RefreshIndicator(
                onRefresh: () => _load(reset: true),
                child: ListView.separated(
                  padding: const EdgeInsets.all(12),
                  itemCount: _orders.length + (_page < _lastPage ? 1 : 0),
                  separatorBuilder: (_, _) => const Divider(height: 1),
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
                      onTap: () => _openOrderDetail(order),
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
                      trailing: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(
                            formatMoney((order['total'] as num?) ?? 0),
                            style: const TextStyle(
                              fontWeight: FontWeight.w600,
                              fontFeatures: [FontFeature.tabularFigures()],
                            ),
                          ),
                          if (widget.printer != null)
                            IconButton(
                              tooltip: 'Detail & cetak struk',
                              onPressed: () => _openOrderDetail(order),
                              icon: const Icon(Icons.print_outlined),
                            ),
                          if (_canRefund(order, auth))
                            IconButton(
                              tooltip: 'Refund order',
                              onPressed: () => _openRefund(order),
                              icon: const Icon(Icons.undo),
                            ),
                        ],
                      ),
                    );
                  },
                ),
              ),
      ),
    );
  }
}

class _RefundDialog extends StatefulWidget {
  const _RefundDialog({required this.orderNumber});

  final String orderNumber;

  @override
  State<_RefundDialog> createState() => _RefundDialogState();
}

class _RefundDialogState extends State<_RefundDialog> {
  final _controller = TextEditingController();
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _submit() {
    final reason = _controller.text.trim();
    if (reason.length < 3) {
      setState(() => _error = 'Alasan minimal 3 karakter.');
      return;
    }
    Navigator.of(context).pop(reason);
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('Refund ${widget.orderNumber}'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Stok dan poin pelanggan akan dikembalikan. Tindakan ini tercatat.'),
          const SizedBox(height: 12),
          TextField(
            controller: _controller,
            autofocus: true,
            maxLength: 255,
            decoration: InputDecoration(
              labelText: 'Alasan refund',
              errorText: _error,
              border: const OutlineInputBorder(),
            ),
            onChanged: (_) {
              if (_error != null) setState(() => _error = null);
            },
            onSubmitted: (_) => _submit(),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Batal'),
        ),
        FilledButton(onPressed: _submit, child: const Text('Kirim')),
      ],
    );
  }
}

class _OrderDetailSheet extends StatefulWidget {
  const _OrderDetailSheet({
    required this.api,
    required this.orderId,
    required this.summary,
    required this.settings,
    required this.printer,
  });

  final ApiService api;
  final int orderId;
  final Map<String, dynamic> summary;
  final StoreSettings? settings;
  final ThermalPrinterService printer;

  @override
  State<_OrderDetailSheet> createState() => _OrderDetailSheetState();
}

class _OrderDetailSheetState extends State<_OrderDetailSheet> {
  Map<String, dynamic>? _detail;
  bool _loading = true;
  bool _printing = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await widget.api.getOrderById(widget.orderId);
      final data = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      if (mounted) setState(() => _detail = data);
    } catch (_) {
      if (mounted) setState(() => _error = 'Detail order gagal dimuat.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _copyReceipt() async {
    final order = _detail;
    if (order == null) return;
    final messenger = ScaffoldMessenger.of(context);
    final content = ThermalPrinterService.formatReceiptFromOrder(
      order,
      widget.settings,
    );
    await Clipboard.setData(ClipboardData(text: content));
    if (mounted) {
      messenger.showSnackBar(
        const SnackBar(content: Text('Teks struk disalin — siap ditempel ke WhatsApp.')),
      );
    }
  }

  Future<void> _print() async {
    final order = _detail;
    if (order == null) return;
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _printing = true);
    try {
      final content = ThermalPrinterService.formatReceiptFromOrder(
        order,
        widget.settings,
      );
      await widget.printer.printReceipt(content);
      if (mounted) {
        messenger.showSnackBar(
          const SnackBar(content: Text('Struk terkirim ke printer.')),
        );
      }
    } catch (error) {
      if (mounted) {
        messenger.showSnackBar(
          SnackBar(content: Text(error.toString().replaceFirst('Bad state: ', ''))),
        );
      }
    } finally {
      if (mounted) setState(() => _printing = false);
    }
  }

  double _num(dynamic value) =>
      value is num ? value.toDouble() : double.tryParse('$value') ?? 0;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final order = _detail;
    final items = (order?['items'] as List? ?? const [])
        .whereType<Map>()
        .map(Map<String, dynamic>.from)
        .toList();

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: _loading
            ? const SizedBox(
                height: 180,
                child: Center(child: CircularProgressIndicator()),
              )
            : _error != null || order == null
            ? Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(_error ?? 'Detail order tidak tersedia.'),
                  const SizedBox(height: 8),
                  FilledButton(onPressed: _load, child: const Text('Coba lagi')),
                ],
              )
            : SingleChildScrollView(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            '${order['order_number'] ?? widget.summary['order_number']}',
                            style: theme.textTheme.titleLarge,
                          ),
                        ),
                        Chip(label: Text('${order['status'] ?? ''}')),
                      ],
                    ),
                    const SizedBox(height: 8),
                    for (final item in items)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 3),
                        child: Row(
                          children: [
                            Expanded(
                              child: Text('${item['quantity']}× ${item['name'] ?? ''}'),
                            ),
                            Text(
                              formatMoney(_num(item['subtotal'])),
                              style: const TextStyle(
                                fontFeatures: [FontFeature.tabularFigures()],
                              ),
                            ),
                          ],
                        ),
                      ),
                    const Divider(height: 16),
                    Row(
                      children: [
                        const Text('Total', style: TextStyle(fontWeight: FontWeight.w700)),
                        const Spacer(),
                        Text(
                          formatMoney(_num(order['total'])),
                          style: const TextStyle(
                            fontWeight: FontWeight.w700,
                            fontFeatures: [FontFeature.tabularFigures()],
                          ),
                        ),
                      ],
                    ),
                    if (_num(order['change_amount']) > 0)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Row(
                          children: [
                            const Text('Kembalian'),
                            const Spacer(),
                            Text(formatMoney(_num(order['change_amount']))),
                          ],
                        ),
                      ),
                    const SizedBox(height: 16),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton.icon(
                            onPressed: _copyReceipt,
                            icon: const Icon(Icons.copy_outlined, size: 18),
                            label: const Text('Salin Struk (WA)'),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: FilledButton.icon(
                            onPressed: _printing ? null : _print,
                            icon: _printing
                                ? const SizedBox(
                                    width: 16,
                                    height: 16,
                                    child: CircularProgressIndicator(strokeWidth: 2),
                                  )
                                : const Icon(Icons.print_outlined),
                            label: const Text('Cetak struk'),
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
}
