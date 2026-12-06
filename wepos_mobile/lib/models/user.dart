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
    final store = json['store'];
    final rawStoreId =
        json['store_id'] ?? (store is Map ? store['id'] : null);
    final parsedStoreId = rawStoreId is num
        ? rawStoreId.toInt()
        : int.tryParse('${rawStoreId ?? ''}');
    if (parsedStoreId == null || parsedStoreId <= 0) {
      throw const FormatException('store_id pengguna tidak valid.');
    }

    return User(
      id: (json['id'] as num).toInt(),
      name: json['name'] as String,
      email: json['email'] as String,
      role: json['role'] as String?,
      isOwner: json['is_owner'] ?? json['role'] == 'owner',
      canRefund: json['can_refund'] == true,
      storeId: parsedStoreId,
      storeName: (store is Map ? store['name'] : null) ?? json['store_name'],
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
