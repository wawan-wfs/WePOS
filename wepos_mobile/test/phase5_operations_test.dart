import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/models/store_settings.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/thermal_printer_service.dart';

void main() {
  test('StoreSettings parses and serializes blind_shift_close', () {
    final enabled = StoreSettings.fromJson({
      'id': 1,
      'name': 'Toko Uji',
      'settings': {
        'tax_enabled': true,
        'blind_shift_close': true,
      },
      'receipt': {},
    });

    expect(enabled.blindShiftClose, isTrue);
    expect((enabled.toJson()['settings'] as Map)['blind_shift_close'], isTrue);

    final disabled = StoreSettings.fromJson({
      'id': 2,
      'name': 'Toko Normal',
      'settings': {},
      'receipt': {},
    });
    expect(disabled.blindShiftClose, isFalse);
  });

  test('ThermalPrinterService formats outbox receipt text for WhatsApp sharing', () {
    final settings = StoreSettings(id: 1, name: 'Warung Kopi');
    final now = DateTime(2026, 12, 6, 10, 30);
    final entry = OutboxEntry(
      localId: 1,
      origin: 'https://example.test',
      idempotencyKey: 'key-12345678',
      fingerprint: 'fp-1',
      payload: {
        'order_type': 'dine_in',
        'table_number': 'Meja 3',
        'payments': [
          {'payment_method': 'cash', 'amount': 50000},
        ],
      },
      status: OutboxStatus.confirmed,
      orderNumber: 'ORD-261206-0001',
      total: 40000,
      change: 10000,
      receiptItems: [
        {'name': 'Kopi Susu', 'quantity': 2, 'subtotal': 40000},
      ],
      createdAt: now,
      updatedAt: now,
    );

    final text = ThermalPrinterService.formatReceiptFromOutbox(entry, settings);

    expect(text, contains('Warung Kopi'));
    expect(text, contains('ORD-261206-0001'));
    expect(text, contains('Kopi Susu'));
    expect(text, contains('40.000'));
  });
}
