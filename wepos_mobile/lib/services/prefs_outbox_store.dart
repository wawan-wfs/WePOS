import 'package:shared_preferences/shared_preferences.dart';

import 'checkout_outbox.dart';

const _outboxKey = 'wepos.checkout.outbox.v1';

class PrefsOutboxStore implements OutboxStore {
  @override
  Future<String?> read() async {
    final prefs = await SharedPreferences.getInstance();
    return prefs.getString(_outboxKey);
  }

  @override
  Future<void> write(String value) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_outboxKey, value);
  }
}
