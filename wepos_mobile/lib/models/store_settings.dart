class DeliveryChannelConfig {
  final bool enabled;
  final double markupPct;
  final double commissionPct;

  const DeliveryChannelConfig({
    this.enabled = true,
    this.markupPct = 0,
    this.commissionPct = 0,
  });

  factory DeliveryChannelConfig.fromJson(Map<String, dynamic> json) {
    return DeliveryChannelConfig(
      enabled: json['enabled'] != false,
      markupPct: (json['markup_pct'] as num?)?.toDouble() ?? 0,
      commissionPct: (json['commission_pct'] as num?)?.toDouble() ?? 0,
    );
  }

  Map<String, dynamic> toJson() => {
    'enabled': enabled,
    'markup_pct': markupPct,
    'commission_pct': commissionPct,
  };
}

class StoreSettings {
  final int id;
  final String name;
  final String? address;
  final String? phone;
  final String? logoUrl;
  final String currency;
  final double taxRate;
  final double serviceCharge;
  final bool taxEnabled;
  final bool taxInclusive;
  final bool taxOnServiceCharge;
  final bool serviceChargeEnabled;
  final int cashRounding;
  final bool blindShiftClose;
  final int kdsSlaMinutes;
  final String qrisProvider;
  final Map<String, DeliveryChannelConfig> deliveryChannels;
  final bool autoPrintReceipt;
  final String orderPrefix;
  final int loyaltyPointValue;
  final int loyaltyIdrPerPoint;
  final String? receiptHeader;
  final String? receiptFooter;

  StoreSettings({
    required this.id,
    required this.name,
    this.address,
    this.phone,
    this.logoUrl,
    this.currency = 'IDR',
    this.taxRate = 0,
    this.serviceCharge = 0,
    this.taxEnabled = false,
    this.taxInclusive = false,
    this.taxOnServiceCharge = false,
    this.serviceChargeEnabled = false,
    this.cashRounding = 0,
    this.blindShiftClose = false,
    this.kdsSlaMinutes = 15,
    this.qrisProvider = 'manual',
    this.deliveryChannels = const {},
    this.autoPrintReceipt = true,
    this.orderPrefix = 'ORD',
    this.loyaltyPointValue = 1,
    this.loyaltyIdrPerPoint = 1000,
    this.receiptHeader,
    this.receiptFooter,
  });

  factory StoreSettings.fromJson(Map<String, dynamic> json) {
    final settings = json['settings'] is Map
        ? json['settings'] as Map
        : const <String, dynamic>{};
    final receipt = json['receipt'] is Map
        ? json['receipt'] as Map
        : const <String, dynamic>{};

    final rawChannels = settings['delivery_channels'];
    final channels = <String, DeliveryChannelConfig>{};
    if (rawChannels is Map) {
      rawChannels.forEach((key, value) {
        if (value is Map) {
          channels['$key'] = DeliveryChannelConfig.fromJson(
            Map<String, dynamic>.from(value),
          );
        }
      });
    }

    return StoreSettings(
      id: (json['id'] as num?)?.toInt() ?? 0,
      name: '${json['name'] ?? ''}',
      address: json['address'] as String?,
      phone: json['phone'] as String?,
      logoUrl: json['logo'] as String?,
      currency: '${json['currency'] ?? 'IDR'}',
      taxRate: (json['tax_rate'] as num?)?.toDouble() ?? 0,
      serviceCharge: (json['service_charge'] as num?)?.toDouble() ?? 0,
      taxEnabled: settings['tax_enabled'] == true,
      taxInclusive: settings['tax_inclusive'] == true,
      taxOnServiceCharge: settings['tax_on_service_charge'] == true,
      serviceChargeEnabled: settings['service_charge_enabled'] == true,
      cashRounding: (settings['cash_rounding'] as num?)?.toInt() ?? 0,
      blindShiftClose: settings['blind_shift_close'] == true,
      kdsSlaMinutes: (settings['kds_sla_minutes'] as num?)?.toInt() ?? 15,
      qrisProvider: '${settings['qris_provider'] ?? 'manual'}',
      deliveryChannels: channels,
      autoPrintReceipt: settings['auto_print_receipt'] != false,
      orderPrefix: '${settings['order_prefix'] ?? 'ORD'}',
      loyaltyPointValue:
          (settings['loyalty_point_value'] as num?)?.toInt() ?? 1,
      loyaltyIdrPerPoint:
          (settings['loyalty_idr_per_point'] as num?)?.toInt() ?? 1000,
      receiptHeader: receipt['header'] as String?,
      receiptFooter: receipt['footer'] as String?,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'address': address,
    'phone': phone,
    'logo': logoUrl,
    'currency': currency,
    'tax_rate': taxRate,
    'service_charge': serviceCharge,
    'settings': {
      'tax_enabled': taxEnabled,
      'tax_inclusive': taxInclusive,
      'tax_on_service_charge': taxOnServiceCharge,
      'service_charge_enabled': serviceChargeEnabled,
      'cash_rounding': cashRounding,
      'blind_shift_close': blindShiftClose,
      'kds_sla_minutes': kdsSlaMinutes,
      'qris_provider': qrisProvider,
      'delivery_channels': deliveryChannels.map((k, v) => MapEntry(k, v.toJson())),
      'auto_print_receipt': autoPrintReceipt,
      'order_prefix': orderPrefix,
      'loyalty_point_value': loyaltyPointValue,
      'loyalty_idr_per_point': loyaltyIdrPerPoint,
    },
    'receipt': {'header': receiptHeader, 'footer': receiptFooter},
  };

  /// Calculate tax amount for a given subtotal
  double calculateTax(double subtotal) {
    if (!taxEnabled || taxRate <= 0) return 0;
    return subtotal * (taxRate / 100);
  }

  /// Calculate service charge for a given subtotal
  double calculateServiceCharge(double subtotal) {
    if (!serviceChargeEnabled || serviceCharge <= 0) return 0;
    return subtotal * (serviceCharge / 100);
  }

  /// Apply delivery channel markup to a base price
  double applyChannelMarkup(double basePrice, String? channel) {
    if (channel == null || channel.isEmpty) return basePrice;
    final cfg = deliveryChannels[channel];
    if (cfg == null || !cfg.enabled || cfg.markupPct <= 0) return basePrice;
    return (basePrice * (1 + cfg.markupPct / 100)).roundToDouble();
  }
}

class Discount {
  final int id;
  final String name;
  final String? code;
  final String type; // 'percentage' or 'fixed'
  final String ruleType;
  final bool autoApply;
  final double value;
  final double minOrder;
  final double? maxDiscount;
  final String? startTime;
  final String? endTime;
  final int? buyQty;
  final int? getQty;
  final String? validUntil;
  double? calculatedAmount; // Amount after calculation

  Discount({
    required this.id,
    required this.name,
    this.code,
    required this.type,
    this.ruleType = 'voucher',
    this.autoApply = false,
    required this.value,
    this.minOrder = 0,
    this.maxDiscount,
    this.startTime,
    this.endTime,
    this.buyQty,
    this.getQty,
    this.validUntil,
    this.calculatedAmount,
  });

  factory Discount.fromJson(Map<String, dynamic> json) {
    final minOrderRaw = json['min_order_amount'] ?? json['min_order'] ?? 0;
    return Discount(
      id: (json['id'] as num?)?.toInt() ?? 0,
      name: '${json['name'] ?? ''}',
      code: json['code'] as String?,
      type: '${json['type'] ?? 'percentage'}',
      ruleType: '${json['rule_type'] ?? 'voucher'}',
      autoApply: json['auto_apply'] == true,
      value: (json['value'] as num?)?.toDouble() ?? 0,
      minOrder: minOrderRaw is num ? minOrderRaw.toDouble() : 0,
      maxDiscount: (json['max_discount'] as num?)?.toDouble(),
      startTime: json['start_time'] as String?,
      endTime: json['end_time'] as String?,
      buyQty: (json['buy_qty'] as num?)?.toInt(),
      getQty: (json['get_qty'] as num?)?.toInt(),
      validUntil: json['valid_until'] as String?,
      calculatedAmount: (json['discount_amount'] as num?)?.toDouble(),
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'code': code,
    'type': type,
    'rule_type': ruleType,
    'auto_apply': autoApply,
    'value': value,
    'min_order_amount': minOrder,
    'max_discount': maxDiscount,
    if (startTime != null) 'start_time': startTime,
    if (endTime != null) 'end_time': endTime,
    if (buyQty != null) 'buy_qty': buyQty,
    if (getQty != null) 'get_qty': getQty,
    'valid_until': validUntil,
    if (calculatedAmount != null) 'discount_amount': calculatedAmount,
  };

  /// Calculate discount amount for a given subtotal
  double calculateDiscount(double subtotal) {
    if (subtotal < minOrder) return 0;

    double discount;
    if (type == 'percentage') {
      discount = subtotal * (value / 100);
      if (maxDiscount != null && maxDiscount! > 0 && discount > maxDiscount!) {
        discount = maxDiscount!;
      }
    } else {
      discount = value;
    }

    return discount > subtotal ? subtotal : discount.roundToDouble();
  }

  /// Display formatted value
  String get displayValue {
    if (type == 'percentage') {
      return '${value.toStringAsFixed(0)}%';
    } else {
      return 'Rp ${value.toStringAsFixed(0).replaceAllMapped(RegExp(r'(\d{1,3})(?=(\d{3})+(?!\d))'), (m) => '${m[1]}.')}';
    }
  }
}
