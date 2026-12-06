import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:dio/dio.dart';
// ignore: deprecated_member_use
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../../models/customer.dart';
import '../../models/order.dart';
import '../../models/product.dart';
import '../../models/store_settings.dart';
import '../../providers/auth_provider.dart';
import '../../providers/theme_provider.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/checkout_service.dart';
import '../../services/offline_cache.dart';
import '../../services/thermal_printer_service.dart';
import '../../utils/money.dart';
import '../attendance/attendance_screen.dart';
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
  final ThermalPrinterService _printer = ThermalPrinterService();
  final TextEditingController _searchController = TextEditingController();

  StoreSettings? _settings;
  List<Category> _categories = [];
  List<Product> _products = [];
  List<Discount> _discounts = [];
  List<MobileCustomer> _customers = [];
  _ShiftView? _shift;
  int? _categoryId;
  String _search = '';
  bool _busy = true;
  bool _syncing = false;
  bool _isOffline = false;
  int _openOutbox = 0;
  int _attentionOutbox = 0;
  String? _error;
  final Map<String, CartItem> _cart = {};
  StreamSubscription<List<ConnectivityResult>>? _connectivitySub;

  String get _origin {
    final user = context.read<AuthProvider>().user;
    return user == null ? 'unknown' : '${user.storeId}:${user.id}';
  }

  double get _cartTotal =>
      _cart.values.fold<double>(0, (sum, item) => sum + item.subtotal);

  int get _cartCount =>
      _cart.values.fold<int>(0, (sum, item) => sum + item.quantity);

  int _cartQtyFor(int productId) => _cart.values
      .where((item) => item.product.id == productId)
      .fold<int>(0, (sum, item) => sum + item.quantity);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _connectivitySub = Connectivity().onConnectivityChanged.listen((results) {
      final hasNetwork = results.any((r) => r != ConnectivityResult.none);
      if (hasNetwork && mounted) {
        _syncOutbox();
      }
    });
    _load();
  }

  @override
  void dispose() {
    _connectivitySub?.cancel();
    _searchController.dispose();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _syncOutbox();
  }

  void _applyRawData({
    required List<Map<String, dynamic>> rawProducts,
    required List<Map<String, dynamic>> rawCategories,
    required Map<String, dynamic> rawSettings,
    required Map<String, dynamic>? rawShift,
    List<Map<String, dynamic>> rawDiscounts = const [],
    List<Map<String, dynamic>> rawCustomers = const [],
    required bool isOffline,
  }) {
    _products = rawProducts.map(Product.fromJson).toList();
    _categories = rawCategories.map(Category.fromJson).toList();
    _settings = StoreSettings.fromJson(rawSettings);
    _discounts = rawDiscounts.map(Discount.fromJson).toList();
    _customers = rawCustomers.map(MobileCustomer.fromJson).toList();
    _shift = rawShift != null
        ? _ShiftView(
            id: (rawShift['id'] as num).toInt(),
            totalSales: (rawShift['total_sales'] as num?)?.toDouble() ?? 0,
            transactions: (rawShift['total_transactions'] as num?)?.toInt() ?? 0,
          )
        : null;
    _isOffline = isOffline;
    _error = null;
  }

  Future<void> _refreshOutboxCounts() async {
    final entries = await _checkout.entries();
    if (!mounted) return;
    setState(() {
      _openOutbox = entries.where((e) => e.isOpen).length;
      _attentionOutbox = entries
          .where((e) => e.status == OutboxStatus.needsAttention)
          .length;
    });
  }

  Future<void> _load() async {
    setState(() {
      _busy = _products.isEmpty;
      _error = null;
    });
    final serverOrigin = widget.api.origin?.toString();
    final userScope = _origin;

    try {
      final responses = await Future.wait([
        _loadAllProductMaps(),
        widget.api.getCategories(),
        widget.api.getStoreSettings(),
        widget.api.getCurrentShift(),
      ]);
      final rawProducts = responses[0] as List<Map<String, dynamic>>;
      final categoriesResponse = responses[1] as Response;
      final settingsResponse = responses[2] as Response;
      final shiftResponse = responses[3] as Response;

      final extras = await Future.wait([
        _safeList(() => widget.api.getDiscounts()),
        _safeList(() => widget.api.getCustomers()),
      ]);
      final rawDiscounts = extras[0];
      final rawCustomers = extras[1];

      final rawCategories = (categoriesResponse.data as Map)['data'] is List
          ? ((categoriesResponse.data as Map)['data'] as List)
                .map((item) => Map<String, dynamic>.from(item as Map))
                .toList()
          : <Map<String, dynamic>>[];
      final rawSettings = Map<String, dynamic>.from(
        settingsResponse.data as Map,
      );
      final shiftRaw = ((shiftResponse.data as Map)['data'] as Map?)?['shift'];
      final rawShift = shiftRaw is Map
          ? Map<String, dynamic>.from(shiftRaw)
          : null;

      if (serverOrigin != null) {
        await OfflineCache.saveCatalog(
          serverOrigin: serverOrigin,
          userScope: userScope,
          products: rawProducts,
          categories: rawCategories,
          settings: rawSettings,
          shift: rawShift,
          discounts: rawDiscounts,
          customers: rawCustomers,
        );
      }

      if (!mounted) return;
      setState(() {
        _applyRawData(
          rawProducts: rawProducts,
          rawCategories: rawCategories,
          rawSettings: rawSettings,
          rawShift: rawShift,
          rawDiscounts: rawDiscounts,
          rawCustomers: rawCustomers,
          isOffline: false,
        );
      });
      await _syncOutbox();
    } on DioException catch (exception) {
      if (!mounted) return;
      if (exception.response?.statusCode == 401) {
        await context.read<AuthProvider>().expireSession();
        return;
      }

      if (_products.isNotEmpty && _settings != null) {
        setState(() => _isOffline = true);
        await _refreshOutboxCounts();
        return;
      }

      if (serverOrigin != null) {
        final cached = await OfflineCache.loadCatalog(
          serverOrigin: serverOrigin,
          userScope: userScope,
        );
        if (cached != null && mounted) {
          final rawProducts = (cached['products'] as List? ?? [])
              .whereType<Map>()
              .map((m) => Map<String, dynamic>.from(m))
              .toList();
          final rawCategories = (cached['categories'] as List? ?? [])
              .whereType<Map>()
              .map((m) => Map<String, dynamic>.from(m))
              .toList();
          final rawSettings = cached['settings'] is Map
              ? Map<String, dynamic>.from(cached['settings'] as Map)
              : null;
          final rawShift = cached['shift'] is Map
              ? Map<String, dynamic>.from(cached['shift'] as Map)
              : null;
          final rawDiscounts = (cached['discounts'] as List? ?? [])
              .whereType<Map>()
              .map((m) => Map<String, dynamic>.from(m))
              .toList();
          final rawCustomers = (cached['customers'] as List? ?? [])
              .whereType<Map>()
              .map((m) => Map<String, dynamic>.from(m))
              .toList();

          if (rawSettings != null) {
            setState(() {
              _applyRawData(
                rawProducts: rawProducts,
                rawCategories: rawCategories,
                rawSettings: rawSettings,
                rawShift: rawShift,
                rawDiscounts: rawDiscounts,
                rawCustomers: rawCustomers,
                isOffline: true,
              );
            });
            await _refreshOutboxCounts();
            return;
          }
        }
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

  Future<List<Map<String, dynamic>>> _safeList(
    Future<Response> Function() request,
  ) async {
    try {
      final response = await request();
      final data = (response.data as Map)['data'];
      if (data is List) {
        return data
            .whereType<Map>()
            .map((m) => Map<String, dynamic>.from(m))
            .toList();
      }
    } catch (_) {}
    return const [];
  }

  Future<List<Map<String, dynamic>>> _loadAllProductMaps() async {
    final products = <Map<String, dynamic>>[];
    var page = 1;
    var lastPage = 1;
    do {
      final response = await widget.api.getProducts(page: page);
      final catalog = response.data as Map;
      products.addAll(
        (catalog['data'] as List).map(
          (item) => Map<String, dynamic>.from(item as Map),
        ),
      );
      lastPage = (catalog['meta']?['last_page'] as num?)?.toInt() ?? 1;
      page++;
    } while (page <= lastPage && page <= 10);
    return products;
  }

  Future<void> _syncOutbox() async {
    if (_syncing || _settings == null) {
      await _refreshOutboxCounts();
      return;
    }
    setState(() => _syncing = true);
    try {
      final report = await _checkout.sync(_origin);
      await _refreshOutboxCounts();
      if (!mounted) return;
      if (report.authRequired) {
        await context.read<AuthProvider>().expireSession();
        return;
      }
      if (!report.offline && _isOffline) {
        setState(() => _isOffline = false);
      }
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
        discounts: _discounts,
        customers: _customers,
        onCustomerCreated: (customer) =>
            setState(() => _customers = [customer, ..._customers]),
        printer: _printer,
      ),
    );
    if (cleared == true && mounted) {
      setState(() => _cart.clear());
      await _load();
    }
  }

  Future<void> _onSearchSubmitted(String raw) async {
    final q = raw.trim().toLowerCase();
    if (q.isEmpty) return;
    final exact = _products.where(
      (p) =>
          (p.barcode ?? '').toLowerCase() == q ||
          (p.sku ?? '').toLowerCase() == q,
    );
    Product? target;
    if (exact.isNotEmpty) {
      target = exact.first;
    } else {
      final filtered = _products.where((product) {
        final matchesCategory =
            _categoryId == null || product.categoryId == _categoryId;
        return matchesCategory &&
            (product.name.toLowerCase().contains(q) ||
                (product.sku ?? '').toLowerCase().contains(q) ||
                (product.barcode ?? '').toLowerCase().contains(q));
      }).toList();
      if (filtered.length == 1) target = filtered.first;
    }
    if (target == null) {
      _snack('Produk atau barcode tidak ditemukan.');
      return;
    }
    await _pickProduct(target);
    if (mounted) {
      _searchController.clear();
      setState(() => _search = '');
    }
  }

  Future<void> _openShiftDialog() async {
    final cashCtrl = TextEditingController(text: '0');
    final notesCtrl = TextEditingController();
    String? error;
    var saving = false;

    final opened = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) {
          return AlertDialog(
            title: const Text('Buka shift kasir'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextField(
                    controller: cashCtrl,
                    keyboardType: TextInputType.number,
                    autofocus: true,
                    decoration: const InputDecoration(
                      labelText: 'Modal awal kas',
                      prefixText: 'Rp ',
                      border: OutlineInputBorder(),
                    ),
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 6,
                    children: [
                      for (final preset in [0, 100000, 200000, 500000])
                        ActionChip(
                          label: Text(formatMoney(preset)),
                          onPressed: () => cashCtrl.text = '$preset',
                        ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: notesCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Catatan (opsional)',
                      border: OutlineInputBorder(),
                    ),
                  ),
                  if (error != null) ...[
                    const SizedBox(height: 8),
                    Text(
                      error!,
                      style: TextStyle(color: Theme.of(ctx).colorScheme.error),
                    ),
                  ],
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: saving ? null : () => Navigator.of(ctx).pop(false),
                child: const Text('Batal'),
              ),
              FilledButton(
                onPressed: saving
                    ? null
                    : () async {
                        final amount =
                            double.tryParse(
                              cashCtrl.text.replaceAll(RegExp(r'[^0-9]'), ''),
                            ) ??
                            0;
                        setDialogState(() {
                          saving = true;
                          error = null;
                        });
                        try {
                          await widget.api.openShift(
                            amount,
                            notes: notesCtrl.text.trim().isEmpty
                                ? null
                                : notesCtrl.text.trim(),
                          );
                          if (ctx.mounted) Navigator.of(ctx).pop(true);
                        } on DioException catch (e) {
                          final msg = e.response?.data is Map
                              ? (e.response!.data as Map)['message'] as String?
                              : null;
                          setDialogState(() {
                            saving = false;
                            error = msg ?? 'Gagal membuka shift.';
                          });
                        } catch (_) {
                          setDialogState(() {
                            saving = false;
                            error = 'Gagal membuka shift.';
                          });
                        }
                      },
                child: const Text('Buka shift'),
              ),
            ],
          );
        },
      ),
    );
    cashCtrl.dispose();
    notesCtrl.dispose();

    if (opened == true && mounted) {
      _snack('Shift kasir dibuka.');
      await _load();
    }
  }

  Future<void> _closeShiftSheet() async {
    final closed = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _CloseShiftSheet(api: widget.api),
    );
    if (closed != null && mounted) {
      final diff = (closed['cash_difference'] as num?)?.toDouble() ?? 0;
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Shift ditutup'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Total penjualan: ${formatMoney((closed['total_sales'] as num?) ?? 0)}'),
              Text('Kas diharapkan: ${formatMoney((closed['expected_cash'] as num?) ?? 0)}'),
              Text('Kas aktual: ${formatMoney((closed['closing_cash'] as num?) ?? 0)}'),
              Text(
                'Selisih: ${diff < 0 ? '-' : ''}${formatMoney(diff.abs())}',
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: const Text('Selesai'),
            ),
          ],
        ),
      );
      if (mounted) await _load();
    }
  }

  Future<void> _showCashLogDialog() async {
    final amountCtrl = TextEditingController();
    final reasonCtrl = TextEditingController();
    var type = 'cash_out';
    var saving = false;
    String? error;

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) {
          return AlertDialog(
            title: const Text('Kas Masuk / Keluar'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(value: 'cash_in', label: Text('Kas masuk')),
                      ButtonSegment(value: 'cash_out', label: Text('Kas keluar')),
                    ],
                    selected: {type},
                    onSelectionChanged: saving
                        ? null
                        : (v) => setDialogState(() => type = v.first),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: amountCtrl,
                    keyboardType: TextInputType.number,
                    autofocus: true,
                    decoration: const InputDecoration(
                      labelText: 'Nominal (Rp)',
                      prefixText: 'Rp ',
                      border: OutlineInputBorder(),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: reasonCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Alasan (wajib)',
                      border: OutlineInputBorder(),
                    ),
                  ),
                  if (error != null) ...[
                    const SizedBox(height: 8),
                    Text(
                      error!,
                      style: TextStyle(color: Theme.of(ctx).colorScheme.error),
                    ),
                  ],
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: saving ? null : () => Navigator.of(ctx).pop(false),
                child: const Text('Batal'),
              ),
              FilledButton(
                onPressed: saving
                    ? null
                    : () async {
                        final amount = double.tryParse(
                              amountCtrl.text.replaceAll(RegExp(r'[^0-9.]'), ''),
                            ) ??
                            0;
                        final reason = reasonCtrl.text.trim();
                        if (amount <= 0 || reason.isEmpty) {
                          setDialogState(
                            () => error = 'Nominal > 0 dan alasan wajib diisi.',
                          );
                          return;
                        }
                        setDialogState(() {
                          saving = true;
                          error = null;
                        });
                        try {
                          await widget.api.addCashLog(
                            type: type,
                            amount: amount,
                            reason: reason,
                          );
                          if (ctx.mounted) Navigator.of(ctx).pop(true);
                        } on DioException catch (e) {
                          final msg = e.response?.data is Map
                              ? (e.response!.data as Map)['message'] as String?
                              : null;
                          setDialogState(() {
                            saving = false;
                            error = msg ?? 'Gagal mencatat kas.';
                          });
                        } catch (_) {
                          setDialogState(() {
                            saving = false;
                            error = 'Gagal mencatat kas.';
                          });
                        }
                      },
                child: const Text('Simpan'),
              ),
            ],
          );
        },
      ),
    );
    amountCtrl.dispose();
    reasonCtrl.dispose();

    if (saved == true && mounted) {
      _snack('Catatan kas berhasil disimpan.');
    }
  }

  Future<void> _openPrinterSetupDialog() async {
    await showDialog<void>(
      context: context,
      builder: (_) => _PrinterSetupDialog(printer: _printer),
    );
  }

  Future<void> _openOutboxScreen() async {
    final synced = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => OutboxScreen(checkout: _checkout, origin: _origin),
      ),
    );
    await _refreshOutboxCounts();
    if (synced == true && mounted) {
      await _syncOutbox();
      await _load();
    }
  }

  void _snack(String message) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthProvider>().user;
    final themeProvider = context.watch<ThemeProvider>();
    final theme = Theme.of(context);
    final isWide = MediaQuery.sizeOf(context).width >= 720;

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
            tooltip: 'Absensi Staf',
            icon: const Icon(Icons.badge_outlined),
            onPressed: () => Navigator.of(context).push(
              MaterialPageRoute(
                builder: (_) => AttendanceScreen(api: widget.api),
              ),
            ),
          ),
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
                builder: (_) => OrdersScreen(
                  api: widget.api,
                  settings: _settings,
                  printer: _printer,
                ),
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
              if (_openOutbox + _attentionOutbox > 0)
                Positioned(
                  right: 6,
                  top: 6,
                  child: Badge(
                    backgroundColor: _attentionOutbox > 0
                        ? theme.colorScheme.error
                        : null,
                    label: Text('${_openOutbox + _attentionOutbox}'),
                  ),
                ),
            ],
          ),
          PopupMenuButton<String>(
            onSelected: (value) {
              if (value == 'printer') {
                _openPrinterSetupDialog();
              } else if (value == 'theme') {
                themeProvider.setThemeMode(
                  themeProvider.isDarkMode ? ThemeMode.light : ThemeMode.dark,
                );
              } else if (value == 'logout') {
                context.read<AuthProvider>().logout();
              }
            },
            itemBuilder: (_) => [
              const PopupMenuItem(
                value: 'printer',
                child: Row(
                  children: [
                    Icon(Icons.print_outlined, size: 18),
                    SizedBox(width: 10),
                    Text('Printer struk'),
                  ],
                ),
              ),
              PopupMenuItem(
                value: 'theme',
                child: Row(
                  children: [
                    Icon(
                      themeProvider.isDarkMode
                          ? Icons.light_mode_outlined
                          : Icons.dark_mode_outlined,
                      size: 18,
                    ),
                    const SizedBox(width: 10),
                    Text(
                      themeProvider.isDarkMode ? 'Mode terang' : 'Mode gelap',
                    ),
                  ],
                ),
              ),
              const PopupMenuDivider(),
              const PopupMenuItem(value: 'logout', child: Text('Keluar')),
            ],
          ),
        ],
      ),
      body: SafeArea(
        child: LayoutBuilder(
          builder: (context, constraints) {
            final split = constraints.maxWidth >= 720;
            final catalogPane = _buildBody(theme);
            if (!split || _busy || _error != null) {
              return catalogPane;
            }
            return Row(
              children: [
                Expanded(child: catalogPane),
                const VerticalDivider(width: 1),
                SizedBox(
                  width: 360,
                  child: _buildEmbeddedCartPane(theme),
                ),
              ],
            );
          },
        ),
      ),
      bottomNavigationBar: isWide || _cart.isEmpty ? null : _buildCartBar(theme),
    );
  }

  Widget _buildEmbeddedCartPane(ThemeData theme) {
    if (_cart.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                Icons.shopping_cart_outlined,
                size: 40,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(height: 12),
              Text('Keranjang kosong', style: theme.textTheme.titleMedium),
              const SizedBox(height: 6),
              Text(
                'Ketuk produk di sebelah kiri untuk mulai mencatat transaksi.',
                textAlign: TextAlign.center,
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
        ),
      );
    }
    return CartSheet(
      api: widget.api,
      checkout: _checkout,
      items: _cart.values.toList(),
      settings: _settings,
      shiftOpen: _shift != null,
      origin: _origin,
      embedded: true,
      discounts: _discounts,
      customers: _customers,
      onCustomerCreated: (customer) =>
          setState(() => _customers = [customer, ..._customers]),
      printer: _printer,
      onCartChanged: (items) {
        setState(() {
          _cart
            ..clear()
            ..addEntries(items.map((item) => MapEntry(item.uniqueKey, item)));
        });
      },
      onCheckoutCompleted: () async {
        setState(() => _cart.clear());
        await _load();
      },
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
      final q = _search.toLowerCase();
      final matchesSearch = q.isEmpty ||
          product.name.toLowerCase().contains(q) ||
          (product.sku ?? '').toLowerCase().contains(q) ||
          (product.barcode ?? '').toLowerCase().contains(q);
      return matchesCategory && matchesSearch;
    }).toList();

    return Column(
      children: [
        if (_isOffline)
          MaterialBanner(
            backgroundColor: theme.colorScheme.surfaceContainerHighest,
            content: const Text(
              'Mode offline aktif. Transaksi baru disimpan ke antrean lokal dan otomatis dikirim saat terhubung.',
            ),
            actions: [
              TextButton(onPressed: _load, child: const Text('Sinkronkan')),
            ],
          ),
        if (_shift == null)
          MaterialBanner(
            backgroundColor: theme.colorScheme.errorContainer,
            content: const Text(
              'Shift belum dibuka. Buka shift untuk mulai menerima pembayaran.',
            ),
            actions: [
              FilledButton(
                onPressed: _isOffline ? null : _openShiftDialog,
                child: const Text('Buka shift'),
              ),
              TextButton(onPressed: _load, child: const Text('Periksa lagi')),
            ],
          )
        else
          Container(
            width: double.infinity,
            color: theme.colorScheme.surfaceContainerHighest,
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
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
                  formatMoney(_shift!.totalSales),
                  style: theme.textTheme.bodySmall?.copyWith(
                    fontWeight: FontWeight.w600,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
                const SizedBox(width: 4),
                TextButton(
                  onPressed: _isOffline ? null : _showCashLogDialog,
                  style: TextButton.styleFrom(
                    visualDensity: VisualDensity.compact,
                    padding: const EdgeInsets.symmetric(horizontal: 6),
                  ),
                  child: const Text('Kas +/-'),
                ),
                TextButton(
                  onPressed: _isOffline ? null : _closeShiftSheet,
                  style: TextButton.styleFrom(
                    visualDensity: VisualDensity.compact,
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                  ),
                  child: const Text('Tutup'),
                ),
              ],
            ),
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
          child: TextField(
            controller: _searchController,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              hintText: 'Cari produk atau scan barcode / SKU',
              prefixIcon: const Icon(Icons.search),
              suffixIcon: _search.isNotEmpty
                  ? IconButton(
                      tooltip: 'Bersihkan',
                      icon: const Icon(Icons.clear),
                      onPressed: () {
                        _searchController.clear();
                        setState(() => _search = '');
                      },
                    )
                  : const Icon(Icons.qr_code_scanner, size: 20),
              isDense: true,
              border: const OutlineInputBorder(),
            ),
            onChanged: (value) => setState(() => _search = value.trim()),
            onSubmitted: _onSearchSubmitted,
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
          child: RefreshIndicator(
            onRefresh: _load,
            child: filtered.isEmpty
                ? ListView(
                    children: const [
                      SizedBox(height: 140),
                      Center(child: Text('Tidak ada produk yang cocok.')),
                    ],
                  )
                : GridView.builder(
                    padding: const EdgeInsets.all(12),
                    gridDelegate:
                        const SliverGridDelegateWithMaxCrossAxisExtent(
                          maxCrossAxisExtent: 220,
                          mainAxisExtent: 132,
                          crossAxisSpacing: 8,
                          mainAxisSpacing: 8,
                        ),
                    itemCount: filtered.length,
                    itemBuilder: (context, index) {
                      final product = filtered[index];
                      final soldOut = product.trackStock && product.stock <= 0;
                      final qtyInCart = _cartQtyFor(product.id);
                      return InkWell(
                        borderRadius: BorderRadius.circular(14),
                        onTap: soldOut ? null : () => _pickProduct(product),
                        child: Card(
                          margin: EdgeInsets.zero,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(14),
                            side: BorderSide(
                              color: qtyInCart > 0
                                  ? theme.colorScheme.primary
                                  : theme.colorScheme.outline,
                              width: qtyInCart > 0 ? 1.5 : 1,
                            ),
                          ),
                          child: Padding(
                            padding: const EdgeInsets.all(10),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Expanded(
                                      child: Text(
                                        product.name,
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                        style: theme.textTheme.titleSmall,
                                      ),
                                    ),
                                    if (qtyInCart > 0) ...[
                                      const SizedBox(width: 6),
                                      Container(
                                        padding: const EdgeInsets.symmetric(
                                          horizontal: 7,
                                          vertical: 2,
                                        ),
                                        decoration: BoxDecoration(
                                          color: theme.colorScheme.primary,
                                          borderRadius:
                                              BorderRadius.circular(999),
                                        ),
                                        child: Text(
                                          '$qtyInCart',
                                          style: TextStyle(
                                            fontSize: 11,
                                            fontWeight: FontWeight.w600,
                                            color: theme.colorScheme.onPrimary,
                                            fontFeatures: const [
                                              FontFeature.tabularFigures(),
                                            ],
                                          ),
                                        ),
                                      ),
                                    ],
                                  ],
                                ),
                                const Spacer(),
                                Text(
                                  soldOut
                                      ? 'Stok habis'
                                      : formatMoney(product.price),
                                  style: theme.textTheme.bodyMedium?.copyWith(
                                    fontWeight: FontWeight.w600,
                                    fontFeatures: const [
                                      FontFeature.tabularFigures(),
                                    ],
                                    color: soldOut
                                        ? theme.colorScheme.error
                                        : theme.colorScheme.primary,
                                  ),
                                ),
                                if (product.trackStock && !soldOut)
                                  Text(
                                    'Stok ${product.stock}',
                                    style: theme.textTheme.bodySmall?.copyWith(
                                      fontFeatures: const [
                                        FontFeature.tabularFigures(),
                                      ],
                                    ),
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
                formatMoney(_cartTotal),
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  fontFeatures: [FontFeature.tabularFigures()],
                ),
              ),
              const SizedBox(width: 6),
              const Icon(Icons.chevron_right),
            ],
          ),
        ),
      ),
    );
  }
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
                            '${variant.name} • ${formatMoney(variant.price)}',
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
                                ? '${option.name} +${formatMoney(option.price)}'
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
                    formatMoney(unitPrice * _quantity),
                    style: const TextStyle(
                      fontWeight: FontWeight.w700,
                      fontFeatures: [FontFeature.tabularFigures()],
                    ),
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

class _CloseShiftSheet extends StatefulWidget {
  const _CloseShiftSheet({required this.api});

  final ApiService api;

  @override
  State<_CloseShiftSheet> createState() => _CloseShiftSheetState();
}

class _CloseShiftSheetState extends State<_CloseShiftSheet> {
  final _cashCtrl = TextEditingController();
  final _notesCtrl = TextEditingController();
  Map<String, dynamic>? _summary;
  bool _loading = true;
  bool _submitting = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadSummary();
  }

  @override
  void dispose() {
    _cashCtrl.dispose();
    _notesCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadSummary() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await widget.api.getShiftSummary();
      final data = (response.data as Map)['data'];
      if (!mounted) return;
      if (data is Map) {
        final map = Map<String, dynamic>.from(data);
        final isBlind = map['blind_close'] == true || map['expected_cash'] == null;
        final expected = (map['expected_cash'] as num?)?.toDouble() ?? 0;
        setState(() {
          _summary = map;
          if (!isBlind && _cashCtrl.text.isEmpty) {
            _cashCtrl.text = expected.toStringAsFixed(0);
          }
        });
      } else {
        setState(() => _error = 'Tidak ada shift aktif.');
      }
    } catch (_) {
      if (mounted) setState(() => _error = 'Ringkasan shift gagal dimuat.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _submit() async {
    final closing =
        double.tryParse(_cashCtrl.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;
    setState(() {
      _submitting = true;
      _error = null;
    });
    try {
      final response = await widget.api.closeShift(
        closing,
        notes: _notesCtrl.text.trim().isEmpty ? null : _notesCtrl.text.trim(),
      );
      final data = Map<String, dynamic>.from(
        (response.data as Map)['data'] as Map,
      );
      if (mounted) Navigator.of(context).pop(data);
    } on DioException catch (e) {
      final msg = e.response?.data is Map
          ? (e.response!.data as Map)['message'] as String?
          : null;
      if (mounted) {
        setState(() {
          _submitting = false;
          _error = msg ?? 'Gagal menutup shift.';
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _submitting = false;
          _error = 'Gagal menutup shift.';
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final summary = _summary;
    final isBlind = summary?['blind_close'] == true || summary?['expected_cash'] == null;
    final expected = (summary?['expected_cash'] as num?)?.toDouble() ?? 0;
    final entered =
        double.tryParse(_cashCtrl.text.replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;
    final diff = entered - expected;

    return SafeArea(
      child: Padding(
        padding: EdgeInsets.only(
          left: 16,
          right: 16,
          top: 16,
          bottom: MediaQuery.of(context).viewInsets.bottom + 16,
        ),
        child: _loading
            ? const SizedBox(
                height: 180,
                child: Center(child: CircularProgressIndicator()),
              )
            : _error != null && summary == null
            ? Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(_error!),
                  const SizedBox(height: 8),
                  FilledButton(
                    onPressed: _loadSummary,
                    child: const Text('Coba lagi'),
                  ),
                ],
              )
            : SingleChildScrollView(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('Tutup shift', style: theme.textTheme.titleLarge),
                    const SizedBox(height: 10),
                    if (isBlind)
                      Container(
                        width: double.infinity,
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: theme.colorScheme.surfaceContainerHighest,
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Text(
                          'Mode Blind Shift Close aktif — hitung fisik uang di laci tanpa melihat target kas (${summary?['total_transactions'] ?? 0} transaksi).',
                          style: theme.textTheme.bodySmall,
                        ),
                      )
                    else ...[
                      _row('Modal awal', (summary?['opening_cash'] as num?) ?? 0),
                      _row('Penjualan tunai', (summary?['cash_sales'] as num?) ?? 0),
                      _row('Non-tunai', (summary?['non_cash_sales'] as num?) ?? 0),
                      _row('Kas masuk', (summary?['cash_in'] as num?) ?? 0),
                      _row('Kas keluar', (summary?['cash_out'] as num?) ?? 0),
                      const Divider(),
                      _row('Kas diharapkan', expected, bold: true),
                    ],
                    const SizedBox(height: 12),
                    TextField(
                      controller: _cashCtrl,
                      keyboardType: TextInputType.number,
                      decoration: const InputDecoration(
                        labelText: 'Kas aktual di laci',
                        prefixText: 'Rp ',
                        border: OutlineInputBorder(),
                      ),
                      onChanged: (_) => setState(() {}),
                    ),
                    if (!isBlind) ...[
                      const SizedBox(height: 6),
                      Text(
                        'Selisih: ${diff < 0 ? '-' : '+'}${formatMoney(diff.abs())}',
                        style: theme.textTheme.bodySmall?.copyWith(
                          fontWeight: FontWeight.w600,
                          color: diff.abs() < 1
                              ? theme.colorScheme.primary
                              : theme.colorScheme.error,
                        ),
                      ),
                    ],
                    const SizedBox(height: 10),
                    TextField(
                      controller: _notesCtrl,
                      decoration: const InputDecoration(
                        labelText: 'Catatan penutupan (opsional)',
                        border: OutlineInputBorder(),
                      ),
                    ),
                    if (_error != null) ...[
                      const SizedBox(height: 8),
                      Text(
                        _error!,
                        style: TextStyle(color: theme.colorScheme.error),
                      ),
                    ],
                    const SizedBox(height: 14),
                    SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: _submitting ? null : _submit,
                        child: Text(
                          _submitting ? 'Menutup…' : 'Konfirmasi tutup shift',
                        ),
                      ),
                    ),
                  ],
                ),
              ),
      ),
    );
  }

  Widget _row(String label, num amount, {bool bold = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        children: [
          Expanded(
            child: Text(
              label,
              style: bold ? const TextStyle(fontWeight: FontWeight.w700) : null,
            ),
          ),
          Text(
            formatMoney(amount),
            style: TextStyle(
              fontWeight: bold ? FontWeight.w700 : null,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}

class _PrinterSetupDialog extends StatefulWidget {
  const _PrinterSetupDialog({required this.printer});

  final ThermalPrinterService printer;

  @override
  State<_PrinterSetupDialog> createState() => _PrinterSetupDialogState();
}

class _PrinterSetupDialogState extends State<_PrinterSetupDialog> {
  List<PairedPrinter> _devices = [];
  PairedPrinter? _saved;
  bool _loading = true;
  bool _busy = false;
  String? _status;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _status = null;
    });
    try {
      final saved = await widget.printer.getPreferredPrinter();
      final devices = await widget.printer.scanDevices();
      if (mounted) {
        setState(() {
          _saved = saved;
          _devices = devices;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _status = 'Gagal memindai Bluetooth: $e');
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _connectAndSave(PairedPrinter device) async {
    setState(() {
      _busy = true;
      _status = 'Menghubungkan ke ${device.name}…';
    });
    try {
      final ok = await widget.printer.connect(device.address, name: device.name);
      if (mounted) {
        setState(() {
          _saved = ok ? device : _saved;
          _status = ok
              ? 'Terhubung ke ${device.name}.'
              : 'Gagal terhubung ke ${device.name}.';
        });
      }
    } catch (e) {
      if (mounted) setState(() => _status = 'Koneksi gagal: $e');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _testPrint() async {
    setState(() {
      _busy = true;
      _status = 'Mencetak tes…';
    });
    try {
      await widget.printer.printReceipt(
        'WePOS Printer Test\n--------------------------------\nKoneksi Bluetooth OK!\nTerima kasih.\n',
      );
      if (mounted) setState(() => _status = 'Tes cetak terkirim.');
    } catch (e) {
      if (mounted) {
        setState(
          () => _status = e.toString().replaceFirst('Bad state: ', ''),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Printer struk Bluetooth'),
      content: SizedBox(
        width: 340,
        child: _loading
            ? const SizedBox(
                height: 120,
                child: Center(child: CircularProgressIndicator()),
              )
            : Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (_saved != null)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Text(
                        'Printer aktif: ${_saved!.name} (${_saved!.address})',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ),
                  if (_devices.isEmpty)
                    const Text(
                      'Tidak ada perangkat Bluetooth terpasang. Pasangkan printer di pengaturan Android lalu pindai ulang.',
                    )
                  else
                    ConstrainedBox(
                      constraints: const BoxConstraints(maxHeight: 220),
                      child: ListView.builder(
                        shrinkWrap: true,
                        itemCount: _devices.length,
                        itemBuilder: (_, index) {
                          final device = _devices[index];
                          final selected = _saved?.address == device.address;
                          return ListTile(
                            dense: true,
                            contentPadding: EdgeInsets.zero,
                            title: Text(device.name),
                            subtitle: Text(device.address),
                            trailing: selected
                                ? const Icon(Icons.check_circle)
                                : const Icon(Icons.bluetooth),
                            onTap: _busy ? null : () => _connectAndSave(device),
                          );
                        },
                      ),
                    ),
                  if (_status != null) ...[
                    const SizedBox(height: 8),
                    Text(_status!, style: Theme.of(context).textTheme.bodySmall),
                  ],
                ],
              ),
      ),
      actions: [
        TextButton(
          onPressed: _busy ? null : _load,
          child: const Text('Pindai ulang'),
        ),
        if (_saved != null)
          TextButton(
            onPressed: _busy ? null : _testPrint,
            child: const Text('Tes cetak'),
          ),
        TextButton(
          onPressed: () => Navigator.of(context).pop(),
          child: const Text('Tutup'),
        ),
      ],
    );
  }
}
