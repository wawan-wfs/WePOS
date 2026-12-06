class MobileCustomer {
  final int id;
  final String name;
  final String? phone;
  final String? email;
  final int loyaltyPoints;
  final String tier;

  const MobileCustomer({
    required this.id,
    required this.name,
    this.phone,
    this.email,
    this.loyaltyPoints = 0,
    this.tier = 'bronze',
  });

  factory MobileCustomer.fromJson(Map<String, dynamic> json) {
    return MobileCustomer(
      id: (json['id'] as num?)?.toInt() ?? 0,
      name: '${json['name'] ?? ''}',
      phone: json['phone'] as String?,
      email: json['email'] as String?,
      loyaltyPoints: (json['loyalty_points'] as num?)?.toInt() ?? 0,
      tier: '${json['tier'] ?? 'bronze'}',
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'phone': phone,
    'email': email,
    'loyalty_points': loyaltyPoints,
    'tier': tier,
  };

  MobileCustomer copyWith({
    int? id,
    String? name,
    String? phone,
    String? email,
    int? loyaltyPoints,
    String? tier,
  }) => MobileCustomer(
    id: id ?? this.id,
    name: name ?? this.name,
    phone: phone ?? this.phone,
    email: email ?? this.email,
    loyaltyPoints: loyaltyPoints ?? this.loyaltyPoints,
    tier: tier ?? this.tier,
  );
}
