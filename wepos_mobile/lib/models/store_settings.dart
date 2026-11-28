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
  final bool serviceChargeEnabled;
  final bool autoPrintReceipt;
  final String orderPrefix;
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
    this.serviceChargeEnabled = false,
    this.autoPrintReceipt = true,
    this.orderPrefix = 'ORD',
    this.receiptHeader,
    this.receiptFooter,
  });

  factory StoreSettings.fromJson(Map<String, dynamic> json) {
    final settings = json['settings'] ?? {};
    final receipt = json['receipt'] ?? {};

    return StoreSettings(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      address: json['address'],
      phone: json['phone'],
      logoUrl: json['logo'],
      currency: json['currency'] ?? 'IDR',
      taxRate: (json['tax_rate'] ?? 0).toDouble(),
      serviceCharge: (json['service_charge'] ?? 0).toDouble(),
      taxEnabled: settings['tax_enabled'] == true,
      taxInclusive: settings['tax_inclusive'] == true,
      serviceChargeEnabled: settings['service_charge_enabled'] == true,
      autoPrintReceipt: settings['auto_print_receipt'] != false,
      orderPrefix: settings['order_prefix'] ?? 'ORD',
      receiptHeader: receipt['header'],
      receiptFooter: receipt['footer'],
    );
  }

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
}

class Discount {
  final int id;
  final String name;
  final String? code;
  final String type; // 'percentage' or 'fixed'
  final double value;
  final double minOrder;
  final double? maxDiscount;
  double? calculatedAmount; // Amount after calculation

  Discount({
    required this.id,
    required this.name,
    this.code,
    required this.type,
    required this.value,
    this.minOrder = 0,
    this.maxDiscount,
    this.calculatedAmount,
  });

  factory Discount.fromJson(Map<String, dynamic> json) {
    return Discount(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      code: json['code'],
      type: json['type'] ?? 'percentage',
      value: (json['value'] ?? 0).toDouble(),
      minOrder: (json['min_order'] ?? 0).toDouble(),
      maxDiscount: json['max_discount'] != null
          ? (json['max_discount']).toDouble()
          : null,
      calculatedAmount: json['discount_amount'] != null
          ? (json['discount_amount']).toDouble()
          : null,
    );
  }

  /// Calculate discount amount for a given subtotal
  double calculateDiscount(double subtotal) {
    if (subtotal < minOrder) return 0;

    double discount;
    if (type == 'percentage') {
      discount = subtotal * (value / 100);
      if (maxDiscount != null && discount > maxDiscount!) {
        discount = maxDiscount!;
      }
    } else {
      discount = value;
    }

    return discount > subtotal ? subtotal : discount;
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
