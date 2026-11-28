import 'package:flutter/material.dart';

import '../../models/order.dart';
import '../../models/store_settings.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/checkout_service.dart';
import '../../utils/money.dart';

class CartSheet extends StatefulWidget {
  const CartSheet({
    super.key,
    required this.api,
    required this.checkout,
    required this.items,
    required this.settings,
    required this.shiftOpen,
    required this.origin,
  });

  final ApiService api;
  final CheckoutService checkout;
  final List<CartItem> items;
  final StoreSettings? settings;
  final bool shiftOpen;
  final String origin;

  @override
  State<CartSheet> createState() => _CartSheetState();
}

class _CartSheetState extends State<CartSheet> {
  late final List<CartItem> _items = widget.items
      .map(
        (item) => CartItem(
          product: item.product,
          variant: item.variant,
          quantity: item.quantity,
          notes: item.notes,
          modifiers: item.modifiers,
        ),
      )
      .toList();
  String _orderType = 'takeaway';
  final _table = TextEditingController();
  bool _busy = false;

  CheckoutTotals get _totals => CheckoutTotals.forCart(
    _items,
    widget.settings ??
        StoreSettings(
          id: 0,
          name: '',
          taxRate: 0,
          serviceCharge: 0,
        ),
  );

  @override
  void dispose() {
    _table.dispose();
    super.dispose();
  }

  Future<void> _pay() async {
    if (!widget.shiftOpen) {
      _snack('Shift belum dibuka. Buka shift di kasir web.');
      return;
    }
    if (_items.isEmpty) return;

    final totals = _totals;
    final payment = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => PaymentSheet(
        totals: totals,
        busy: _busy,
        onConfirm: (method, amount, reference) => Navigator.of(context).pop({
          'payment_method': method,
          'amount': amount,
          if (reference != null && reference.isNotEmpty) 'reference': reference,
        }),
      ),
    );
    if (payment == null || !mounted) return;

    setState(() => _busy = true);
    try {
      final entry = await widget.checkout.submit(
        items: _items,
        origin: widget.origin,
        orderType: _orderType,
        tableNumber: _orderType == 'dine_in' ? _table.text : null,
        payments: [payment],
      );

      if (!mounted) return;
      setState(() => _busy = false);

      if (entry.isConfirmed) {
        await showDialog<void>(
          context: context,
          builder: (_) => ReceiptDialog(entry: entry),
        );
        if (mounted) Navigator.of(context).pop(true);
        return;
      }

      if (entry.status == OutboxStatus.needsAttention) {
        await showDialog<void>(
          context: context,
          builder: (_) => AlertDialog(
            title: const Text('Checkout ditolak'),
            content: Text(
              entry.lastError ??
                  'Server menolak checkout. Periksa antrean checkout.',
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.of(context).pop(),
                child: const Text('Tutup'),
              ),
            ],
          ),
        );
        return;
      }

      await showDialog<void>(
        context: context,
        builder: (_) => AlertDialog(
          title: const Text('Tersimpan di antrean'),
          content: const Text(
            'Checkout sudah disimpan di perangkat dan akan dikirim otomatis '
            'saat koneksi tersedia. Jangan membuat pembayaran baru untuk '
            'keranjang ini.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(context).pop(),
              child: const Text('Mengerti'),
            ),
          ],
        ),
      );
      if (mounted) Navigator.of(context).pop(true);
    } catch (error) {
      if (!mounted) return;
      setState(() => _busy = false);
      _snack('Checkout gagal disimpan. Coba lagi.');
    }
  }

  void _snack(String message) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final totals = _totals;

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.of(context).viewInsets.bottom + 16,
        ),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text('Keranjang', style: theme.textTheme.titleLarge),
              const SizedBox(height: 8),
              SegmentedButton<String>(
                segments: const [
                  ButtonSegment(value: 'dine_in', label: Text('Dine-in')),
                  ButtonSegment(value: 'takeaway', label: Text('Bawa pulang')),
                  ButtonSegment(value: 'delivery', label: Text('Kirim')),
                ],
                selected: {_orderType},
                onSelectionChanged: (value) =>
                    setState(() => _orderType = value.first),
              ),
              if (_orderType == 'dine_in')
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: TextField(
                    controller: _table,
                    decoration: const InputDecoration(
                      labelText: 'Nomor meja',
                      isDense: true,
                      border: OutlineInputBorder(),
                    ),
                  ),
                ),
              const SizedBox(height: 8),
              for (final item in _items) ...[
                Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(item.displayName),
                          if (item.modifiers.isNotEmpty)
                            Text(
                              item.modifiers
                                  .map((modifier) => modifier.optionName)
                                  .join(', '),
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: theme.colorScheme.onSurfaceVariant,
                              ),
                            ),
                        ],
                      ),
                    ),
                    IconButton(
                      onPressed: item.quantity > 1
                          ? () => setState(() => item.quantity--)
                          : () => setState(() => _items.remove(item)),
                      icon: const Icon(Icons.remove_circle_outline),
                    ),
                    Text('${item.quantity}'),
                    IconButton(
                      onPressed: () => setState(() => item.quantity++),
                      icon: const Icon(Icons.add_circle_outline),
                    ),
                    SizedBox(
                      width: 96,
                      child: Text(
                        formatMoney(item.subtotal),
                        textAlign: TextAlign.end,
                      ),
                    ),
                  ],
                ),
                const Divider(height: 8),
              ],
              _totalRow('Subtotal', totals.subtotal),
              if (totals.service > 0)
                _totalRow('Service charge', totals.service),
              if (totals.tax > 0)
                _totalRow(
                  widget.settings?.taxInclusive == true
                      ? 'Pajak (termasuk)'
                      : 'Pajak',
                  totals.tax,
                ),
              _totalRow('Total', totals.total, bold: true),
              if (widget.settings?.taxInclusive != true)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    'Total akhir dihitung server.',
                    style: theme.textTheme.bodySmall,
                  ),
                ),
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(
                  onPressed: _busy || _items.isEmpty || !widget.shiftOpen
                      ? null
                      : _pay,
                  icon: _busy
                      ? const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.payments_outlined),
                  label: Text(
                    _busy ? 'Memproses…' : 'Bayar ${formatMoney(totals.total)}',
                  ),
                ),
              ),
              if (!widget.shiftOpen)
                const Padding(
                  padding: EdgeInsets.only(top: 8),
                  child: Text('Shift belum dibuka. Pembayaran dinonaktifkan.'),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _totalRow(String label, double value, {bool bold = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: bold ? const TextStyle(fontWeight: FontWeight.w700) : null,
            ),
          ),
          Text(
            formatMoney(value),
            style: bold ? const TextStyle(fontWeight: FontWeight.w700) : null,
          ),
        ],
      ),
    );
  }
}

class PaymentSheet extends StatefulWidget {
  const PaymentSheet({
    super.key,
    required this.totals,
    required this.busy,
    required this.onConfirm,
  });

  final CheckoutTotals totals;
  final bool busy;
  final void Function(String method, double amount, String? reference) onConfirm;

  @override
  State<PaymentSheet> createState() => _PaymentSheetState();
}

class _PaymentSheetState extends State<PaymentSheet> {
  String _method = 'cash';
  late final TextEditingController _amount = TextEditingController(
    text: widget.totals.total.toStringAsFixed(0),
  );
  final _reference = TextEditingController();

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    super.dispose();
  }

  double? get _entered => double.tryParse(
    _amount.text.replaceAll(RegExp(r'[^0-9]'), ''),
  );

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isCash = _method == 'cash';
    final amount = _entered ?? 0;
    final change = isCash ? amount - widget.totals.total : 0.0;

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.of(context).viewInsets.bottom + 16,
        ),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text('Pembayaran', style: theme.textTheme.titleLarge),
              const SizedBox(height: 4),
              Text(
                'Total ${formatMoney(widget.totals.total)}',
                style: theme.textTheme.bodyLarge,
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                children: [
                  for (final method in const [
                    ('cash', 'Tunai'),
                    ('qris', 'QRIS'),
                    ('card', 'Kartu'),
                    ('transfer', 'Transfer'),
                    ('other', 'Lainnya'),
                  ])
                    ChoiceChip(
                      label: Text(method.$2),
                      selected: _method == method.$1,
                      onSelected: (_) => setState(() {
                        _method = method.$1;
                        if (_method != 'cash') {
                          _amount.text = widget.totals.total.toStringAsFixed(0);
                        }
                      }),
                    ),
                ],
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _amount,
                readOnly: !isCash,
                keyboardType: TextInputType.number,
                decoration: InputDecoration(
                  labelText: isCash ? 'Uang diterima' : 'Jumlah dibayar',
                  prefixText: 'Rp ',
                  border: const OutlineInputBorder(),
                ),
                onChanged: (_) => setState(() {}),
              ),
              if (isCash) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: [
                    ActionChip(
                      label: const Text('Uang pas'),
                      onPressed: () => setState(
                        () => _amount.text = widget.totals.total
                            .toStringAsFixed(0),
                      ),
                    ),
                    for (final rounded
                        in _roundUps(widget.totals.total))
                      ActionChip(
                        label: Text(formatMoney(rounded)),
                        onPressed: () => setState(
                          () => _amount.text = rounded.toStringAsFixed(0),
                        ),
                      ),
                  ],
                ),
              ],
              if (!isCash) ...[
                const SizedBox(height: 8),
                TextField(
                  controller: _reference,
                  decoration: const InputDecoration(
                    labelText: 'Referensi (opsional)',
                    border: OutlineInputBorder(),
                  ),
                ),
              ],
              const SizedBox(height: 8),
              Row(
                children: [
                  const Text('Kembalian'),
                  const Spacer(),
                  Text(
                    formatMoney(change > 0 ? change : 0),
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                ],
              ),
              if ((isCash && amount < widget.totals.total) || amount <= 0)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    'Jumlah pembayaran belum mencukupi.',
                    style: TextStyle(color: theme.colorScheme.error),
                  ),
                ),
              const SizedBox(height: 12),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed:
                      widget.busy ||
                          amount <= 0 ||
                          (isCash && amount < widget.totals.total)
                      ? null
                      : () => widget.onConfirm(
                          _method,
                          amount,
                          isCash ? null : _reference.text.trim(),
                        ),
                  child: const Text('Konfirmasi pembayaran'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  List<double> _roundUps(double total) {
    final values = <double>{};
    for (final step in [5000, 10000, 50000, 100000]) {
      final rounded = ((total / step).ceil() * step).toDouble();
      if (rounded > total) values.add(rounded);
    }
    final sorted = values.toList()..sort();
    return sorted.take(3).toList();
  }
}

class ReceiptDialog extends StatelessWidget {
  const ReceiptDialog({super.key, required this.entry});

  final OutboxEntry entry;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final items = (entry.payload['items'] as List?) ?? const [];

    return AlertDialog(
      title: const Text('Pembayaran berhasil'),
      content: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              entry.orderNumber ?? '-',
              style: theme.textTheme.titleMedium,
            ),
            const SizedBox(height: 8),
            for (final item in items)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 2),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        '${item['quantity']}× ${item['product_name'] ?? ''}',
                      ),
                    ),
                    Text(formatMoney(_number(item['subtotal']))),
                  ],
                ),
              ),
            const Divider(),
            Row(
              children: [
                const Text('Total'),
                const Spacer(),
                Text(
                  formatMoney(entry.total ?? 0),
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
              ],
            ),
            Row(
              children: [
                const Text('Kembalian'),
                const Spacer(),
                Text(formatMoney(entry.change ?? 0)),
              ],
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Selesai'),
        ),
      ],
    );
  }

  double _number(dynamic value) =>
      value is num ? value.toDouble() : double.tryParse('$value') ?? 0;
}
