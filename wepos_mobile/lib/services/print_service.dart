import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:permission_handler/permission_handler.dart';
import '../models/order.dart';

/// PrintService for thermal printer integration via native Bluetooth
class PrintService {
  static final PrintService _instance = PrintService._internal();
  factory PrintService() => _instance;
  PrintService._internal();

  static const MethodChannel _channel = MethodChannel('wepos/printer');

  String? _printerAddress;
  String? _printerName;
  bool _autoPrint = true;
  bool _isConnected = false;

  // Store settings for receipt
  String _storeName = 'WePOS';
  String _storeAddress = '';
  String _storePhone = '';
  String _receiptHeader = '';
  String _receiptFooter = 'Terima kasih atas kunjungan Anda!';
  String _cashierName = '';

  bool get autoPrint => _autoPrint;
  String? get printerAddress => _printerAddress;
  String? get printerName => _printerName;
  bool get isPrinterConnected => _isConnected;

  Future<void> init() async {
    final prefs = await SharedPreferences.getInstance();
    _printerAddress = prefs.getString('printer_address');
    _printerName = prefs.getString('printer_name');
    _autoPrint = prefs.getBool('auto_print') ?? true;

    // Load store settings
    _storeName = prefs.getString('store_name') ?? 'WePOS';
    _storeAddress = prefs.getString('store_address') ?? '';
    _storePhone = prefs.getString('store_phone') ?? '';
    _receiptHeader = prefs.getString('receipt_header') ?? '';
    _receiptFooter =
        prefs.getString('receipt_footer') ??
        'Terima kasih atas kunjungan Anda!';
    _cashierName = prefs.getString('cashier_name') ?? '';

    // Check if we have a saved printer
    if (_printerAddress != null) {
      await _checkConnection();
    }
  }

  /// Update store settings (call this after loading from API)
  Future<void> updateStoreSettings({
    String? storeName,
    String? storeAddress,
    String? storePhone,
    String? receiptHeader,
    String? receiptFooter,
    String? cashierName,
  }) async {
    final prefs = await SharedPreferences.getInstance();
    if (storeName != null) {
      _storeName = storeName;
      await prefs.setString('store_name', storeName);
    }
    if (storeAddress != null) {
      _storeAddress = storeAddress;
      await prefs.setString('store_address', storeAddress);
    }
    if (storePhone != null) {
      _storePhone = storePhone;
      await prefs.setString('store_phone', storePhone);
    }
    if (receiptHeader != null) {
      _receiptHeader = receiptHeader;
      await prefs.setString('receipt_header', receiptHeader);
    }
    if (receiptFooter != null) {
      _receiptFooter = receiptFooter;
      await prefs.setString('receipt_footer', receiptFooter);
    }
    if (cashierName != null) {
      _cashierName = cashierName;
      await prefs.setString('cashier_name', cashierName);
    }
  }

  Future<void> setAutoPrint(bool value) async {
    _autoPrint = value;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('auto_print', value);
  }

  Future<void> _checkConnection() async {
    try {
      final result = await _channel.invokeMethod<bool>('isConnected');
      _isConnected = result ?? false;
    } catch (e) {
      debugPrint('Check connection error: $e');
      _isConnected = false;
    }
  }

  /// Explicit diagnostic check. No pairing, print or permission prompt.
  Future<Map<String,dynamic>> diagnostics() async {
    int? sdk;
    try { sdk=await _channel.invokeMethod<int>('sdkInt'); } catch (_) {}
    final permitted=await hasBluetoothPermissions();
    if(permitted){await _checkConnection();}else{_isConnected=false;}
    Map? transport;try{transport=await _channel.invokeMapMethod<String,dynamic>('transportStatus');}catch(_){}
    return {'sdk':sdk,'permission_granted':permitted,'connected':_isConnected,'transport_state':transport?['state']??'unknown','queued':transport?['queued']??0,
      'saved_printer':_printerName,'auto_print_preference':_autoPrint,
      'physical_print_verified':false};
  }

  /// Only paired devices: location access is not needed for this feature.
  Future<bool> requestBluetoothPermissions() async {
    try {
      final sdk=await _channel.invokeMethod<int>('sdkInt');
      if(sdk==null)return false;
      if(sdk<31)return true;
      final statuses=await [Permission.bluetoothScan,Permission.bluetoothConnect].request();
      return statuses.values.every((s)=>s.isGranted);
    }catch(_){return false;}
  }

  Future<bool> hasBluetoothPermissions() async {
    try{
      final sdk=await _channel.invokeMethod<int>('sdkInt');
      if(sdk==null)return false;
      if(sdk<31)return true;
      return (await Permission.bluetoothScan.status).isGranted&&
        (await Permission.bluetoothConnect.status).isGranted;
    }catch(_){return false;}
  }

  /// Scan for available Bluetooth printers (paired devices)
  Future<List<PrinterDevice>> scanDevices() async {
    try {
      // Request permissions first
      bool hasPermission = await hasBluetoothPermissions();
      if (!hasPermission) {
        debugPrint('Requesting Bluetooth permissions...');
        hasPermission = await requestBluetoothPermissions();
        if (!hasPermission) {
          debugPrint('Bluetooth permissions not granted');
          return [];
        }
      }

      final result = await _channel.invokeMethod<List<dynamic>>('scanDevices');
      if (result != null) {
        return result
            .map((d) => PrinterDevice.fromMap(Map<String, dynamic>.from(d)))
            .toList();
      }
      return [];
    } catch (e) {
      debugPrint('Scan error: $e');
      return [];
    }
  }

  /// Connect to a Bluetooth printer
  Future<bool> connect(PrinterDevice device) async {
    try {
      final result = await _channel.invokeMethod<bool>('connect', {
        'address': device.address,
        'name': device.name,
      });

      if (result == true) {
        _printerAddress = device.address;
        _printerName = device.name;
        _isConnected = true;

        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('printer_address', device.address);
        await prefs.setString('printer_name', device.name);

        debugPrint('Connected to printer: ${device.name}');
        return true;
      }
      return false;
    } catch (e) {
      debugPrint('Connect error: $e');
      return false;
    }
  }

  /// Disconnect from current printer
  Future<void> disconnect() async {
    try {
      await _channel.invokeMethod('disconnect');
    } catch (e) {
      debugPrint('Disconnect error: $e');
    }
    _isConnected = false;
  }

  /// Clear saved printer
  Future<void> clearPrinter() async {
    await disconnect();
    _printerAddress = null;
    _printerName = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('printer_address');
    await prefs.remove('printer_name');
  }

  /// Explicit printable text from a fresh server order. A successful socket write
  /// does not prove the paper was actually printed.
  Future<bool> printServerCopy(String text) async {
    if(text.isEmpty||text.length>16000||text.codeUnits.any((c)=>c!=10&&(c<32||c>126)))return false;
    await _checkConnection();
    if(!_isConnected)return false;
    try{return await _channel.invokeMethod<bool>('print',{'content':text})==true;}
    catch(_){_isConnected=false;return false;}
  }

  /// Print receipt for an order
  Future<bool> printReceipt(Order order, {String? cashierName}) async {
    // Try to reconnect if we have saved printer but not connected
    if (!_isConnected && _printerAddress != null) {
      try {
        final result = await _channel.invokeMethod<bool>('connect', {
          'address': _printerAddress,
          'name': _printerName,
        });
        _isConnected = result ?? false;
      } catch (e) {
        debugPrint('Reconnect error: $e');
      }
    }

    if (!_isConnected) {
      debugPrint('Printer not connected');
      return false;
    }

    // Update cashier name if provided
    if (cashierName != null) {
      _cashierName = cashierName;
    }

    final receiptText = _buildReceiptText(order);

    try {
      final result = await _channel.invokeMethod<bool>('print', {
        'content': receiptText,
      });
      debugPrint('Print result: $result');
      return result ?? false;
    } catch (e) {
      debugPrint('Print error: $e');
      return false;
    }
  }

  /// Build receipt text matching web format (for 58mm/80mm thermal printer)
  String _buildReceiptText(Order order) {
    final buffer = StringBuffer();
    const width = 32; // 32 chars for 58mm, 48 for 80mm

    // ========== HEADER ==========
    buffer.writeln(_center(_storeName, width));

    if (_storeAddress.isNotEmpty) {
      // Split long address
      _wrapText(_storeAddress, width).forEach((line) {
        buffer.writeln(_center(line, width));
      });
    }

    if (_storePhone.isNotEmpty) {
      buffer.writeln(_center('Tel: $_storePhone', width));
    }

    if (_receiptHeader.isNotEmpty) {
      buffer.writeln(_center(_receiptHeader, width));
    }

    buffer.writeln(_repeat('-', width));

    // ========== ORDER INFO ==========
    buffer.writeln(_leftRight('No:', order.orderNumber, width));
    buffer.writeln(
      _leftRight('Tanggal:', _formatDateTime(order.createdAt), width),
    );

    if (_cashierName.isNotEmpty) {
      buffer.writeln(_leftRight('Kasir:', _cashierName, width));
    }

    // Customer name
    if (order.customerName != null && order.customerName!.isNotEmpty) {
      buffer.writeln(_leftRight('Pelanggan:', order.customerName!, width));
    }

    // Table number for dine-in
    if (order.tableNumber != null && order.tableNumber!.isNotEmpty) {
      buffer.writeln(_leftRight('Meja:', order.tableNumber!, width));
    }

    buffer.writeln(_repeat('-', width));

    // ========== ITEMS ==========
    for (final item in order.items) {
      // Product name (bold in web, just print it here)
      buffer.writeln(item.product.name);

      // Quantity x Price = Subtotal
      final qtyLine = '  ${item.quantity} x ${_formatCurrency(item.unitPrice)}';
      final subtotal = _formatCurrency(item.subtotal);
      buffer.writeln(_leftRight(qtyLine, subtotal, width));

      // Modifiers
      for (final mod in item.modifiers) {
        final modPrice = mod.price > 0 ? '+${_formatCurrency(mod.price)}' : '';
        buffer.writeln(_leftRight('  + ${mod.optionName}', modPrice, width));
      }

      // Item notes
      if (item.notes != null && item.notes!.isNotEmpty) {
        buffer.writeln('  Note: ${item.notes}');
      }
    }

    buffer.writeln(_repeat('-', width));

    // ========== TOTALS ==========
    buffer.writeln(
      _leftRight('Subtotal', _formatCurrency(order.subtotal), width),
    );

    if (order.discount > 0) {
      buffer.writeln(
        _leftRight('Diskon', '-${_formatCurrency(order.discount)}', width),
      );
    }

    if (order.tax > 0) {
      buffer.writeln(_leftRight('Pajak', _formatCurrency(order.tax), width));
    }

    if (order.serviceCharge > 0) {
      buffer.writeln(
        _leftRight('Service', _formatCurrency(order.serviceCharge), width),
      );
    }

    buffer.writeln(_repeat('=', width));
    buffer.writeln(_leftRight('TOTAL', _formatCurrency(order.total), width));

    buffer.writeln(_repeat('-', width));

    // ========== PAYMENT ==========
    final paymentLabel = _getPaymentMethodLabel(order.paymentMethod);
    buffer.writeln(_leftRight('Metode', paymentLabel, width));
    buffer.writeln(
      _leftRight('Dibayar', _formatCurrency(order.amountPaid), width),
    );

    if (order.paymentMethod == 'cash' && order.change > 0) {
      buffer.writeln(
        _leftRight('Kembalian', _formatCurrency(order.change), width),
      );
    }

    buffer.writeln(_repeat('-', width));

    // ========== FOOTER ==========
    buffer.writeln('');
    buffer.writeln(_center(_receiptFooter, width));
    buffer.writeln(_center('WePOS by WFS Project', width));
    buffer.writeln('');
    buffer.writeln('');
    buffer.writeln('');

    return buffer.toString();
  }

  /// Wrap long text into multiple lines
  List<String> _wrapText(String text, int width) {
    final words = text.split(' ');
    final lines = <String>[];
    var currentLine = '';

    for (final word in words) {
      if ((currentLine + ' ' + word).trim().length <= width) {
        currentLine = (currentLine + ' ' + word).trim();
      } else {
        if (currentLine.isNotEmpty) lines.add(currentLine);
        currentLine = word;
      }
    }
    if (currentLine.isNotEmpty) lines.add(currentLine);

    return lines;
  }

  String _center(String text, int width) {
    if (text.length >= width) return text;
    final padding = (width - text.length) ~/ 2;
    return ' ' * padding + text;
  }

  String _leftRight(String left, String right, int width) {
    final spaces = width - left.length - right.length;
    if (spaces < 1) return '$left $right';
    return '$left${' ' * spaces}$right';
  }

  String _repeat(String char, int count) => char * count;

  String _getPaymentMethodLabel(String method) {
    switch (method) {
      case 'cash':
        return 'Tunai';
      case 'qris':
        return 'QRIS';
      case 'card':
        return 'Kartu';
      case 'transfer':
        return 'Transfer';
      default:
        return method.toUpperCase();
    }
  }

  String _formatCurrency(double amount) {
    final formatted = amount
        .toStringAsFixed(0)
        .replaceAllMapped(
          RegExp(r'(\d{1,3})(?=(\d{3})+(?!\d))'),
          (Match m) => '${m[1]}.',
        );
    return 'Rp$formatted';
  }

  String _formatDateTime(DateTime dt) {
    return '${dt.day.toString().padLeft(2, '0')}/${dt.month.toString().padLeft(2, '0')}/${dt.year} '
        '${dt.hour.toString().padLeft(2, '0')}:${dt.minute.toString().padLeft(2, '0')}';
  }
}

/// Printer device model
class PrinterDevice {
  final String name;
  final String address;
  final String type;

  PrinterDevice({
    required this.name,
    required this.address,
    this.type = 'thermal',
  });

  factory PrinterDevice.fromMap(Map<String, dynamic> map) {
    return PrinterDevice(
      name: map['name'] ?? 'Unknown',
      address: map['address'] ?? '',
      type: map['type'] ?? 'thermal',
    );
  }
}
