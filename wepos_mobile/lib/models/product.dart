class Product {
  final int id;
  final String name;
  final String? sku;
  final String? barcode;
  final double price;
  final String? imageUrl;
  final int categoryId;
  final String? categoryName;
  final int stock;
  final bool trackStock;
  final bool hasModifiers;
  final bool hasVariants;
  final List<Modifier> modifiers;
  final List<ProductVariant> variants;

  Product({
    required this.id,
    required this.name,
    this.sku,
    this.barcode,
    required this.price,
    this.imageUrl,
    required this.categoryId,
    this.categoryName,
    this.stock = 0,
    this.trackStock = false,
    this.hasModifiers = false,
    this.hasVariants = false,
    this.modifiers = const [],
    this.variants = const [],
  });

  factory Product.fromJson(Map<String, dynamic> json) {
    // Handle price that might come as String or num
    double parsePrice(dynamic value) {
      if (value == null) return 0.0;
      if (value is num) return value.toDouble();
      if (value is String) return double.tryParse(value) ?? 0.0;
      return 0.0;
    }

    int parseInt(dynamic value) {
      if (value == null) return 0;
      if (value is int) return value;
      if (value is String) return int.tryParse(value) ?? 0;
      return 0;
    }

    List<Modifier> parseModifiers(dynamic modifiersJson) {
      if (modifiersJson == null) return [];
      if (modifiersJson is! List) return [];
      return modifiersJson.map((m) => Modifier.fromJson(m)).toList();
    }

    return Product(
      id: parseInt(json['id']),
      name: json['name'] ?? '',
      sku: json['sku'],
      barcode: json['barcode']?.toString(),
      price: parsePrice(json['price']),
      imageUrl: json['image'],
      categoryId: parseInt(json['category_id']),
      categoryName: json['category']?['name'],
      stock: parseInt(json['stock']),
      trackStock: json['track_stock'] == true,
      hasModifiers: json['has_modifiers'] == true,
      hasVariants: json['has_variants'] == true,
      modifiers: parseModifiers(json['modifiers']),
      variants: json['variants'] is List
          ? (json['variants'] as List)
                .map((v) => ProductVariant.fromJson(v))
                .toList()
          : const [],
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'sku': sku,
    'barcode': barcode,
    'price': price,
    'image': imageUrl,
    'category_id': categoryId,
    'stock': stock,
    'track_stock': trackStock,
    'has_modifiers': hasModifiers,
    'has_variants': hasVariants,
  };
}

class ProductVariant {
  final int id;
  final String name;
  final double price;
  final int stock;

  ProductVariant({
    required this.id,
    required this.name,
    required this.price,
    this.stock = 0,
  });

  factory ProductVariant.fromJson(Map<String, dynamic> json) {
    double parsePrice(dynamic value) {
      if (value is num) return value.toDouble();
      if (value is String) return double.tryParse(value) ?? 0.0;
      return 0.0;
    }

    return ProductVariant(
      id: json['id'] is String ? int.parse(json['id']) : (json['id'] ?? 0),
      name: json['name'] ?? '',
      price: parsePrice(json['price']),
      stock: json['stock'] is num ? (json['stock'] as num).toInt() : 0,
    );
  }
}

class Category {
  final int id;
  final String name;
  final String? icon;
  final int productsCount;

  Category({
    required this.id,
    required this.name,
    this.icon,
    this.productsCount = 0,
  });

  factory Category.fromJson(Map<String, dynamic> json) {
    return Category(
      id: json['id'] is String ? int.parse(json['id']) : json['id'],
      name: json['name'] ?? '',
      icon: json['icon'],
      productsCount: json['products_count'] ?? 0,
    );
  }
}

class Modifier {
  final int id;
  final String name;
  final bool isRequired;
  final int minSelections;
  final int maxSelections;
  final List<ModifierOption> options;

  Modifier({
    required this.id,
    required this.name,
    this.isRequired = false,
    this.minSelections = 0,
    this.maxSelections = 1,
    this.options = const [],
  });

  factory Modifier.fromJson(Map<String, dynamic> json) {
    List<ModifierOption> parseOptions(dynamic optionsJson) {
      if (optionsJson == null) return [];
      if (optionsJson is! List) return [];
      return optionsJson.map((o) => ModifierOption.fromJson(o)).toList();
    }

    return Modifier(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      isRequired: json['is_required'] == true,
      minSelections: json['min_selections'] ?? 0,
      maxSelections: json['max_selections'] ?? 1,
      options: parseOptions(json['options']),
    );
  }
}

class ModifierOption {
  final int id;
  final String name;
  final double price;
  final bool isDefault;

  ModifierOption({
    required this.id,
    required this.name,
    this.price = 0,
    this.isDefault = false,
  });

  factory ModifierOption.fromJson(Map<String, dynamic> json) {
    double parsePrice(dynamic value) {
      if (value == null) return 0.0;
      if (value is num) return value.toDouble();
      if (value is String) return double.tryParse(value) ?? 0.0;
      return 0.0;
    }

    return ModifierOption(
      id: json['id'] ?? 0,
      name: json['name'] ?? '',
      price: parsePrice(json['price']),
      isDefault: json['is_default'] == true,
    );
  }

  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'price': price};
}
