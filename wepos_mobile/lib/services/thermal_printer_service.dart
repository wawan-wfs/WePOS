import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../models/store_settings.dart';
import '../utils/money.dart';
import 'checkout_outbox.dart';

class PairedPrinter {
  final String name;
  final String address;
  final String type;

  const PairedPrinter({
    required this.name,
    required this.address,
    this.type = 'bluetooth',
  });

  factory PairedPrinter.fromMap(Map<Object?, Object?> map) {
    return PairedPrinter(
      name: '${map['name'] ?? 'Printer Bluetooth'}',
      address: '${map['address'] ?? ''}',
      type: '${map['type'] ?? 'bluetooth'}',
    );
  }
}

/// Thermal Bluetooth SPP bridge matching `MainActivity.kt` (`wepos/printer`).
class ThermalPrinterService {
  ThermalPrinterService({MethodChannel? channel})
    : _channel = channel ?? const MethodChannel('wepos/printer');

  static const _addressKey = 'wepos.printer.address.v1';
  static const _nameKey = 'wepos.printer.name.v1';

  final MethodChannel _channel;

  Future<List<PairedPrinter>> scanDevices() async {
    final result = await _channel.invokeMethod<List<Object?>>('scanDevices');
    if (result == null) return const [];
    return result
        .whereType<Map<Object?, Object?>>()
        .map(PairedPrinter.fromMap)
        .where((p) => p.address.isNotEmpty)
        .toList();
  }

  Future<bool> connect(String address, {String? name}) async {
    final ok = await _channel.invokeMethod<bool>('connect', {
      'address': address,
    });
    if (ok == true) {
      await savePreferredPrinter(
        PairedPrinter(name: name ?? address, address: address),
      );
    }
    return ok == true;
  }

  Future<void> disconnect() async {
    await _channel.invokeMethod<bool>('disconnect');
  }

  Future<bool> isConnected() async {
    final ok = await _channel.invokeMethod<bool>('isConnected');
    return ok == true;
  }

  Future<void> savePreferredPrinter(PairedPrinter printer) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_addressKey, printer.address);
    await prefs.setString(_nameKey, printer.name);
  }

  Future<void> clearPreferredPrinter() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_addressKey);
    await prefs.remove(_nameKey);
  }

  Future<PairedPrinter?> getPreferredPrinter() async {
    final prefs = await SharedPreferences.getInstance();
    final address = prefs.getString(_addressKey);
    if (address == null || address.isEmpty) return null;
    final name = prefs.getString(_nameKey) ?? address;
    return PairedPrinter(name: name, address: address);
  }

  Future<void> printReceipt(String content) async {
    var connected = false;
    try {
      connected = await isConnected();
    } on MissingPluginException {
      throw StateError('Printer Bluetooth hanya tersedia di perangkat Android.');
    }

    if (!connected) {
      final saved = await getPreferredPrinter();
      if (saved == null) {
        throw StateError('Pilih printer Bluetooth di menu Printer struk terlebih dahulu.');
      }
      final ok = await connect(saved.address, name: saved.name);
      if (!ok) {
        throw StateError('Gagal terhubung ke printer ${saved.name}.');
      }
    }

    final printed = await _channel.invokeMethod<bool>('print', {
      'content': content,
    });
    if (printed != true) {
      throw StateError('Printer gagal mencetak struk.');
    }
  }

  static String formatReceiptFromOutbox(
    OutboxEntry entry,
    StoreSettings? settings, {
    int lineWidth = 32,
  }) {
    final rawItems = entry.receiptItems ??
        entry.displayItems ??
        (entry.payload['items'] as List?) ??
        const [];
    final subtotal = rawItems.fold<double>(
      0,
      (sum, row) => sum + _numValue((row as Map)['subtotal']),
    );
    final payments = (entry.payload['payments'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => Map<String, dynamic>.from(row))
        .toList();

    return _buildReceiptText(
      settings: settings,
      lineWidth: lineWidth,
      orderNumber: entry.orderNumber ?? 'OFFLINE',
      createdAt: entry.createdAt.toLocal(),
      orderType: '${entry.payload['order_type'] ?? 'takeaway'}',
      tableNumber: entry.payload['table_number'] as String?,
      items: rawItems.whereType<Map>().map(Map<String, dynamic>.from).toList(),
      subtotal: subtotal > 0 ? subtotal : (entry.total ?? 0),
      total: entry.total ?? subtotal,
      change: entry.change ?? 0,
      payments: payments,
      notes: entry.payload['notes'] as String?,
    );
  }

  static String formatReceiptFromOrder(
    Map<String, dynamic> order,
    StoreSettings? settings, {
    int lineWidth = 32,
  }) {
    final items = (order['items'] as List? ?? const [])
        .whereType<Map>()
        .map(Map<String, dynamic>.from)
        .toList();
    final payments = (order['payments'] as List? ?? const [])
        .whereType<Map>()
        .map(Map<String, dynamic>.from)
        .toList();
    final customer = order['customer'] is Map
        ? '${(order['customer'] as Map)['name'] ?? ''}'
        : null;

    return _buildReceiptText(
      settings: settings,
      lineWidth: lineWidth,
      orderNumber: '${order['order_number'] ?? '-'}',
      createdAt:
          DateTime.tryParse('${order['created_at'] ?? ''}')?.toLocal() ??
          DateTime.now(),
      orderType: '${order['order_type'] ?? 'takeaway'}',
      tableNumber: order['table_number'] as String?,
      customerName: customer != null && customer.isNotEmpty ? customer : null,
      items: items,
      subtotal: _numValue(order['subtotal']),
      discountAmount: _numValue(order['discount_amount']),
      loyaltyDiscount: _numValue(order['loyalty_discount']),
      serviceCharge: _numValue(order['service_charge']),
      taxAmount: _numValue(order['tax_amount']),
      total: _numValue(order['total']),
      change: _numValue(order['change_amount']),
      payments: payments,
      notes: order['notes'] as String?,
    );
  }

  static String _buildReceiptText({
    required StoreSettings? settings,
    required int lineWidth,
    required String orderNumber,
    required DateTime createdAt,
    required String orderType,
    String? tableNumber,
    String? customerName,
    required List<Map<String, dynamic>> items,
    required double subtotal,
    double discountAmount = 0,
    double loyaltyDiscount = 0,
    double serviceCharge = 0,
    double taxAmount = 0,
    required double total,
    required double change,
    required List<Map<String, dynamic>> payments,
    String? notes,
  }) {
    final lines = <String>[];
    final sep = '-' * lineWidth;
    final doubleSep = '=' * lineWidth;

    final storeName = (settings?.name ?? '').isNotEmpty ? settings!.name : 'WePOS';
    lines.add(_center(storeName, lineWidth));
    if ((settings?.address ?? '').isNotEmpty) {
      lines.add(_center(settings!.address!, lineWidth));
    }
    if ((settings?.phone ?? '').isNotEmpty) {
      lines.add(_center('Telp: ${settings!.phone!}', lineWidth));
    }
    if ((settings?.receiptHeader ?? '').isNotEmpty) {
      lines.add(_center(settings!.receiptHeader!, lineWidth));
    }

    lines.add(doubleSep);
    lines.add(_pair('No', orderNumber, lineWidth));
    lines.add(_pair('Tgl', DateFormat('dd/MM/yy HH:mm').format(createdAt), lineWidth));
    lines.add(_pair('Tipe', _orderTypeLabel(orderType, tableNumber), lineWidth));
    if (customerName != null && customerName.isNotEmpty) {
      lines.add(_pair('Pelanggan', customerName, lineWidth));
    }
    lines.add(sep);

    for (final item in items) {
      final qty = (item['quantity'] as num?)?.toInt() ?? 1;
      final name = '${item['name'] ?? item['product_name'] ?? 'Item'}';
      final itemTotal = _numValue(item['subtotal']);
      lines.add(name);
      lines.add(_pair('  ${qty}x ${_unitPrice(item, itemTotal, qty)}', formatMoney(itemTotal), lineWidth));
      final mods = item['modifiers'];
      if (mods is List) {
        for (final m in mods) {
          if (m is Map && m['name'] != null) {
            lines.add('  + ${m['name']}');
          }
        }
      }
    }

    lines.add(sep);
    lines.add(_pair('Subtotal', formatMoney(subtotal), lineWidth));
    if (discountAmount > 0) {
      lines.add(_pair('Diskon', '-${formatMoney(discountAmount)}', lineWidth));
    }
    if (loyaltyDiscount > 0) {
      lines.add(_pair('Tukar Poin', '-${formatMoney(loyaltyDiscount)}', lineWidth));
    }
    if (serviceCharge > 0) {
      lines.add(_pair('Service', formatMoney(serviceCharge), lineWidth));
    }
    if (taxAmount > 0) {
      final label = settings?.taxInclusive == true ? 'Pajak (incl)' : 'Pajak';
      lines.add(_pair(label, formatMoney(taxAmount), lineWidth));
    }
    lines.add(doubleSep);
    lines.add(_pair('TOTAL', formatMoney(total), lineWidth));

    if (payments.isNotEmpty) {
      for (final p in payments) {
        final method = _methodLabel('${p['payment_method'] ?? 'cash'}');
        final amount = _numValue(p['tendered_amount'] ?? p['amount']);
        lines.add(_pair('Bayar ($method)', formatMoney(amount), lineWidth));
      }
    }
    if (change > 0) {
      lines.add(_pair('Kembalian', formatMoney(change), lineWidth));
    }
    if (notes != null && notes.trim().isNotEmpty) {
      lines.add(sep);
      lines.add('Catatan: ${notes.trim()}');
    }

    lines.add(sep);
    final footer = (settings?.receiptFooter ?? '').isNotEmpty
        ? settings!.receiptFooter!
        : 'Terima kasih atas kunjungan Anda!';
    lines.add(_center(footer, lineWidth));
    return lines.join('\n');
  }

  static String _unitPrice(Map<String, dynamic> item, double subtotal, int qty) {
    final unit = _numValue(item['unit_price']);
    if (unit > 0) return formatMoney(unit);
    if (qty > 0 && subtotal > 0) return formatMoney(subtotal / qty);
    return formatMoney(0);
  }

  static String _orderTypeLabel(String type, String? table) {
    return switch (type) {
      'dine_in' => table != null && table.isNotEmpty ? 'Dine-in ($table)' : 'Dine-in',
      'delivery' => 'Kirim',
      _ => 'Bawa pulang',
    };
  }

  static String _methodLabel(String method) {
    return switch (method) {
      'cash' => 'Tunai',
      'qris' => 'QRIS',
      'card' => 'Kartu',
      'transfer' => 'Transfer',
      _ => 'Lainnya',
    };
  }

  static String _center(String text, int width) {
    final trimmed = text.trim();
    if (trimmed.length >= width) return trimmed;
    final pad = ((width - trimmed.length) / 2).floor();
    return '${' ' * pad}$trimmed';
  }

  static String _pair(String left, String right, int width) {
    final space = width - left.length - right.length;
    if (space >= 1) return '$left${' ' * space}$right';
    return '$left $right';
  }

  static double _numValue(dynamic value) {
    if (value is num) return value.toDouble();
    return double.tryParse('$value') ?? 0;
  }
}
