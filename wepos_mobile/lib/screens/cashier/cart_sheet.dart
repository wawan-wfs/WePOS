import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../models/customer.dart';
import '../../models/order.dart';
import '../../models/store_settings.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/checkout_service.dart';
import '../../services/thermal_printer_service.dart';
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
    this.embedded = false,
    this.onCheckoutCompleted,
    this.onCartChanged,
    this.discounts = const [],
    this.customers = const [],
    this.onCustomerCreated,
    this.printer,
  });

  final ApiService api;
  final CheckoutService checkout;
  final List<CartItem> items;
  final StoreSettings? settings;
  final bool shiftOpen;
  final String origin;
  final bool embedded;
  final VoidCallback? onCheckoutCompleted;
  final void Function(List<CartItem> items)? onCartChanged;
  final List<Discount> discounts;
  final List<MobileCustomer> customers;
  final void Function(MobileCustomer customer)? onCustomerCreated;
  final ThermalPrinterService? printer;

  @override
  State<CartSheet> createState() => _CartSheetState();
}

class _CartSheetState extends State<CartSheet> {
  late List<CartItem> _items = widget.items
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
  final _voucherCode = TextEditingController();
  final _notes = TextEditingController();

  late List<MobileCustomer> _customerPool = List<MobileCustomer>.from(
    widget.customers,
  );
  MobileCustomer? _customer;
  int _loyaltyPoints = 0;
  Discount? _voucher;
  double _voucherDiscountAmount = 0;
  String? _voucherError;
  bool _checkingVoucher = false;
  bool _busy = false;

  StoreSettings get _effectiveSettings =>
      widget.settings ??
      StoreSettings(id: 0, name: '', taxRate: 0, serviceCharge: 0);

  double get _rawSubtotal =>
      _items.fold<double>(0, (sum, item) => sum + item.subtotal);

  double get _computedDiscount {
    final voucher = _voucher;
    if (voucher == null) return 0;
    if (_voucherDiscountAmount > 0 && voucher.minOrder <= _rawSubtotal) {
      return _voucherDiscountAmount > _rawSubtotal
          ? _rawSubtotal
          : _voucherDiscountAmount;
    }
    return voucher.calculateDiscount(_rawSubtotal);
  }

  CheckoutTotals get _totals => CheckoutTotals.forCart(
    _items,
    _effectiveSettings,
    discountAmount: _computedDiscount,
    loyaltyPoints: _loyaltyPoints,
  );

  @override
  void didUpdateWidget(covariant CartSheet oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.embedded) {
      _items = widget.items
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
    }
    if (widget.customers != oldWidget.customers) {
      _customerPool = List<MobileCustomer>.from(widget.customers);
    }
    if (_voucher != null && _rawSubtotal < _voucher!.minOrder) {
      _voucherDiscountAmount = 0;
    }
  }

  @override
  void dispose() {
    _table.dispose();
    _voucherCode.dispose();
    _notes.dispose();
    super.dispose();
  }

  Future<void> _applyVoucherCode([String? rawCode]) async {
    final code = (rawCode ?? _voucherCode.text).trim();
    if (code.isEmpty) {
      setState(() => _voucherError = 'Masukkan kode voucher.');
      return;
    }

    setState(() {
      _checkingVoucher = true;
      _voucherError = null;
    });

    try {
      final response = await widget.api.validateVoucher(code, _rawSubtotal);
      final data = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      final discount = Discount.fromJson(data);
      if (!mounted) return;
      setState(() {
        _voucher = discount;
        _voucherDiscountAmount =
            discount.calculatedAmount ?? discount.calculateDiscount(_rawSubtotal);
        _voucherCode.text = discount.code ?? code;
        _voucherError = null;
      });
    } on DioException catch (exception) {
      if (!mounted) return;
      if (exception.response != null) {
        final msg = exception.response?.data is Map
            ? (exception.response!.data as Map)['message'] as String?
            : null;
        setState(() => _voucherError = msg ?? 'Voucher tidak valid.');
        return;
      }
      _applyCachedVoucher(code);
    } catch (_) {
      if (!mounted) return;
      _applyCachedVoucher(code);
    } finally {
      if (mounted) setState(() => _checkingVoucher = false);
    }
  }

  void _applyCachedVoucher(String code) {
    final match = widget.discounts.where(
      (d) => (d.code ?? '').toLowerCase() == code.toLowerCase(),
    );
    if (match.isEmpty) {
      setState(() => _voucherError = 'Voucher tidak ditemukan di cache lokal.');
      return;
    }
    final discount = match.first;
    if (_rawSubtotal < discount.minOrder) {
      setState(
        () => _voucherError =
            'Minimal belanja ${formatMoney(discount.minOrder)} untuk voucher ini.',
      );
      return;
    }
    setState(() {
      _voucher = discount;
      _voucherDiscountAmount = discount.calculateDiscount(_rawSubtotal);
      _voucherCode.text = discount.code ?? code;
      _voucherError = null;
    });
  }

  Future<void> _pickCustomer() async {
    final selected = await showModalBottomSheet<MobileCustomer?>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _CustomerPickerSheet(
        api: widget.api,
        initialCustomers: _customerPool,
        selectedCustomer: _customer,
        onCreated: (customer) {
          if (!_customerPool.any((c) => c.id == customer.id)) {
            _customerPool = [customer, ..._customerPool];
          }
          widget.onCustomerCreated?.call(customer);
        },
      ),
    );
    if (!mounted || selected == null) return;
    setState(() {
      if (selected.id <= 0) {
        _customer = null;
        _loyaltyPoints = 0;
      } else {
        _customer = selected;
        _loyaltyPoints = 0;
      }
    });
  }

  Future<void> _pay() async {
    if (!widget.shiftOpen) {
      _snack('Shift belum dibuka. Buka shift terlebih dahulu.');
      return;
    }
    if (_items.isEmpty) return;

    final totals = _totals;
    final payments = await showModalBottomSheet<List<Map<String, dynamic>>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => PaymentSheet(
        totals: totals,
        busy: _busy,
        onConfirm: (method, amount, reference) => Navigator.of(context).pop([
          {
            'payment_method': method,
            'amount': amount,
            if (reference != null && reference.isNotEmpty)
              'reference': reference,
          },
        ]),
        onConfirmPayments: (rows) => Navigator.of(context).pop(rows),
      ),
    );
    if (payments == null || !mounted) return;

    setState(() => _busy = true);
    try {
      final voucher = _voucher;
      final voucherValid =
          voucher != null && _computedDiscount > 0 && _rawSubtotal >= voucher.minOrder;

      final entry = await widget.checkout.submit(
        items: _items,
        origin: widget.origin,
        orderType: _orderType,
        tableNumber: _orderType == 'dine_in' ? _table.text : null,
        customerId: _customer?.id,
        discountId: voucherValid ? voucher.id : null,
        loyaltyPoints: _customer != null ? totals.loyaltyPointsUsed : 0,
        notes: _notes.text,
        payments: payments,
      );

      if (!mounted) return;
      setState(() => _busy = false);

      if (entry.isConfirmed) {
        await showDialog<void>(
          context: context,
          builder: (_) => ReceiptDialog(
            entry: entry,
            settings: widget.settings,
            printer: widget.printer,
          ),
        );
        if (mounted) {
          if (widget.embedded) {
            widget.onCheckoutCompleted?.call();
          } else {
            Navigator.of(context).pop(true);
          }
        }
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
      if (mounted) {
        if (widget.embedded) {
          widget.onCheckoutCompleted?.call();
        } else {
          Navigator.of(context).pop(true);
        }
      }
    } catch (_) {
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
    final pointValue = _effectiveSettings.loyaltyPointValue;
    final maxPointsByBill = pointValue > 0
        ? ((_rawSubtotal - _computedDiscount).clamp(0, double.infinity) /
                  pointValue)
              .floor()
        : 0;
    final maxRedeemablePoints = _customer == null
        ? 0
        : (_customer!.loyaltyPoints < maxPointsByBill
              ? _customer!.loyaltyPoints
              : maxPointsByBill);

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
              // Customer & loyalty row
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _pickCustomer,
                      icon: const Icon(Icons.person_outline, size: 18),
                      label: Text(
                        _customer == null
                            ? 'Pilih pelanggan (opsional)'
                            : '${_customer!.name} • ${_customer!.loyaltyPoints} poin',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ),
                  if (_customer != null)
                    IconButton(
                      tooltip: 'Hapus pelanggan',
                      onPressed: () => setState(() {
                        _customer = null;
                        _loyaltyPoints = 0;
                      }),
                      icon: const Icon(Icons.close, size: 18),
                    ),
                ],
              ),
              if (_customer != null && pointValue > 0 && maxRedeemablePoints > 0) ...[
                const SizedBox(height: 4),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                  decoration: BoxDecoration(
                    color: theme.colorScheme.surfaceContainerHighest,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Text(
                            'Tukar poin: $_loyaltyPoints / $maxRedeemablePoints',
                            style: theme.textTheme.bodySmall,
                          ),
                          const Spacer(),
                          TextButton(
                            onPressed: () => setState(
                              () => _loyaltyPoints = _loyaltyPoints > 0
                                  ? 0
                                  : maxRedeemablePoints,
                            ),
                            child: Text(_loyaltyPoints > 0 ? 'Batal' : 'Pakai maks'),
                          ),
                        ],
                      ),
                      if (maxRedeemablePoints > 1)
                        Slider(
                          value: _loyaltyPoints
                              .clamp(0, maxRedeemablePoints)
                              .toDouble(),
                          min: 0,
                          max: maxRedeemablePoints.toDouble(),
                          divisions: maxRedeemablePoints > 20
                              ? 20
                              : maxRedeemablePoints,
                          onChanged: (value) =>
                              setState(() => _loyaltyPoints = value.round()),
                        ),
                    ],
                  ),
                ),
              ],
              const SizedBox(height: 8),
              // Voucher / discount input
              if (_voucher != null)
                InputChip(
                  avatar: const Icon(Icons.local_offer_outlined, size: 16),
                  label: Text(
                    '${_voucher!.code ?? _voucher!.name} (-${formatMoney(totals.discount)})',
                  ),
                  onDeleted: () => setState(() {
                    _voucher = null;
                    _voucherDiscountAmount = 0;
                    _voucherCode.clear();
                    _voucherError = null;
                  }),
                )
              else ...[
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _voucherCode,
                        textCapitalization: TextCapitalization.characters,
                        decoration: InputDecoration(
                          labelText: 'Kode voucher',
                          isDense: true,
                          errorText: _voucherError,
                          border: const OutlineInputBorder(),
                        ),
                        onSubmitted: (_) => _applyVoucherCode(),
                      ),
                    ),
                    const SizedBox(width: 8),
                    FilledButton.tonal(
                      onPressed: _checkingVoucher ? null : () => _applyVoucherCode(),
                      child: _checkingVoucher
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : const Text('Pakai'),
                    ),
                  ],
                ),
                if (widget.discounts.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        children: widget.discounts
                            .where((d) => (d.code ?? '').isNotEmpty)
                            .map(
                              (discount) => Padding(
                                padding: const EdgeInsets.only(right: 6),
                                child: ActionChip(
                                  label: Text(
                                    '${discount.code} (${discount.displayValue})',
                                  ),
                                  onPressed: () =>
                                      _applyVoucherCode(discount.code),
                                ),
                              ),
                            )
                            .toList(),
                      ),
                    ),
                  ),
              ],
              const SizedBox(height: 8),
              TextField(
                controller: _notes,
                maxLines: 1,
                decoration: const InputDecoration(
                  labelText: 'Catatan order (opsional)',
                  isDense: true,
                  border: OutlineInputBorder(),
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
                      onPressed: () {
                        setState(() {
                          if (item.quantity > 1) {
                            item.quantity--;
                          } else {
                            _items.remove(item);
                          }
                        });
                        if (widget.embedded) {
                          widget.onCartChanged?.call(
                            List<CartItem>.unmodifiable(_items),
                          );
                        }
                      },
                      icon: const Icon(Icons.remove_circle_outline),
                    ),
                    Text(
                      '${item.quantity}',
                      style: const TextStyle(
                        fontFeatures: [FontFeature.tabularFigures()],
                      ),
                    ),
                    IconButton(
                      onPressed: () {
                        setState(() => item.quantity++);
                        if (widget.embedded) {
                          widget.onCartChanged?.call(
                            List<CartItem>.unmodifiable(_items),
                          );
                        }
                      },
                      icon: const Icon(Icons.add_circle_outline),
                    ),
                    SizedBox(
                      width: 96,
                      child: Text(
                        formatMoney(item.subtotal),
                        textAlign: TextAlign.end,
                        style: const TextStyle(
                          fontFeatures: [FontFeature.tabularFigures()],
                        ),
                      ),
                    ),
                  ],
                ),
                const Divider(height: 8),
              ],
              _totalRow('Subtotal', totals.subtotal),
              if (totals.discount > 0)
                _totalRow('Diskon', -totals.discount),
              if (totals.loyaltyDiscount > 0)
                _totalRow(
                  'Tukar poin (${totals.loyaltyPointsUsed})',
                  -totals.loyaltyDiscount,
                ),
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
    final text = value < 0
        ? '-${formatMoney(value.abs())}'
        : formatMoney(value);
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
            text,
            style: TextStyle(
              fontWeight: bold ? FontWeight.w700 : null,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}

class _CustomerPickerSheet extends StatefulWidget {
  const _CustomerPickerSheet({
    required this.api,
    required this.initialCustomers,
    required this.selectedCustomer,
    required this.onCreated,
  });

  final ApiService api;
  final List<MobileCustomer> initialCustomers;
  final MobileCustomer? selectedCustomer;
  final void Function(MobileCustomer customer) onCreated;

  @override
  State<_CustomerPickerSheet> createState() => _CustomerPickerSheetState();
}

class _CustomerPickerSheetState extends State<_CustomerPickerSheet> {
  final _search = TextEditingController();
  late List<MobileCustomer> _customers = List<MobileCustomer>.from(
    widget.initialCustomers,
  );
  bool _loading = false;

  @override
  void initState() {
    super.initState();
    if (_customers.isEmpty) _searchRemote('');
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _searchRemote(String query) async {
    setState(() => _loading = true);
    try {
      final response = await widget.api.getCustomers(
        search: query.trim().isEmpty ? null : query.trim(),
      );
      final data = (response.data as Map)['data'];
      if (data is List && mounted) {
        setState(() {
          _customers = data
              .whereType<Map>()
              .map((m) => MobileCustomer.fromJson(Map<String, dynamic>.from(m)))
              .toList();
        });
      }
    } catch (_) {
      // Keep local list when offline
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _quickCreate() async {
    final nameCtrl = TextEditingController();
    final phoneCtrl = TextEditingController();
    String? error;
    var saving = false;

    final created = await showDialog<MobileCustomer>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) {
          return AlertDialog(
            title: const Text('Pelanggan baru'),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: nameCtrl,
                  autofocus: true,
                  decoration: const InputDecoration(
                    labelText: 'Nama pelanggan',
                    border: OutlineInputBorder(),
                  ),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: phoneCtrl,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(
                    labelText: 'No. HP (opsional)',
                    border: OutlineInputBorder(),
                  ),
                ),
                if (error != null) ...[
                  const SizedBox(height: 8),
                  Text(
                    error!,
                    style: TextStyle(color: Theme.of(ctx).colorScheme.error),
                  ),
                ],
              ],
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.of(ctx).pop(),
                child: const Text('Batal'),
              ),
              FilledButton(
                onPressed: saving
                    ? null
                    : () async {
                        final name = nameCtrl.text.trim();
                        if (name.isEmpty) {
                          setDialogState(() => error = 'Nama wajib diisi.');
                          return;
                        }
                        setDialogState(() {
                          saving = true;
                          error = null;
                        });
                        try {
                          final res = await widget.api.createCustomer({
                            'name': name,
                            if (phoneCtrl.text.trim().isNotEmpty)
                              'phone': phoneCtrl.text.trim(),
                          });
                          final c = MobileCustomer.fromJson(
                            Map<String, dynamic>.from(
                              (res.data as Map)['data'] as Map,
                            ),
                          );
                          if (ctx.mounted) Navigator.of(ctx).pop(c);
                        } on DioException catch (e) {
                          final msg = e.response?.data is Map
                              ? (e.response!.data as Map)['message'] as String?
                              : null;
                          setDialogState(() {
                            saving = false;
                            error = msg ?? 'Gagal menyimpan pelanggan.';
                          });
                        } catch (_) {
                          setDialogState(() {
                            saving = false;
                            error = 'Gagal menyimpan pelanggan.';
                          });
                        }
                      },
                child: const Text('Simpan'),
              ),
            ],
          );
        },
      ),
    );
    nameCtrl.dispose();
    phoneCtrl.dispose();

    if (created != null && mounted) {
      widget.onCreated(created);
      Navigator.of(context).pop(created);
    }
  }

  @override
  Widget build(BuildContext context) {
    final query = _search.text.trim().toLowerCase();
    final filtered = query.isEmpty
        ? _customers
        : _customers
              .where(
                (c) =>
                    c.name.toLowerCase().contains(query) ||
                    (c.phone ?? '').toLowerCase().contains(query),
              )
              .toList();

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.of(context).viewInsets.bottom + 16,
        ),
        child: SizedBox(
          height: MediaQuery.sizeOf(context).height * 0.65,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Pilih pelanggan',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                  ),
                  TextButton.icon(
                    onPressed: _quickCreate,
                    icon: const Icon(Icons.person_add_outlined, size: 18),
                    label: const Text('Baru'),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              TextField(
                controller: _search,
                decoration: const InputDecoration(
                  hintText: 'Cari nama atau nomor HP',
                  prefixIcon: Icon(Icons.search),
                  isDense: true,
                  border: OutlineInputBorder(),
                ),
                onChanged: (value) {
                  setState(() {});
                  _searchRemote(value);
                },
              ),
              const SizedBox(height: 8),
              if (widget.selectedCustomer != null)
                ListTile(
                  leading: const Icon(Icons.person_off_outlined),
                  title: const Text('Tanpa pelanggan (Umum)'),
                  onTap: () => Navigator.of(
                    context,
                  ).pop(const MobileCustomer(id: -1, name: '')),
                ),
              Expanded(
                child: _loading && filtered.isEmpty
                    ? const Center(child: CircularProgressIndicator())
                    : filtered.isEmpty
                    ? const Center(child: Text('Belum ada pelanggan cocok.'))
                    : ListView.builder(
                        itemCount: filtered.length,
                        itemBuilder: (_, index) {
                          final c = filtered[index];
                          return ListTile(
                            title: Text(c.name),
                            subtitle: Text(
                              [
                                if ((c.phone ?? '').isNotEmpty) c.phone!,
                                '${c.loyaltyPoints} poin',
                              ].join(' • '),
                            ),
                            trailing: widget.selectedCustomer?.id == c.id
                                ? const Icon(Icons.check_circle)
                                : null,
                            onTap: () => Navigator.of(context).pop(c),
                          );
                        },
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PaymentRow {
  _PaymentRow({required this.method, required String initialAmount})
    : amount = TextEditingController(text: initialAmount),
      reference = TextEditingController();

  String method;
  final TextEditingController amount;
  final TextEditingController reference;

  void dispose() {
    amount.dispose();
    reference.dispose();
  }
}

class PaymentSheet extends StatefulWidget {
  const PaymentSheet({
    super.key,
    required this.totals,
    required this.busy,
    required this.onConfirm,
    this.onConfirmPayments,
  });

  final CheckoutTotals totals;
  final bool busy;
  final void Function(String method, double amount, String? reference) onConfirm;
  final void Function(List<Map<String, dynamic>> payments)? onConfirmPayments;

  @override
  State<PaymentSheet> createState() => _PaymentSheetState();
}

class _PaymentSheetState extends State<PaymentSheet> {
  late final List<_PaymentRow> _rows = [
    _PaymentRow(
      method: 'cash',
      initialAmount: widget.totals.total.toStringAsFixed(0),
    ),
  ];
  int _activeIndex = 0;

  @override
  void dispose() {
    for (final row in _rows) {
      row.dispose();
    }
    super.dispose();
  }

  double _parseAmount(_PaymentRow row) =>
      double.tryParse(row.amount.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;

  double get _totalBill => widget.totals.total;
  bool get _isSingle => _rows.length == 1;
  _PaymentRow get _activeRow => _rows[_activeIndex];

  double get _cashSum => _rows
      .where((r) => r.method == 'cash')
      .fold<double>(0, (sum, r) => sum + _parseAmount(r));

  double get _nonCashSum => _rows
      .where((r) => r.method != 'cash')
      .fold<double>(0, (sum, r) => sum + _parseAmount(r));

  double get _paidSum => _cashSum + _nonCashSum;
  double get _cashDue => (_totalBill - _nonCashSum).clamp(0, double.infinity);
  double get _change => (_cashSum - _cashDue).clamp(0, double.infinity);
  bool get _overNonCash => _nonCashSum > _totalBill + 0.5;

  bool get _valid {
    if (_totalBill <= 0) return _isSingle;
    if (_overNonCash || _paidSum + 0.5 < _totalBill) return false;
    return _rows.every((r) => _parseAmount(r) > 0);
  }

  void _addSplitRow() {
    if (_rows.length >= 5 || _totalBill <= 0) return;
    setState(() {
      final remaining = (_totalBill - _paidSum).clamp(0, double.infinity);
      final nextMethod = _rows.first.method == 'cash' ? 'qris' : 'cash';
      _rows.add(
        _PaymentRow(
          method: nextMethod,
          initialAmount: remaining > 0 ? remaining.toStringAsFixed(0) : '',
        ),
      );
      _activeIndex = _rows.length - 1;
    });
  }

  void _removeRow(int index) {
    if (_rows.length <= 1) return;
    setState(() {
      final removed = _rows.removeAt(index);
      removed.dispose();
      if (_activeIndex >= _rows.length) _activeIndex = _rows.length - 1;
    });
  }

  void _submit() {
    if (!_valid || widget.busy) return;
    if (_isSingle && widget.onConfirmPayments == null) {
      final r = _rows.first;
      widget.onConfirm(
        r.method,
        _totalBill <= 0 ? 0 : _parseAmount(r),
        r.method == 'cash' ? null : r.reference.text.trim(),
      );
      return;
    }
    final payload = _rows
        .map(
          (r) => <String, dynamic>{
            'payment_method': r.method,
            'amount': _totalBill <= 0 ? 0 : _parseAmount(r),
            if (r.method != 'cash' && r.reference.text.trim().isNotEmpty)
              'reference': r.reference.text.trim(),
          },
        )
        .toList();
    if (widget.onConfirmPayments != null) {
      widget.onConfirmPayments!(payload);
    } else {
      final r = _rows.first;
      widget.onConfirm(
        r.method,
        _parseAmount(r),
        r.method == 'cash' ? null : r.reference.text.trim(),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final active = _activeRow;
    final isCash = active.method == 'cash';
    final remainingCashDue = _cashDue;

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
              Row(
                children: [
                  Expanded(
                    child: Text('Pembayaran', style: theme.textTheme.titleLarge),
                  ),
                  if (widget.onConfirmPayments != null &&
                      _totalBill > 0 &&
                      _rows.length < 5)
                    TextButton.icon(
                      onPressed: _addSplitRow,
                      icon: const Icon(Icons.call_split, size: 18),
                      label: const Text('Bagi bayar'),
                    ),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                'Total ${formatMoney(_totalBill)}',
                style: theme.textTheme.bodyLarge,
              ),
              if (!_isSingle) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  children: List.generate(_rows.length, (index) {
                    final r = _rows[index];
                    return InputChip(
                      selected: index == _activeIndex,
                      label: Text(
                        '${_labelFor(r.method)}: ${formatMoney(_parseAmount(r))}',
                      ),
                      onPressed: () => setState(() => _activeIndex = index),
                      onDeleted: () => _removeRow(index),
                    );
                  }),
                ),
              ],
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
                      selected: active.method == method.$1,
                      onSelected: (_) => setState(() {
                        active.method = method.$1;
                        if (active.method != 'cash' && _isSingle) {
                          active.amount.text = _totalBill.toStringAsFixed(0);
                        }
                      }),
                    ),
                ],
              ),
              const SizedBox(height: 12),
              TextField(
                controller: active.amount,
                readOnly: !isCash && _isSingle,
                keyboardType: TextInputType.number,
                decoration: InputDecoration(
                  labelText: isCash ? 'Uang diterima' : 'Jumlah dibayar',
                  prefixText: 'Rp ',
                  border: const OutlineInputBorder(),
                ),
                onChanged: (_) => setState(() {}),
              ),
              if (isCash && _totalBill > 0) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: [
                    ActionChip(
                      label: const Text('Uang pas'),
                      onPressed: () => setState(() {
                        final others = _rows
                            .where((r) => r != active)
                            .fold<double>(0, (s, r) => s + _parseAmount(r));
                        final exact = (_totalBill - others).clamp(
                          0,
                          double.infinity,
                        );
                        active.amount.text = exact.toStringAsFixed(0);
                      }),
                    ),
                    for (final rounded in _roundUps(remainingCashDue))
                      ActionChip(
                        label: Text(formatMoney(rounded)),
                        onPressed: () => setState(
                          () => active.amount.text = rounded.toStringAsFixed(0),
                        ),
                      ),
                  ],
                ),
              ],
              if (!isCash) ...[
                const SizedBox(height: 8),
                TextField(
                  controller: active.reference,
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
                    formatMoney(_change),
                    style: const TextStyle(
                      fontWeight: FontWeight.w700,
                      fontFeatures: [FontFeature.tabularFigures()],
                    ),
                  ),
                ],
              ),
              if (_overNonCash)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    'Pembayaran non-tunai tidak boleh melebihi total tagihan.',
                    style: TextStyle(color: theme.colorScheme.error),
                  ),
                )
              else if (!_valid)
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
                  onPressed: widget.busy || !_valid ? null : _submit,
                  child: const Text('Konfirmasi pembayaran'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  String _labelFor(String method) => switch (method) {
    'cash' => 'Tunai',
    'qris' => 'QRIS',
    'card' => 'Kartu',
    'transfer' => 'Transfer',
    _ => 'Lainnya',
  };

  List<double> _roundUps(double target) {
    final values = <double>{};
    for (final step in [5000, 10000, 50000, 100000]) {
      final rounded = ((target / step).ceil() * step).toDouble();
      if (rounded > target) values.add(rounded);
    }
    final sorted = values.toList()..sort();
    return sorted.take(3).toList();
  }
}

class ReceiptDialog extends StatefulWidget {
  const ReceiptDialog({
    super.key,
    required this.entry,
    this.settings,
    this.printer,
  });

  final OutboxEntry entry;
  final StoreSettings? settings;
  final ThermalPrinterService? printer;

  @override
  State<ReceiptDialog> createState() => _ReceiptDialogState();
}

class _ReceiptDialogState extends State<ReceiptDialog> {
  bool _printing = false;
  String? _printStatus;

  Future<void> _copyReceipt() async {
    final text = ThermalPrinterService.formatReceiptFromOutbox(
      widget.entry,
      widget.settings,
    );
    await Clipboard.setData(ClipboardData(text: text));
    if (mounted) {
      setState(() => _printStatus = 'Teks struk disalin — siap tempel ke WhatsApp.');
    }
  }

  Future<void> _print() async {
    final printer = widget.printer ?? ThermalPrinterService();
    setState(() {
      _printing = true;
      _printStatus = null;
    });
    try {
      final text = ThermalPrinterService.formatReceiptFromOutbox(
        widget.entry,
        widget.settings,
      );
      await printer.printReceipt(text);
      if (mounted) {
        setState(() => _printStatus = 'Struk terkirim ke printer.');
      }
    } catch (error) {
      if (mounted) {
        setState(() => _printStatus = error.toString().replaceFirst('Bad state: ', ''));
      }
    } finally {
      if (mounted) setState(() => _printing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final items = widget.entry.receiptItems ??
        widget.entry.displayItems ??
        (widget.entry.payload['items'] as List?) ??
        const [];

    return AlertDialog(
      title: const Text('Pembayaran berhasil'),
      content: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              widget.entry.orderNumber ?? '-',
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
                        '${item['quantity']}× ${item['name'] ?? item['product_name'] ?? ''}',
                      ),
                    ),
                    Text(
                      formatMoney(_number(item['subtotal'])),
                      style: const TextStyle(
                        fontFeatures: [FontFeature.tabularFigures()],
                      ),
                    ),
                  ],
                ),
              ),
            const Divider(),
            Row(
              children: [
                const Text('Total'),
                const Spacer(),
                Text(
                  formatMoney(widget.entry.total ?? 0),
                  style: const TextStyle(
                    fontWeight: FontWeight.w700,
                    fontFeatures: [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
            Row(
              children: [
                const Text('Kembalian'),
                const Spacer(),
                Text(
                  formatMoney(widget.entry.change ?? 0),
                  style: const TextStyle(
                    fontFeatures: [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
            if (_printStatus != null) ...[
              const SizedBox(height: 8),
              Text(
                _printStatus!,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                ),
              ),
            ],
          ],
        ),
      ),
      actions: [
        TextButton.icon(
          onPressed: _copyReceipt,
          icon: const Icon(Icons.copy_outlined, size: 18),
          label: const Text('Salin (WA)'),
        ),
        if (widget.printer != null)
          TextButton.icon(
            onPressed: _printing ? null : _print,
            icon: _printing
                ? const SizedBox(
                    width: 14,
                    height: 14,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Icon(Icons.print_outlined, size: 18),
            label: const Text('Cetak struk'),
          ),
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
