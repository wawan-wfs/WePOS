import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import '../models/product.dart';
import '../models/order.dart';
import '../models/customer.dart';
import '../models/store_settings.dart';
import '../services/api_service.dart';
import '../services/database_service.dart';
import '../services/sync_service.dart';
import '../services/print_service.dart';

class PosProvider with ChangeNotifier {
  final ApiService _api = ApiService();
  final DatabaseService _db = DatabaseService();
  final SyncService _sync = SyncService();

  List<Product> _products = [];
  List<Category> _categories = [];
  List<Customer> _customers = [];
  List<Discount> _discounts = [];
  final List<CartItem> _cart = [];
  int? _selectedCategoryId;
  Customer? _selectedCustomer;
  Discount? _selectedDiscount;
  StoreSettings? _storeSettings;
  String? _tableNumber;
  String _orderType = 'dine_in';
  bool _isLoading = false;
  String? _error;

  List<Product> get products => _products;
  List<Category> get categories => _categories;
  List<Customer> get customers => _customers;
  List<Discount> get discounts => _discounts;
  List<CartItem> get cart => _cart;
  int? get selectedCategoryId => _selectedCategoryId;
  Customer? get selectedCustomer => _selectedCustomer;
  Discount? get selectedDiscount => _selectedDiscount;
  StoreSettings? get storeSettings => _storeSettings;
  String? get tableNumber => _tableNumber;
  String get orderType => _orderType;
  bool get isLoading => _isLoading;
  String? get error => _error;

  List<Product> get filteredProducts {
    if (_selectedCategoryId == null) return _products;
    return _products.where((p) => p.categoryId == _selectedCategoryId).toList();
  }

  double get cartSubtotal => _cart.fold(0, (sum, item) => sum + item.subtotal);

  double get cartDiscount {
    if (_selectedDiscount == null) return 0;
    return _selectedDiscount!.calculateDiscount(cartSubtotal);
  }

  double get subtotalAfterDiscount => cartSubtotal - cartDiscount;

  double get cartTax {
    if (_storeSettings == null)
      return subtotalAfterDiscount * 0.1; // Default 10%
    return _storeSettings!.calculateTax(subtotalAfterDiscount);
  }

  double get cartServiceCharge {
    if (_storeSettings == null) return 0;
    return _storeSettings!.calculateServiceCharge(subtotalAfterDiscount);
  }

  double get cartTotal => subtotalAfterDiscount + cartTax + cartServiceCharge;
  int get cartItemCount => _cart.fold(0, (sum, item) => sum + item.quantity);

  Future<void> loadStoreSettings() async {
    try {
      final response = await _api.getStoreSettings();
      if (response.statusCode == 200) {
        _storeSettings = StoreSettings.fromJson(response.data);

        // Update PrintService with store settings for receipt
        await PrintService().updateStoreSettings(
          storeName: _storeSettings!.name,
          storeAddress: _storeSettings!.address,
          storePhone: _storeSettings!.phone,
          receiptHeader: _storeSettings!.receiptHeader,
          receiptFooter: _storeSettings!.receiptFooter,
        );

        notifyListeners();
      }
    } catch (e) {
      debugPrint('Load store settings error: $e');
    }
  }

  Future<void> loadDiscounts() async {
    try {
      final response = await _api.getDiscounts();
      if (response.statusCode == 200) {
        final rawData = response.data;
        List<dynamic> dataList;

        if (rawData is Map && rawData.containsKey('data')) {
          dataList = rawData['data'] as List<dynamic>;
        } else if (rawData is List) {
          dataList = rawData;
        } else {
          dataList = [];
        }

        _discounts = dataList
            .map((e) => Discount.fromJson(e as Map<String, dynamic>))
            .toList();
        notifyListeners();
      }
    } catch (e) {
      debugPrint('Load discounts error: $e');
    }
  }

  void setOrderType(String type) {
    _orderType = type;
    notifyListeners();
  }

  void setTableNumber(String? table) {
    _tableNumber = table;
    notifyListeners();
  }

  void setDiscount(Discount? discount) {
    _selectedDiscount = discount;
    notifyListeners();
  }

  void clearDiscount() {
    _selectedDiscount = null;
    notifyListeners();
  }

  Future<void> loadProducts() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      bool isOnline = await _sync.checkConnectivity();

      if (isOnline) {
        try {
          final response = await _api.getProducts();
          if (response.statusCode == 200) {
            final rawData = response.data;
            List<dynamic> dataList;

            if (rawData is Map && rawData.containsKey('data')) {
              dataList = rawData['data'] as List<dynamic>;
            } else if (rawData is List) {
              dataList = rawData;
            } else {
              dataList = [];
            }

            final data = dataList
                .map((e) => e as Map<String, dynamic>)
                .toList();
            _products = data.map((e) => Product.fromJson(e)).toList();
            await _db.cacheProducts(data);
            _error = null;
          }
        } catch (e) {
          debugPrint('API Error: $e');
          await _loadFromCache();
        }
      } else {
        await _loadFromCache();
      }
    } catch (e) {
      _error = 'Gagal memuat produk: $e';
      debugPrint('Load products error: $e');
    }

    _isLoading = false;
    notifyListeners();
  }

  Future<void> _loadFromCache() async {
    final cached = await _db.getCachedProducts();
    _products = cached.map((e) => Product.fromJson(e)).toList();
    if (_products.isEmpty) {
      _error = 'Tidak ada data produk tersimpan';
    }
  }

  Future<void> loadCategories() async {
    try {
      bool isOnline = await _sync.checkConnectivity();

      if (isOnline) {
        try {
          final response = await _api.getCategories();
          if (response.statusCode == 200) {
            final rawData = response.data;
            List<dynamic> dataList;

            if (rawData is Map && rawData.containsKey('data')) {
              dataList = rawData['data'] as List<dynamic>;
            } else if (rawData is List) {
              dataList = rawData;
            } else {
              dataList = [];
            }

            final data = dataList
                .map((e) => e as Map<String, dynamic>)
                .toList();
            _categories = data.map((e) => Category.fromJson(e)).toList();
            await _db.cacheCategories(data);
          }
        } catch (e) {
          final cached = await _db.getCachedCategories();
          _categories = cached.map((e) => Category.fromJson(e)).toList();
        }
      } else {
        final cached = await _db.getCachedCategories();
        _categories = cached.map((e) => Category.fromJson(e)).toList();
      }
    } catch (e) {
      debugPrint('Load categories error: $e');
    }
    notifyListeners();
  }

  Future<void> loadCustomers({String? search}) async {
    try {
      final response = await _api.getCustomers(search: search);
      if (response.statusCode == 200) {
        final rawData = response.data;
        List<dynamic> dataList;

        if (rawData is Map && rawData.containsKey('data')) {
          dataList = rawData['data'] as List<dynamic>;
        } else if (rawData is List) {
          dataList = rawData;
        } else {
          dataList = [];
        }

        _customers = dataList
            .map((e) => Customer.fromJson(e as Map<String, dynamic>))
            .toList();
        notifyListeners();
      }
    } catch (e) {
      debugPrint('Load customers error: $e');
    }
  }

  void selectCategory(int? categoryId) {
    _selectedCategoryId = categoryId;
    notifyListeners();
  }

  void selectCustomer(Customer? customer) {
    _selectedCustomer = customer;
    notifyListeners();
  }

  void clearCustomer() {
    _selectedCustomer = null;
    notifyListeners();
  }

  // Add to cart without modifiers (for products without modifiers)
  void addToCart(Product product) {
    if (product.hasModifiers) {
      // Don't add directly - show modifier modal instead
      return;
    }
    _addToCartInternal(product, []);
  }

  // Add to cart with modifiers
  void addToCartWithModifiers(
    Product product,
    List<SelectedModifier> modifiers,
  ) {
    _addToCartInternal(product, modifiers);
  }

  void _addToCartInternal(Product product, List<SelectedModifier> modifiers) {
    // Create unique key for this product + modifiers combination
    final tempItem = CartItem(product: product, modifiers: modifiers);
    final uniqueKey = tempItem.uniqueKey;

    // Find existing item with same product + modifiers
    final existingIndex = _cart.indexWhere(
      (item) => item.uniqueKey == uniqueKey,
    );

    if (existingIndex >= 0) {
      _cart[existingIndex].quantity++;
    } else {
      _cart.add(CartItem(product: product, modifiers: modifiers));
    }
    notifyListeners();
  }

  void updateQuantity(int productId, int quantity) {
    final index = _cart.indexWhere((item) => item.product.id == productId);
    if (index >= 0) {
      if (quantity <= 0) {
        _cart.removeAt(index);
      } else {
        _cart[index].quantity = quantity;
      }
      notifyListeners();
    }
  }

  void updateCartItemQuantity(String uniqueKey, int quantity) {
    final index = _cart.indexWhere((item) => item.uniqueKey == uniqueKey);
    if (index >= 0) {
      if (quantity <= 0) {
        _cart.removeAt(index);
      } else {
        _cart[index].quantity = quantity;
      }
      notifyListeners();
    }
  }

  void removeFromCart(int productId) {
    _cart.removeWhere((item) => item.product.id == productId);
    notifyListeners();
  }

  void removeCartItem(String uniqueKey) {
    _cart.removeWhere((item) => item.uniqueKey == uniqueKey);
    notifyListeners();
  }

  void updateItemNotes(int productId, String notes) {
    final index = _cart.indexWhere((item) => item.product.id == productId);
    if (index >= 0) {
      _cart[index].notes = notes;
      notifyListeners();
    }
  }

  void clearCart() {
    _cart.clear();
    notifyListeners();
  }

  Future<Order?> checkout(String paymentMethod, {double? amountPaid}) async {
    if (_cart.isEmpty) return null;

    final orderNumber = 'ORD${DateTime.now().millisecondsSinceEpoch}';
    final cartItems = List<CartItem>.from(_cart);
    final subtotal = cartSubtotal;
    final tax = cartTax;
    final total = cartTotal;

    final orderData = {
      'items': cartItems
          .map(
            (e) => <String, dynamic>{
              'product_id': e.product.id,
              'quantity': e.quantity,
              'price': e.unitPrice, // Include modifier prices
              'notes': e.notes ?? '',
              'modifiers': e.modifiers.map((m) => m.toJson()).toList(),
            },
          )
          .toList(),
      'subtotal': subtotal,
      'tax': tax,
      'service_charge': cartServiceCharge,
      'discount': cartDiscount,
      'total': total,
      'payment_method': paymentMethod,
      'amount_paid': amountPaid ?? total,
      'order_type': _orderType,
      if (_tableNumber != null && _tableNumber!.isNotEmpty)
        'table_number': _tableNumber,
      if (_selectedCustomer != null) 'customer_id': _selectedCustomer!.id,
      if (_selectedDiscount != null) 'discount_id': _selectedDiscount!.id,
    };

    bool isSynced = false;
    String? orderId;
    double apiChange = (amountPaid ?? total) - total;
    String orderStatus = 'completed';
    String paymentStatus = 'paid';
    bool kitchenEnabled = false;

    try {
      bool isOnline = _sync.isOnline;

      if (isOnline) {
        try {
          debugPrint('Sending order: $orderData');
          final response = await _api.createOrder(orderData);
          debugPrint('Order response: ${response.statusCode} ${response.data}');
          if (response.statusCode == 200 || response.statusCode == 201) {
            isSynced = true;
            orderId = response.data['id']?.toString();
            apiChange = (response.data['change'] ?? apiChange).toDouble();
            orderStatus = response.data['status'] ?? 'completed';
            paymentStatus = response.data['payment_status'] ?? 'paid';
            kitchenEnabled = response.data['kitchen_enabled'] ?? false;
            debugPrint(
              'Order synced successfully: $orderId, status: $orderStatus',
            );
          }
        } catch (e) {
          debugPrint('API order error: $e');
          if (e is DioException && e.response != null) {
            debugPrint('Error response: ${e.response?.data}');
          }
        }
      }

      if (!isSynced) {
        await _db.saveOfflineOrder(orderData);
        debugPrint('Order saved offline: $orderNumber');
      }
    } catch (e) {
      debugPrint('Checkout error: $e');
      await _db.saveOfflineOrder(orderData);
    }

    final order = Order(
      id: orderId,
      orderNumber: orderNumber,
      items: cartItems,
      subtotal: subtotal,
      discount: cartDiscount,
      tax: tax,
      serviceCharge: cartServiceCharge,
      total: total,
      amountPaid: amountPaid ?? total,
      change: apiChange,
      paymentMethod: paymentMethod,
      paymentStatus: paymentStatus,
      status: orderStatus,
      createdAt: DateTime.now(),
      isSynced: isSynced,
      kitchenEnabled: kitchenEnabled,
      customerName: _selectedCustomer?.name,
      tableNumber: _tableNumber,
      orderType: _orderType,
    );

    // Clear cart and selections
    _cart.clear();
    _selectedCustomer = null;
    _selectedDiscount = null;
    _tableNumber = null;
    notifyListeners();

    return order;
  }
}
