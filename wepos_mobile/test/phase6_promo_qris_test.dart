import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/models/store_settings.dart';

void main() {
  test('StoreSettings parses and serializes kds_sla_minutes and qris_provider', () {
    final settings = StoreSettings.fromJson({
      'id': 1,
      'name': 'Toko QRIS',
      'settings': {
        'kds_sla_minutes': 20,
        'qris_provider': 'midtrans',
      },
      'receipt': {},
    });

    expect(settings.kdsSlaMinutes, 20);
    expect(settings.qrisProvider, 'midtrans');
    final map = settings.toJson()['settings'] as Map;
    expect(map['kds_sla_minutes'], 20);
    expect(map['qris_provider'], 'midtrans');
  });

  test('Discount parses smart promo fields (Happy Hour & BOGO)', () {
    final discount = Discount.fromJson({
      'id': 9,
      'name': 'Happy Hour Kopi',
      'code': 'HAPPY20',
      'type': 'percentage',
      'rule_type': 'bogo',
      'auto_apply': true,
      'value': 0,
      'min_order_amount': 0,
      'start_time': '14:00',
      'end_time': '17:00',
      'buy_qty': 2,
      'get_qty': 1,
    });

    expect(discount.ruleType, 'bogo');
    expect(discount.autoApply, isTrue);
    expect(discount.startTime, '14:00');
    expect(discount.endTime, '17:00');
    expect(discount.buyQty, 2);
    expect(discount.getQty, 1);
  });
}
