import 'package:dio/dio.dart';

import '../models/order.dart';
import '../models/store_settings.dart';
import 'api_service.dart';
import 'checkout_outbox.dart';
import 'prefs_outbox_store.dart';

class CheckoutTotals {
  final double subtotal;
  final double discount;
  final double loyaltyDiscount;
  final int loyaltyPointsUsed;
  final double service;
  final double tax;
  final double total;

  const CheckoutTotals({
    required this.subtotal,
    this.discount = 0,
    this.loyaltyDiscount = 0,
    this.loyaltyPointsUsed = 0,
    this.service = 0,
    this.tax = 0,
    required this.total,
  });

  /// Mirrors the server pricing order: subtotal, voucher discount, loyalty,
  /// service charge, tax. The server remains the source of truth.
  factory CheckoutTotals.forCart(
    List<CartItem> items,
    StoreSettings settings, {
    double discountAmount = 0,
    int loyaltyPoints = 0,
  }) {
    final subtotal = items.fold<double>(0, (sum, item) => sum + item.subtotal);
    final appliedDiscount = discountAmount <= 0
        ? 0.0
        : (discountAmount > subtotal ? subtotal : discountAmount)
              .roundToDouble();
    var afterDiscount = subtotal - appliedDiscount;
    if (afterDiscount < 0) afterDiscount = 0;

    var usedPoints = 0;
    var loyaltyOff = 0.0;
    if (loyaltyPoints > 0 && settings.loyaltyPointValue > 0) {
      final maxRedeemable = (afterDiscount / settings.loyaltyPointValue).floor();
      usedPoints = loyaltyPoints < maxRedeemable
          ? loyaltyPoints
          : maxRedeemable;
      if (usedPoints < 0) usedPoints = 0;
      loyaltyOff = (usedPoints * settings.loyaltyPointValue).toDouble();
      if (loyaltyOff > afterDiscount) loyaltyOff = afterDiscount;
      afterDiscount = afterDiscount - loyaltyOff;
      if (afterDiscount < 0) afterDiscount = 0;
    }

    var service = 0.0;
    if (settings.serviceChargeEnabled) {
      service = (afterDiscount * (settings.serviceCharge / 100)).roundToDouble();
    }

    var tax = 0.0;
    final taxBase = settings.taxOnServiceCharge
        ? (afterDiscount + service)
        : afterDiscount;
    if (settings.taxEnabled && settings.taxRate > 0) {
      tax = settings.taxInclusive
          ? (taxBase - taxBase / (1 + settings.taxRate / 100)).roundToDouble()
          : (taxBase * settings.taxRate / 100).roundToDouble();
    }

    final rawTotal = (afterDiscount + (settings.taxInclusive ? 0 : tax) + service)
        .roundToDouble();
    final rounding = settings.cashRounding;
    final total = (rounding == 100 || rounding == 500)
        ? ((rawTotal / rounding).round() * rounding).toDouble()
        : rawTotal;

    return CheckoutTotals(
      subtotal: subtotal.roundToDouble(),
      discount: appliedDiscount,
      loyaltyDiscount: loyaltyOff.roundToDouble(),
      loyaltyPointsUsed: usedPoints,
      service: service,
      tax: tax,
      total: total,
    );
  }
}

class CheckoutService {
  CheckoutService(this.api);

  final ApiService api;

  late final CheckoutOutbox outbox = CheckoutOutbox(
    store: PrefsOutboxStore(),
    sender: _send,
  );

  Future<SendOutcome> _send(OutboxEntry entry) async {
    try {
      final response = await api.submitCheckout(
        entry.payload,
        entry.idempotencyKey,
      );
      return SendOutcome.response(
        response.statusCode,
        _asMap(response.data),
      );
    } on DioException catch (error) {
      final response = error.response;
      if (response != null) {
        return SendOutcome.response(
          response.statusCode,
          _asMap(response.data),
        );
      }
      return SendOutcome.network(error.message ?? error.type.name);
    } catch (error) {
      return SendOutcome.network(error.toString());
    }
  }

  /// Queues the cart and tries to send it once. The entry keeps its key even
  /// when offline, so the retry is safe.
  Future<OutboxEntry> submit({
    required List<CartItem> items,
    required String origin,
    required String orderType,
    String? tableNumber,
    int? customerId,
    int? discountId,
    int loyaltyPoints = 0,
    String? notes,
    required List<Map<String, dynamic>> payments,
  }) async {
    final payload = buildPayload(
      items: items,
      orderType: orderType,
      tableNumber: tableNumber,
      customerId: customerId,
      discountId: discountId,
      loyaltyPoints: loyaltyPoints,
      notes: notes,
      payments: payments,
    );

    final displayItems = items
        .map(
          (item) => <String, dynamic>{
            'name': item.displayName,
            'quantity': item.quantity,
            'unit_price': item.unitPrice,
            'subtotal': item.subtotal,
          },
        )
        .toList();

    final queued = await outbox.enqueue(
      payload: payload,
      origin: origin,
      displayItems: displayItems,
    );
    await outbox.sync(currentOrigin: origin);

    final all = await outbox.entries();
    return all.firstWhere(
      (entry) => entry.localId == queued.localId,
      orElse: () => queued,
    );
  }

  Future<SyncReport> sync(String origin) =>
      outbox.sync(currentOrigin: origin);

  Future<List<OutboxEntry>> entries() => outbox.entries();

  Future<void> retry(int localId) => outbox.retry(localId);

  Future<void> discard(int localId) => outbox.discard(localId);

  static Map<String, dynamic> buildPayload({
    required List<CartItem> items,
    required String orderType,
    String? tableNumber,
    int? customerId,
    int? discountId,
    int loyaltyPoints = 0,
    String? notes,
    required List<Map<String, dynamic>> payments,
  }) {
    return {
      'items': items.map((item) => item.toCheckoutJson()).toList(),
      'order_type': orderType,
      if (tableNumber != null && tableNumber.trim().isNotEmpty)
        'table_number': tableNumber.trim(),
      if (customerId != null) 'customer_id': customerId,
      if (discountId != null) 'discount_id': discountId,
      if (loyaltyPoints > 0) 'loyalty_points': loyaltyPoints,
      if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
      'payments': payments,
    };
  }

  static Map<String, dynamic>? _asMap(dynamic data) {
    if (data is Map<String, dynamic>) return data;
    if (data is Map) return Map<String, dynamic>.from(data);
    return null;
  }
}

/// Server receipt stored on a confirmed outbox entry.
class CheckoutReceiptLine {
  final String name;
  final int quantity;
  final double unitPrice;
  final double subtotal;
  final List<String> modifiers;

  const CheckoutReceiptLine({
    required this.name,
    required this.quantity,
    required this.unitPrice,
    required this.subtotal,
    this.modifiers = const [],
  });
}
