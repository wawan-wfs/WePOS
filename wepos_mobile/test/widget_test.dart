// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/main.dart';
import 'package:wepos_mobile/services/api_service.dart';

import 'support/mobile_test_doubles.dart';

void main() {
  testWidgets('WePOS opens login and allows configuring a server', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final api = ApiService.withDependencies(store: MemorySessionStore());
    await api.init(await SharedPreferences.getInstance());

    await tester.pumpWidget(MyApp(api: api));
    await tester.pumpAndSettle();
    expect(find.text('WePOS Mobile'), findsOneWidget);
    expect(find.text('Masuk'), findsOneWidget);
    expect(find.text('BUKA KIOSK PRESENSI'), findsNothing);

    await tester.ensureVisible(find.text('Atur alamat server'));
    await tester.tap(find.text('Atur alamat server'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('server-origin-field')), 'https://toko.example');
    await tester.tap(find.text('Simpan'));
    await tester.pumpAndSettle();

    expect(api.origin, Uri.parse('https://toko.example'));
    expect(find.text('Pengaturan server'), findsNothing);
  });
}
