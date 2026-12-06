import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/models/store_settings.dart';

void main() {
  test('StoreSettings parses delivery_channels and computes markup price', () {
    final settings = StoreSettings.fromJson({
      'id': 1,
      'name': 'Toko Delivery',
      'settings': {
        'delivery_channels': {
          'gofood': {'enabled': true, 'markup_pct': 20, 'commission_pct': 20},
          'grabfood': {'enabled': false, 'markup_pct': 25, 'commission_pct': 20},
        },
      },
      'receipt': {},
    });

    expect(settings.deliveryChannels['gofood']?.enabled, isTrue);
    expect(settings.deliveryChannels['gofood']?.markupPct, 20);
    expect(settings.deliveryChannels['grabfood']?.enabled, isFalse);

    expect(settings.applyChannelMarkup(25000, 'gofood'), 30000);
    expect(settings.applyChannelMarkup(25000, 'grabfood'), 25000);
    expect(settings.applyChannelMarkup(25000, null), 25000);

    final serialized = settings.toJson()['settings'] as Map;
    expect((serialized['delivery_channels'] as Map)['gofood']['markup_pct'], 20);
  });
}
