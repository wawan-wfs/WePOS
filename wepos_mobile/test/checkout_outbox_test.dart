import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:wepos_mobile/models/order.dart';
import 'package:wepos_mobile/models/product.dart';
import 'package:wepos_mobile/models/store_settings.dart';
import 'package:wepos_mobile/services/checkout_outbox.dart';
import 'package:wepos_mobile/services/checkout_service.dart';

void main() {
  final now = DateTime(2026, 1, 1, 10);

  CheckoutOutbox buildOutbox(
    MemoryOutboxStore store,
    OutboxSender sender,
  ) {
    var counter = 0;
    return CheckoutOutbox(
      store: store,
      sender: sender,
      clock: () => now,
      keyFactory: () => 'm-test-${++counter}',
    );
  }

  Map<String, dynamic> paymentMap() => {
    'items': [
      {
        'product_id': 1,
        'quantity': 1,
        'product_name': 'Nasi Goreng',
        'subtotal': 25000,
      },
    ],
    'order_type': 'takeaway',
    'payments': [
      {'payment_method': 'cash', 'amount': 25000},
    ],
  };

  test('enqueue stores a fresh key, origin and payload', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(201, null),
    );

    final entry = await outbox.enqueue(
      payload: paymentMap(),
      origin: '1:7',
    );

    expect(entry.idempotencyKey, 'm-test-1');
    expect(entry.origin, '1:7');
    expect(entry.status, OutboxStatus.pending);
    expect(entry.payload['order_type'], 'takeaway');
    expect(entry.fingerprint, contains('order_type'));

    final reloaded = await buildOutbox(
      store,
      (_) async => const SendOutcome.response(201, null),
    ).entries();
    expect(reloaded.single.idempotencyKey, 'm-test-1');
  });

  test('a 200 with order id and number confirms and stores server totals', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(200, {
        'data': {
          'id': 91,
          'order_number': 'TRX-91',
          'total': 27500,
          'change_amount': 2500,
        },
        'meta': {'replayed': true},
      }),
    );
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');

    final report = await outbox.sync(currentOrigin: '1:7');

    expect(report.sent, 1);
    final entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.confirmed);
    expect(entry.orderId, 91);
    expect(entry.orderNumber, 'TRX-91');
    expect(entry.total, 27500);
    expect(entry.change, 2500);
  });

  test('an incomplete success response never confirms and keeps the key', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(200, {
        'data': {'order_number': 'TRX-91'},
      }),
    );
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');

    final report = await outbox.sync(currentOrigin: '1:7');

    expect(report.sent, 0);
    final entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.pending);
    expect(entry.isConfirmed, isFalse);
    expect(entry.idempotencyKey, 'm-test-1');
  });

  test('a network error leaves the entry pending with the same key', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.network('timeout'),
    );
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');

    final report = await outbox.sync(currentOrigin: '1:7');

    expect(report.offline, isTrue);
    final entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.pending);
    expect(entry.idempotencyKey, 'm-test-1');
    expect(entry.attempts, 1);
  });

  test('an entry from another account is never sent', () async {
    final store = MemoryOutboxStore();
    var called = false;
    final outbox = buildOutbox(store, (_) async {
      called = true;
      return const SendOutcome.response(201, null);
    });
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');

    await outbox.sync(currentOrigin: '1:8');

    expect(called, isFalse);
    final entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.needsAttention);
    expect(entry.lastError, contains('akun atau toko lain'));
  });

  test('409 in progress stays pending while 409 reused needs attention', () async {
    final store = MemoryOutboxStore();
    var response = const SendOutcome.response(409, {
      'code': 'checkout_in_progress',
    });
    final outbox = buildOutbox(store, (_) async => response);
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    await outbox.sync(currentOrigin: '1:7');

    var entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.pending);

    response = const SendOutcome.response(409, {
      'code': 'idempotency_key_reused',
      'message': 'Kunci sudah dipakai.',
    });
    await outbox.retry(entry.localId);
    await outbox.sync(currentOrigin: '1:7');

    entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.needsAttention);
    expect(entry.lastError, 'Kunci sudah dipakai.');
  });

  test('a business rejection stops retrying and retry resets attempts', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(422, {
        'message': 'Stok tidak mencukupi',
      }),
    );
    final queued = await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    await outbox.sync(currentOrigin: '1:7');

    var entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.needsAttention);
    expect(entry.lastError, 'Stok tidak mencukupi');

    await outbox.retry(queued.localId);
    entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.pending);
    expect(entry.attempts, 0);
    expect(entry.idempotencyKey, 'm-test-1');
  });

  test('a sending entry from a killed process is retried safely', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(201, {
        'data': {'id': 5, 'order_number': 'TRX-5', 'total': 25000},
      }),
    );
    final queued = await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    final list = await outbox.entries();
    await store.write(
      jsonEncode([
        list.first.copyWith(status: OutboxStatus.sending).toJson(),
      ]),
    );
    expect(queued.idempotencyKey, 'm-test-1');

    final report = await outbox.sync(currentOrigin: '1:7');

    expect(report.sent, 1);
    expect((await outbox.entries()).single.status, OutboxStatus.confirmed);
  });

  test('sync prunes confirmed receipts older than the retention window', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(201, {
        'data': {'id': 1, 'order_number': 'TRX-1', 'total': 25000},
      }),
    );
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    await outbox.sync(currentOrigin: '1:7');
    expect((await outbox.entries()).single.isConfirmed, isTrue);

    // A second sync much later prunes the confirmed receipt locally.
    final later = CheckoutOutbox(
      store: store,
      sender: (_) async => const SendOutcome.response(201, null),
      clock: () => now.add(const Duration(hours: 25)),
    );
    await later.sync(currentOrigin: '1:7');

    expect(await later.entries(), isEmpty);
  });

  test('discard removes only that entry', () async {
    final store = MemoryOutboxStore();
    final outbox = buildOutbox(
      store,
      (_) async => const SendOutcome.response(201, null),
    );
    final first = await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');

    await outbox.discard(first.localId);

    final entries = await outbox.entries();
    expect(entries.length, 1);
    expect(entries.single.localId, 2);
  });

  test('concurrent enqueue during in-flight sync never loses the new entry', () async {
    final store = MemoryOutboxStore();
    final started = Completer<void>();
    final release = Completer<void>();
    final outbox = buildOutbox(store, (entry) async {
      if (entry.localId == 1 && !started.isCompleted) {
        started.complete();
        await release.future;
      }
      return SendOutcome.response(201, {
        'data': {
          'id': entry.localId,
          'order_number': 'TRX-${entry.localId}',
          'total': 25000,
        },
      });
    });

    await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    final syncFuture = outbox.sync(currentOrigin: '1:7');
    await started.future;

    // Enqueue a 2nd order while the 1st order HTTP request is still in-flight
    await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    release.complete();
    await syncFuture;

    final entries = await outbox.entries();
    expect(entries.length, 2);
    expect(entries.first.status, OutboxStatus.confirmed);
    expect(entries.last.status, OutboxStatus.pending);
  });

  test('repeated offline and 401 failures never burn maxAttempts', () async {
    final store = MemoryOutboxStore();
    var response = const SendOutcome.network('offline');
    var counter = 0;
    final outbox = CheckoutOutbox(
      store: store,
      sender: (_) async => response,
      clock: () => now,
      keyFactory: () => 'm-offline-${++counter}',
      maxAttempts: 2,
    );

    await outbox.enqueue(payload: paymentMap(), origin: '1:7');
    await outbox.sync(currentOrigin: '1:7');
    await outbox.sync(currentOrigin: '1:7');
    await outbox.sync(currentOrigin: '1:7');

    response = const SendOutcome.response(401, {'message': 'Unauthorized'});
    await outbox.sync(currentOrigin: '1:7');
    await outbox.sync(currentOrigin: '1:7');

    final entry = (await outbox.entries()).single;
    expect(entry.status, OutboxStatus.pending);
    expect(entry.serverAttempts, 0);
  });

  group('CheckoutTotals', () {
    Product product(double price) => Product(
      id: 1,
      name: 'Nasi Goreng',
      price: price,
      categoryId: 1,
    );

    StoreSettings settings({
      double taxRate = 0,
      bool taxEnabled = false,
      bool taxInclusive = false,
      double service = 0,
      bool serviceEnabled = false,
    }) => StoreSettings(
      id: 1,
      name: 'Toko',
      taxRate: taxRate,
      taxEnabled: taxEnabled,
      taxInclusive: taxInclusive,
      serviceCharge: service,
      serviceChargeEnabled: serviceEnabled,
    );

    test('plain subtotal without tax or service', () {
      final totals = CheckoutTotals.forCart(
        [CartItem(product: product(25000), quantity: 2)],
        settings(),
      );
      expect(totals.subtotal, 50000);
      expect(totals.total, 50000);
    });

    test('service charge and exclusive tax are rounded like the server', () {
      final totals = CheckoutTotals.forCart(
        [CartItem(product: product(33333))],
        settings(taxRate: 11, taxEnabled: true, service: 5, serviceEnabled: true),
      );
      expect(totals.service, 1667);
      expect(totals.tax, 3667);
      expect(totals.total, 38667);
    });

    test('inclusive tax is already in the total', () {
      final totals = CheckoutTotals.forCart(
        [CartItem(product: product(11100))],
        settings(taxRate: 11, taxEnabled: true, taxInclusive: true),
      );
      expect(totals.total, 11100);
      expect(totals.tax, 1100);
    });

    test('voucher discount and loyalty points mirror server pricing', () {
      final customSettings = StoreSettings(
        id: 1,
        name: 'Toko',
        taxRate: 10,
        taxEnabled: true,
        loyaltyPointValue: 100,
        loyaltyIdrPerPoint: 1000,
      );
      final totals = CheckoutTotals.forCart(
        [CartItem(product: product(25000), quantity: 2)],
        customSettings,
        discountAmount: 10000,
        loyaltyPoints: 50,
      );
      expect(totals.subtotal, 50000);
      expect(totals.discount, 10000);
      expect(totals.loyaltyDiscount, 5000);
      expect(totals.loyaltyPointsUsed, 50);
      expect(totals.tax, 3500);
      expect(totals.total, 38500);
    });

    test('PB1 tax_on_service_charge and cashRounding mirror server', () {
      final pb1Settings = StoreSettings(
        id: 1,
        name: 'Resto',
        taxRate: 10,
        taxEnabled: true,
        taxOnServiceCharge: true,
        serviceCharge: 10,
        serviceChargeEnabled: true,
        cashRounding: 500,
      );
      final totals = CheckoutTotals.forCart(
        [CartItem(product: product(10100), quantity: 1)],
        pb1Settings,
      );
      // 10,100 + 10% svc (1,010) = 11,110 -> PB1 10% (1,111) -> raw 12,221 -> rounded 500 = 12,000
      expect(totals.service, 1010);
      expect(totals.tax, 1111);
      expect(totals.total, 12000);
    });

    test('buildPayload attaches customer, discount, loyalty and notes only when present', () {
      final minimal = CheckoutService.buildPayload(
        items: [CartItem(product: product(25000))],
        orderType: 'takeaway',
        payments: const [
          {'payment_method': 'cash', 'amount': 25000},
        ],
      );
      expect(minimal.containsKey('customer_id'), isFalse);
      expect(minimal.containsKey('discount_id'), isFalse);
      expect(minimal.containsKey('loyalty_points'), isFalse);
      expect(minimal.containsKey('notes'), isFalse);

      final enriched = CheckoutService.buildPayload(
        items: [CartItem(product: product(25000))],
        orderType: 'dine_in',
        tableNumber: 'Meja 3',
        customerId: 12,
        discountId: 4,
        loyaltyPoints: 25,
        notes: 'Tanpa es',
        payments: const [
          {'payment_method': 'cash', 'amount': 10000},
          {'payment_method': 'qris', 'amount': 15000},
        ],
      );
      expect(enriched['customer_id'], 12);
      expect(enriched['discount_id'], 4);
      expect(enriched['loyalty_points'], 25);
      expect(enriched['notes'], 'Tanpa es');
      expect((enriched['payments'] as List).length, 2);
    });
  });
}
