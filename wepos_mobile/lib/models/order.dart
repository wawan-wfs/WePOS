import 'product.dart';

class SelectedModifier {
  final int modifierId;
  final String modifierName;
  final int optionId;
  final String optionName;
  final double price;

  SelectedModifier({
    required this.modifierId,
    required this.modifierName,
    required this.optionId,
    required this.optionName,
    this.price = 0,
  });

  Map<String, dynamic> toJson() => {
    'modifier_option_id': optionId,
    'name': '$modifierName: $optionName',
    'price': price,
  };
}

class CartItem {
  final Product product;
  final ProductVariant? variant;
  int quantity;
  String? notes;
  final List<SelectedModifier> modifiers;

  CartItem({
    required this.product,
    this.variant,
    this.quantity = 1,
    this.notes,
    this.modifiers = const [],
  });

  double get modifiersTotal => modifiers.fold(0, (sum, m) => sum + m.price);

  double get unitPrice => (variant?.price ?? product.price) + modifiersTotal;

  double get subtotal => unitPrice * quantity;

  String get displayName =>
      variant == null ? product.name : '${product.name} (${variant!.name})';

  Map<String, dynamic> toJson() {
    return {
      'product_id': product.id,
      'variant_id': variant?.id,
      'product_name': displayName,
      'price': unitPrice,
      'quantity': quantity,
      'subtotal': subtotal,
      'notes': notes,
      'modifiers': modifiers.map((m) => m.toJson()).toList(),
    };
  }

  Map<String, dynamic> toCheckoutJson() {
    return {
      'product_id': product.id,
      if (variant != null) 'variant_id': variant!.id,
      'quantity': quantity,
      if (notes != null && notes!.trim().isNotEmpty) 'notes': notes!.trim(),
      if (modifiers.isNotEmpty)
        'modifiers': modifiers
            .map((m) => {'modifier_option_id': m.optionId})
            .toList(),
    };
  }

  // Create a unique key based on product, variant and modifiers
  String get uniqueKey {
    final modifierIds = modifiers.map((m) => m.optionId).toList()..sort();
    return '${product.id}_${variant?.id ?? 0}_${modifierIds.join('_')}';
  }
}

class Order {
  final String? id;
  final String orderNumber;
  final List<CartItem> items;
  final double subtotal;
  final double discount;
  final double tax;
  final double serviceCharge;
  final double total;
  final double amountPaid;
  final double change;
  final String paymentMethod;
  final String paymentStatus;
  final String status;
  final DateTime createdAt;
  final bool isSynced;
  final bool kitchenEnabled;

  // Additional fields for receipt
  final String? customerName;
  final String? tableNumber;
  final String? orderType;

  Order({
    this.id,
    required this.orderNumber,
    required this.items,
    required this.subtotal,
    this.discount = 0,
    this.tax = 0,
    this.serviceCharge = 0,
    required this.total,
    this.amountPaid = 0,
    this.change = 0,
    required this.paymentMethod,
    this.paymentStatus = 'paid',
    this.status = 'completed',
    required this.createdAt,
    this.isSynced = false,
    this.kitchenEnabled = false,
    this.customerName,
    this.tableNumber,
    this.orderType,
  });

  factory Order.fromJson(Map<String, dynamic> json) {
    return Order(
      id: json['id']?.toString(),
      orderNumber: json['order_number'] ?? '',
      items: [], // Items loaded separately
      subtotal: (json['subtotal'] ?? 0).toDouble(),
      discount: (json['discount'] ?? 0).toDouble(),
      tax: (json['tax'] ?? 0).toDouble(),
      serviceCharge: (json['service_charge'] ?? 0).toDouble(),
      total: (json['total'] ?? 0).toDouble(),
      amountPaid: (json['amount_paid'] ?? 0).toDouble(),
      change: (json['change'] ?? 0).toDouble(),
      paymentMethod: json['payment_method'] ?? 'cash',
      paymentStatus: json['payment_status'] ?? 'paid',
      status: json['status'] ?? 'completed',
      createdAt: DateTime.parse(
        json['created_at'] ?? DateTime.now().toIso8601String(),
      ),
      isSynced: json['is_synced'] ?? true,
      kitchenEnabled: json['kitchen_enabled'] ?? false,
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'order_number': orderNumber,
      'items': items.map((e) => e.toJson()).toList(),
      'subtotal': subtotal,
      'discount': discount,
      'tax': tax,
      'service_charge': serviceCharge,
      'total': total,
      'amount_paid': amountPaid,
      'change': change,
      'payment_method': paymentMethod,
      'payment_status': paymentStatus,
      'status': status,
      'created_at': createdAt.toIso8601String(),
      'is_synced': isSynced,
    };
  }

  /// Human-readable status in Indonesian
  String get statusDisplay {
    switch (status) {
      case 'pending':
        return 'Menunggu Dapur';
      case 'processing':
        return 'Diproses';
      case 'ready':
        return 'Siap Diambil';
      case 'completed':
        return 'Selesai';
      case 'cancelled':
        return 'Dibatalkan';
      default:
        return status;
    }
  }

  /// Human-readable payment status
  String get paymentStatusDisplay {
    switch (paymentStatus) {
      case 'paid':
        return 'Sudah Dibayar';
      case 'unpaid':
        return 'Belum Dibayar';
      case 'partial':
        return 'Sebagian';
      default:
        return paymentStatus;
    }
  }
}
