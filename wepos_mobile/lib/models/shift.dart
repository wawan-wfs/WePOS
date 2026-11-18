class Shift {
  final int id;
  final int userId;
  final String? userName;
  final DateTime openedAt;
  final DateTime? closedAt;
  final double openingCash;
  final double? closingCash;
  final double? expectedCash;
  final double? cashDifference;
  final double totalSales;
  final int totalTransactions;
  final String status; // 'open' or 'closed'
  final String? notes;

  Shift({
    required this.id,
    required this.userId,
    this.userName,
    required this.openedAt,
    this.closedAt,
    required this.openingCash,
    this.closingCash,
    this.expectedCash,
    this.cashDifference,
    this.totalSales = 0,
    this.totalTransactions = 0,
    required this.status,
    this.notes,
  });

  factory Shift.fromJson(Map<String, dynamic> json) {
    return Shift(
      id: json['id'] ?? 0,
      userId: json['user_id'] ?? 0,
      userName: json['user_name'],
      openedAt: DateTime.parse(json['opened_at']),
      closedAt: json['closed_at'] != null
          ? DateTime.parse(json['closed_at'])
          : null,
      openingCash: (json['opening_cash'] ?? 0).toDouble(),
      closingCash: json['closing_cash'] != null
          ? (json['closing_cash']).toDouble()
          : null,
      expectedCash: json['expected_cash'] != null
          ? (json['expected_cash']).toDouble()
          : null,
      cashDifference: json['cash_difference'] != null
          ? (json['cash_difference']).toDouble()
          : null,
      totalSales: (json['total_sales'] ?? 0).toDouble(),
      totalTransactions: json['total_transactions'] ?? 0,
      status: json['status'] ?? 'open',
      notes: json['notes'],
    );
  }

  bool get isOpen => status == 'open';

  Duration get duration {
    final end = closedAt ?? DateTime.now();
    return end.difference(openedAt);
  }

  String get durationDisplay {
    final d = duration;
    final hours = d.inHours;
    final minutes = d.inMinutes.remainder(60);
    return '${hours}j ${minutes}m';
  }
}

class ShiftSummary {
  final Shift shift;
  final double openingCash;
  final double expectedCash;
  final double totalSales;
  final int totalTransactions;
  final Map<String, double> byPaymentMethod;
  final String duration;

  ShiftSummary({
    required this.shift,
    required this.openingCash,
    required this.expectedCash,
    required this.totalSales,
    required this.totalTransactions,
    required this.byPaymentMethod,
    required this.duration,
  });

  factory ShiftSummary.fromJson(Map<String, dynamic> json) {
    final summary = json['summary'] ?? {};
    final byMethod = summary['by_payment_method'] ?? {};

    return ShiftSummary(
      shift: Shift.fromJson(json['shift']),
      openingCash: (summary['opening_cash'] ?? 0).toDouble(),
      expectedCash: (summary['expected_cash'] ?? 0).toDouble(),
      totalSales: (summary['total_sales'] ?? 0).toDouble(),
      totalTransactions: summary['total_transactions'] ?? 0,
      byPaymentMethod: {
        'cash': (byMethod['cash'] ?? 0).toDouble(),
        'qris': (byMethod['qris'] ?? 0).toDouble(),
        'card': (byMethod['card'] ?? 0).toDouble(),
        'transfer': (byMethod['transfer'] ?? 0).toDouble(),
      },
      duration: summary['duration'] ?? '',
    );
  }
}
