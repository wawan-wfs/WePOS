// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:wepos_mobile/models/order.dart';
import 'package:wepos_mobile/models/product.dart';
import 'package:wepos_mobile/models/store_settings.dart';
import 'package:wepos_mobile/screens/cashier/cart_sheet.dart';
import 'package:wepos_mobile/services/api_service.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/checkout_service.dart';

import 'support/mobile_test_doubles.dart';

Future<ApiService> buildApi() async {
  SharedPreferences.setMockInitialValues({});
  final api = ApiService.withDependencies(store: MemorySessionStore());
  await api.init(await SharedPreferences.getInstance());
  return api;
}

final _settings = StoreSettings(
  id: 1,
  name: 'WePOS Demo',
  taxRate: 10,
  taxEnabled: false,
  serviceCharge: 5,
  serviceChargeEnabled: true,
);

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({});
  });

  Future<void> phone(WidgetTester tester, Widget child) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(MaterialApp(home: Scaffold(body: child)));
    await tester.pumpAndSettle();
  }

  testWidgets('cart sheet fits a phone and shows server-aligned totals', (
    tester,
  ) async {
    final api = await buildApi();
    final product = Product(
      id: 1,
      name: 'Nasi Goreng Special',
      price: 25000,
      categoryId: 1,
    );

    await phone(
      tester,
      CartSheet(
        api: api,
        checkout: CheckoutService(api),
        items: [CartItem(product: product, quantity: 2)],
        settings: _settings,
        shiftOpen: true,
        origin: '1:7',
      ),
    );

    expect(find.text('Keranjang'), findsOneWidget);
    expect(find.text('Nasi Goreng Special'), findsOneWidget);
    expect(find.text('Rp 52.500'), findsOneWidget);
    expect(find.text('Bayar Rp 52.500'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('payment sheet suggests cash and never shows negative change', (
    tester,
  ) async {
    await phone(
      tester,
      PaymentSheet(
        totals: const CheckoutTotals(subtotal: 50000, total: 50000),
        busy: false,
        onConfirm: (_, _, _) {},
      ),
    );

    expect(find.text('Pembayaran'), findsOneWidget);
    expect(find.text('Uang pas'), findsOneWidget);
    expect(find.text('Kembalian'), findsOneWidget);
    expect(find.text('Rp 0'), findsWidgets);
    expect(tester.takeException(), isNull);

    await tester.tap(find.text('Uang pas'));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  });

  testWidgets('receipt dialog shows confirmed server totals', (tester) async {
    final entry = OutboxEntry(
      localId: 1,
      idempotencyKey: 'm-test',
      origin: '1:7',
      fingerprint: 'x',
      payload: {
        'items': [
          {
            'product_name': 'Nasi Goreng Special',
            'quantity': 2,
            'subtotal': 50000,
          },
        ],
      },
      status: OutboxStatus.confirmed,
      orderId: 9,
      orderNumber: 'TRX-9',
      total: 52500,
      change: 7500,
      createdAt: DateTime(2026, 1, 1),
      updatedAt: DateTime(2026, 1, 1),
    );

    await phone(tester, ReceiptDialog(entry: entry));

    expect(find.text('Pembayaran berhasil'), findsOneWidget);
    expect(find.text('TRX-9'), findsOneWidget);
    expect(find.text('Rp 52.500'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('receipt dialog renders real item names from CheckoutService.buildPayload + server receiptItems', (
    tester,
  ) async {
    final product = Product(
      id: 12,
      name: 'Kopi Susu Gula Aren',
      price: 22000,
      categoryId: 1,
    );
    final payload = CheckoutService.buildPayload(
      items: [CartItem(product: product, quantity: 2)],
      orderType: 'takeaway',
      payments: const [
        {'payment_method': 'cash', 'amount': 50000},
      ],
    );

    final entry = OutboxEntry(
      localId: 2,
      idempotencyKey: 'm-real-payload-1',
      origin: '1:7',
      fingerprint: 'y',
      payload: payload,
      receiptItems: const [
        {'name': 'Kopi Susu Gula Aren', 'quantity': 2, 'subtotal': 44000},
      ],
      status: OutboxStatus.confirmed,
      orderId: 99,
      orderNumber: 'TRX-99',
      total: 44000,
      change: 6000,
      createdAt: DateTime(2026, 1, 1),
      updatedAt: DateTime(2026, 1, 1),
    );

    await phone(tester, ReceiptDialog(entry: entry));

    expect(find.text('2× Kopi Susu Gula Aren'), findsOneWidget);
    expect(find.text('Rp 44.000'), findsWidgets);
    expect(tester.takeException(), isNull);
  });
}
