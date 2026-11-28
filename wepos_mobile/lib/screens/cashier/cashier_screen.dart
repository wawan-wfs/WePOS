import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../../models/order.dart';
import '../../models/product.dart';
import '../../models/store_settings.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../services/checkout_service.dart';
import '../catalog/catalog_screen.dart';
import 'cart_sheet.dart';
import 'orders_screen.dart';
import 'outbox_screen.dart';

class CashierScreen extends StatefulWidget {
  const CashierScreen({super.key, required this.api});

  final ApiService api;

  @override
  State<CashierScreen> createState() => _CashierScreenState();
}

class _ShiftView {
  final int id;
  final double totalSales;
  final int transactions;

  const _ShiftView({
    required this.id,
    required this.totalSales,
    required this.transactions,
  });
}

class _CashierScreenState extends State<CashierScreen>
    with WidgetsBindingObserver {
  late final CheckoutService _checkout = CheckoutService(widget.api);

  StoreSettings? _settings;
  List<Category> _categories = [];
  List<Product> _products = [];
  _ShiftView? _shift;
  int? _categoryId;
  String _search = '';
  bool _busy = true;
  bool _syncing = false;
  int _openOutbox = 0;
  String? _error;
  final Map<String, CartItem> _cart = {};

  String get _origin {
    final user = context.read<AuthProvider>().user;
    return user == null ? 'unknown' : '${user.storeId}:${user.id}';
  }

  double get _cartTotal =>
      _cart.values.fold<double>(0, (sum, item) => sum + item.subtotal);

  int get _cartCount =>
      _cart.values.fold<int>(0, (sum, item) => sum + item.quantity);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _load();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _syncOutbox();
  }

  Future<void> _load() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final responses = await Future.wait([
        _loadAllProducts(),
        widget.api.getCategories(),
        widget.api.getStoreSettings(),
        widget.api.getCurrentShift(),
      ]);
      final categoriesResponse = responses[1] as Response;
      final settingsResponse = responses[2] as Response;
      final shiftResponse = responses[3] as Response;
      if (!mounted) return;
      setState(() {
        _products = responses[0] as List<Product>;
        _categories = (categoriesResponse.data as Map)['data'] is List
            ? ((categoriesResponse.data as Map)['data'] as List)
                  .map(
                    (item) =>
                        Category.fromJson(Map<String, dynamic>.from(item as Map)),
                  )
                  .toList()
            : <Category>[];
        _settings = StoreSettings.fromJson(
          Map<String, dynamic>.from(settingsResponse.data as Map),
        );
        final shiftData =
            ((shiftResponse.data as Map)['data'] as Map?)?['shift'];
        _shift = shiftData is Map
            ? _ShiftView(
                id: shiftData['id'] as int,
                totalSales:
                    (shiftData['total_sales'] as num?)?.toDouble() ?? 0,
                transactions:
                    (shiftData['total_transactions'] as num?)?.toInt() ?? 0,
              )
            : null;
      });
      await _syncOutbox();
    } on DioException catch (exception) {
      if (!mounted) return;
      if (exception.response?.statusCode == 401) {
        await context.read<AuthProvider>().expireSession();
        return;
      }
      setState(
        () => _error = 'Data kasir tidak dapat dimuat. Periksa koneksi lalu coba lagi.',
      );
    } catch (_) {
      if (mounted) {
        setState(() => _error = 'Format data dari server tidak valid.');
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<List<Product>> _loadAllProducts() async {
    final products = <Product>[];
    var page = 1;
    var lastPage = 1;
    do {
      final response = await widget.api.getProducts(page: page);
      final catalog = response.data as Map;
      products.addAll(
        (catalog['data'] as List).map(
          (item) => Product.fromJson(Map<String, dynamic>.from(item as Map)),
        ),
      );
      lastPage = (catalog['meta']?['last_page'] as num?)?.toInt() ?? 1;
      page++;
    } while (page <= lastPage && page <= 10);
    return products;
  }

  Future<void> _syncOutbox() async {
    if (_syncing || _settings == null) return;
    setState(() => _syncing = true);
    try {
      await _checkout.sync(_origin);
      final entries = await _checkout.entries();
      if (!mounted) return;
      setState(() => _openOutbox = entries.where((e) => e.isOpen).length);
    } finally {
      if (mounted) setState(() => _syncing = false);
    }
  }

  void _addSimple(Product product) {
    final item = CartItem(product: product);
    setState(() {
      final existing = _cart[item.uniqueKey];
      if (existing != null) {
        existing.quantity++;
      } else {
        _cart[item.uniqueKey] = item;
      }
    });
  }

  Future<void> _pickProduct(Product product) async {
    if (product.trackStock && product.stock <= 0) {
      _snack('Stok ${product.name} habis.');
      return;
    }
    if (!product.hasVariants && !product.hasModifiers) {
      _addSimple(product);
      return;
    }

    final item = await showModalBottomSheet<CartItem>(
      context: context,
      isScrollControlled: true,
      builder: (_) => AddItemSheet(product: product),
    );
    if (item == null || !mounted) return;
    setState(() {
      final existing = _cart[item.uniqueKey];
      if (existing != null) {
        existing.quantity += item.quantity;
      } else {
        _cart[item.uniqueKey] = item;
      }
    });
  }

  Future<void> _openCart() async {
    if (_cart.isEmpty) return;
    final cleared = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => CartSheet(
        api: widget.api,
        checkout: _checkout,
        items: _cart.values.toList(),
        settings: _settings,
        shiftOpen: _shift != null,
        origin: _origin,
      ),
    );
    if (cleared == true && mounted) {
      setState(() => _cart.clear());
      await _load();
    }
  }

  Future<void> _openOutboxScreen() async {
    final synced = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => OutboxScreen(checkout: _checkout, origin: _origin),
      ),
    );
    if (synced == true) {
      _syncOutbox();
      _load();
    }
  }

  void _snack(String message) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthProvider>().user;
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(_settings?.name ?? 'Kasir', style: const TextStyle(fontSize: 16)),
            if (user != null)
              Text(
                user.name,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                ),
              ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Katalog',
            icon: const Icon(Icons.menu_book_outlined),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => CatalogScreen(api: widget.api),
              ),
            ),
          ),
          IconButton(
            tooltip: 'Riwayat order',
            icon: const Icon(Icons.receipt_long_outlined),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => OrdersScreen(api: widget.api),
              ),
            ),
          ),
          Stack(
            alignment: Alignment.center,
            children: [
              IconButton(
                tooltip: 'Antrean checkout',
                icon: const Icon(Icons.outbox_outlined),
                onPressed: _openOutboxScreen,
              ),
              if (_openOutbox > 0)
                Positioned(
                  right: 6,
                  top: 6,
                  child: Badge(label: Text('$_openOutbox')),
                ),
            ],
          ),
          PopupMenuButton<String>(
            onSelected: (value) {
              if (value == 'logout') {
                context.read<AuthProvider>().logout();
              }
            },
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'logout', child: Text('Keluar')),
            ],
          ),
        ],
      ),
      body: _buildBody(theme),
      bottomNavigationBar: _cart.isEmpty ? null : _buildCartBar(theme),
    );
  }

  Widget _buildBody(ThemeData theme) {
    if (_busy) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              FilledButton(onPressed: _load, child: const Text('Coba lagi')),
            ],
          ),
        ),
      );
    }

    final filtered = _products.where((product) {
      final matchesCategory =
          _categoryId == null || product.categoryId == _categoryId;
      final matchesSearch = _search.isEmpty ||
          product.name.toLowerCase().contains(_search.toLowerCase());
      return matchesCategory && matchesSearch;
    }).toList();

    return Column(
      children: [
        if (_shift == null)
          MaterialBanner(
            backgroundColor: theme.colorScheme.errorContainer,
            content: const Text(
              'Shift belum dibuka. Buka shift di kasir web sebelum menerima pembayaran.',
            ),
            actions: [
              TextButton(onPressed: _load, child: const Text('Periksa lagi')),
            ],
          )
        else
          Container(
            width: double.infinity,
            color: theme.colorScheme.surfaceContainerHighest,
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              children: [
                Icon(Icons.schedule, size: 16, color: theme.colorScheme.primary),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    'Shift #${_shift!.id} • ${_shift!.transactions} transaksi',
                    style: theme.textTheme.bodySmall,
                  ),
                ),
                Text(
                  _money(_shift!.totalSales),
                  style: theme.textTheme.bodySmall?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
          child: TextField(
            decoration: const InputDecoration(
              hintText: 'Cari produk',
              prefixIcon: Icon(Icons.search),
              isDense: true,
              border: OutlineInputBorder(),
            ),
            onChanged: (value) => setState(() => _search = value.trim()),
          ),
        ),
        SizedBox(
          height: 44,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 12),
            children: [
              Padding(
                padding: const EdgeInsets.only(right: 8),
                child: ChoiceChip(
                  label: const Text('Semua'),
                  selected: _categoryId == null,
                  onSelected: (_) => setState(() => _categoryId = null),
                ),
              ),
              ..._categories.map(
                (category) => Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(category.name),
                    selected: _categoryId == category.id,
                    onSelected: (_) => setState(() => _categoryId = category.id),
                  ),
                ),
              ),
            ],
          ),
        ),
        Expanded(
          child: filtered.isEmpty
              ? const Center(child: Text('Tidak ada produk yang cocok.'))
              : GridView.builder(
                  padding: const EdgeInsets.all(12),
                  gridDelegate:
                      const SliverGridDelegateWithMaxCrossAxisExtent(
                        maxCrossAxisExtent: 220,
                        mainAxisExtent: 108,
                        crossAxisSpacing: 8,
                        mainAxisSpacing: 8,
                      ),
                  itemCount: filtered.length,
                  itemBuilder: (context, index) {
                    final product = filtered[index];
                    final soldOut = product.trackStock && product.stock <= 0;
                    return InkWell(
                      borderRadius: BorderRadius.circular(12),
                      onTap: soldOut ? null : () => _pickProduct(product),
                      child: Card(
                        margin: EdgeInsets.zero,
                        child: Padding(
                          padding: const EdgeInsets.all(10),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                product.name,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: theme.textTheme.titleSmall,
                              ),
                              const Spacer(),
                              Text(
                                soldOut ? 'Stok habis' : _money(product.price),
                                style: theme.textTheme.bodyMedium?.copyWith(
                                  fontWeight: FontWeight.w600,
                                  color: soldOut
                                      ? theme.colorScheme.error
                                      : theme.colorScheme.primary,
                                ),
                              ),
                              if (product.trackStock && !soldOut)
                                Text(
                                  'Stok ${product.stock}',
                                  style: theme.textTheme.bodySmall,
                                ),
                              if (product.hasVariants || product.hasModifiers)
                                Text(
                                  product.hasVariants
                                      ? 'Pilih varian'
                                      : 'Pilih tambahan',
                                  style: theme.textTheme.bodySmall?.copyWith(
                                    color: theme.colorScheme.onSurfaceVariant,
                                  ),
                                ),
                            ],
                          ),
                        ),
                      ),
                    );
                  },
                ),
        ),
      ],
    );
  }

  Widget _buildCartBar(ThemeData theme) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
        child: FilledButton(
          onPressed: _shift == null ? null : _openCart,
          style: FilledButton.styleFrom(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
          ),
          child: Row(
            children: [
              const Icon(Icons.shopping_cart_outlined),
              const SizedBox(width: 10),
              Text('$_cartCount item'),
              const Spacer(),
              Text(
                _money(_cartTotal),
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              const SizedBox(width: 6),
              const Icon(Icons.chevron_right),
            ],
          ),
        ),
      ),
    );
  }

  static String _money(double amount) =>
      NumberFormat.currency(locale: 'id_ID', symbol: 'Rp ', decimalDigits: 0)
          .format(amount);
}

class AddItemSheet extends StatefulWidget {
  const AddItemSheet({super.key, required this.product});

  final Product product;

  @override
  State<AddItemSheet> createState() => _AddItemSheetState();
}

class _AddItemSheetState extends State<AddItemSheet> {
  ProductVariant? _variant;
  final Map<int, Set<int>> _selected = {};
  int _quantity = 1;

  @override
  void initState() {
    super.initState();
    final variants = widget.product.variants;
    if (variants.isNotEmpty) _variant = variants.first;
    for (final modifier in widget.product.modifiers) {
      final defaults = modifier.options
          .where((option) => option.isDefault)
          .map((option) => option.id)
          .take(modifier.maxSelections)
          .toSet();
      _selected[modifier.id] = defaults;
    }
  }

  void _toggle(Modifier modifier, ModifierOption option) {
    final current = _selected[modifier.id] ?? <int>{};
    setState(() {
      if (current.contains(option.id)) {
        current.remove(option.id);
      } else {
        if (current.length >= modifier.maxSelections) {
          if (modifier.maxSelections == 1) {
            current.clear();
          } else {
            return;
          }
        }
        current.add(option.id);
      }
      _selected[modifier.id] = current;
    });
  }

  bool get _valid =>
      widget.product.modifiers.every(
        (modifier) =>
            (_selected[modifier.id]?.length ?? 0) >= modifier.minSelections,
      );

  @override
  Widget build(BuildContext context) {
    final product = widget.product;
    final modifiers = <SelectedModifier>[];
    for (final modifier in product.modifiers) {
      for (final option in modifier.options) {
        if (_selected[modifier.id]?.contains(option.id) ?? false) {
          modifiers.add(
            SelectedModifier(
              modifierId: modifier.id,
              modifierName: modifier.name,
              optionId: option.id,
              optionName: option.name,
              price: option.price,
            ),
          );
        }
      }
    }
    final unitPrice =
        (_variant?.price ?? product.price) +
        modifiers.fold<double>(0, (sum, item) => sum + item.price);

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.of(context).viewInsets.bottom + 16,
        ),
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(product.name, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 12),
              if (product.variants.isNotEmpty) ...[
                const Text('Varian'),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  children: product.variants
                      .map(
                        (variant) => ChoiceChip(
                          label: Text(
                            '${variant.name} • ${_CashierScreenState._money(variant.price)}',
                          ),
                          selected: _variant?.id == variant.id,
                          onSelected: (_) => setState(() => _variant = variant),
                        ),
                      )
                      .toList(),
                ),
                const SizedBox(height: 12),
              ],
              for (final modifier in product.modifiers) ...[
                Text(
                  modifier.isRequired
                      ? '${modifier.name} (wajib)'
                      : modifier.name,
                ),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  children: modifier.options
                      .map(
                        (option) => FilterChip(
                          label: Text(
                            option.price > 0
                                ? '${option.name} +${_CashierScreenState._money(option.price)}'
                                : option.name,
                          ),
                          selected:
                              _selected[modifier.id]?.contains(option.id) ??
                              false,
                          onSelected: (_) => _toggle(modifier, option),
                        ),
                      )
                      .toList(),
                ),
                const SizedBox(height: 12),
              ],
              Row(
                children: [
                  IconButton(
                    onPressed: _quantity > 1
                        ? () => setState(() => _quantity--)
                        : null,
                    icon: const Icon(Icons.remove_circle_outline),
                  ),
                  Text('$_quantity'),
                  IconButton(
                    onPressed: () => setState(() => _quantity++),
                    icon: const Icon(Icons.add_circle_outline),
                  ),
                  const Spacer(),
                  Text(
                    _CashierScreenState._money(unitPrice * _quantity),
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: _valid
                      ? () => Navigator.of(context).pop(
                          CartItem(
                            product: product,
                            variant: _variant,
                            quantity: _quantity,
                            modifiers: modifiers,
                          ),
                        )
                      : null,
                  child: const Text('Tambahkan'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
