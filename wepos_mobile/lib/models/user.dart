class User {
  final int id;
  final String name;
  final String email;
  final String? role;
  final bool isOwner;
  final bool canViewReports;
  final bool canViewInventory;
  final int storeId;
  final String? storeName;

  User({
    required this.id,
    required this.name,
    required this.email,
    this.role,
    this.isOwner = false,
    this.canViewReports = false,
    this.canViewInventory = false,
    required this.storeId,
    this.storeName,
  });

  factory User.fromJson(Map<String, dynamic> json) {
    if(json['id'] is! int||json['id']<=0||json['store_id'] is! int||json['store_id']<=0){
      throw const FormatException('Identitas akun atau toko tidak valid');
    }
    return User(
      id: json['id'],
      name: json['name'],
      email: json['email'],
      role: json['role'],
      isOwner: json['is_owner'] ?? json['role'] == 'owner',
      canViewReports: json['can_view_reports'] == true,
      canViewInventory: json['can_view_inventory'] == true,
      storeId: json['store_id'],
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
      'can_view_reports': canViewReports,
      'can_view_inventory': canViewInventory,
      'store_id': storeId,
      'store_name': storeName,
    };
  }
}
