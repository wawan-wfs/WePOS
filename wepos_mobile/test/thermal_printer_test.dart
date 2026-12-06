import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/models/store_settings.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/thermal_printer_service.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  test('formats 58mm receipt from confirmed outbox entry', () {
    final settings = StoreSettings(
      id: 1,
      name: 'Kopi Nusantara',
      address: 'Jl. Merdeka 10',
      phone: '08123456789',
      receiptFooter: 'Sampai jumpa lagi!',
    );
    final entry = OutboxEntry(
      localId: 1,
      idempotencyKey: 'm-print-1',
      origin: '1:1',
      fingerprint: 'fp',
      payload: {
        'order_type': 'dine_in',
        'table_number': 'Meja 4',
        'payments': [
          {'payment_method': 'cash', 'amount': 60000},
        ],
        'notes': 'Sedikit gula',
      },
      receiptItems: const [
        {'name': 'Es Kopi Susu', 'quantity': 2, 'unit_price': 25000, 'subtotal': 50000},
      ],
      status: OutboxStatus.confirmed,
      orderId: 7,
      orderNumber: 'ORD-261206-0007',
      total: 50000,
      change: 10000,
      createdAt: DateTime(2026, 12, 6, 14, 30),
      updatedAt: DateTime(2026, 12, 6, 14, 30),
    );

    final receipt = ThermalPrinterService.formatReceiptFromOutbox(entry, settings);

    expect(receipt, contains('Kopi Nusantara'));
    expect(receipt, contains('ORD-261206-0007'));
    expect(receipt, contains('Dine-in (Meja 4)'));
    expect(receipt, contains('Es Kopi Susu'));
    expect(receipt, contains('TOTAL'));
    expect(receipt, contains('Rp 50.000'));
    expect(receipt, contains('Kembalian'));
    expect(receipt, contains('Rp 10.000'));
    expect(receipt, contains('Catatan: Sedikit gula'));
    expect(receipt, contains('Sampai jumpa lagi!'));
  });

  test('scanDevices and printReceipt invoke wepos/printer method channel', () async {
    const channel = MethodChannel('wepos/printer_test');
    final calls = <MethodCall>[];
    var connected = false;

    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
        .setMockMethodCallHandler(channel, (call) async {
          calls.add(call);
          switch (call.method) {
            case 'scanDevices':
              return [
                {
                  'name': 'RPP02N Thermal',
                  'address': '00:11:22:33:44:55',
                  'type': 'bluetooth',
                },
              ];
            case 'isConnected':
              return connected;
            case 'connect':
              connected = true;
              return true;
            case 'print':
              return true;
            default:
              return true;
          }
        });

    addTearDown(
      () => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger
          .setMockMethodCallHandler(channel, null),
    );

    final service = ThermalPrinterService(channel: channel);
    final devices = await service.scanDevices();
    expect(devices.length, 1);
    expect(devices.single.address, '00:11:22:33:44:55');

    await service.savePreferredPrinter(devices.single);
    await service.printReceipt('TEST STRUK');

    expect(calls.map((c) => c.method), [
      'scanDevices',
      'isConnected',
      'connect',
      'print',
    ]);
  });
}
