class User {
  final int id;
  final String name;
  final String email;
  final String? role;
  final bool isOwner;
  final bool canRefund;
  final int storeId;
  final String? storeName;

  User({
    required this.id,
    required this.name,
    required this.email,
    this.role,
    this.isOwner = false,
    this.canRefund = false,
    required this.storeId,
    this.storeName,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    return User(
      id: json['id'],
      name: json['name'],
      email: json['email'],
      role: json['role'],
      isOwner: json['is_owner'] ?? json['role'] == 'owner',
      canRefund: json['can_refund'] == true,
      storeId: json['store_id'] ?? 1,
      storeName: json['store']?['name'] ?? json['store_name'],
    );
  }

  Map<String, dynamic> toJson() {
    return {
      'id': id,
      'name': name,
      'email': email,
      'role': role,
      'is_owner': isOwner,
      'can_refund': canRefund,
      'store_id': storeId,
      'store_name': storeName,
    };
  }
}
