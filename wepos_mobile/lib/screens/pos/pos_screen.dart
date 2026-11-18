import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../config/theme.dart';
import '../../utils/theme_helper.dart';
import '../../providers/pos_provider.dart';
import '../../providers/auth_provider.dart';
import '../../providers/shift_provider.dart';
import '../../providers/theme_provider.dart';
import '../../services/sync_service.dart';
import '../../services/print_service.dart';
import '../../models/product.dart';
import '../../models/order.dart';
import '../../models/shift.dart';

class PosScreen extends StatefulWidget {
  const PosScreen({super.key});

  @override
  State<PosScreen> createState() => _PosScreenState();
}

class _PosScreenState extends State<PosScreen> {
  String _searchQuery = '';
  final TextEditingController _searchController = TextEditingController();
  bool _isOnline = false;
  StreamSubscription? _connectivitySubscription;

  // Cart options
  String _orderType = 'dine_in';
  String _paymentMethod = 'cash';
  final TextEditingController _paidController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _loadData();
    _setupConnectivity();
    PrintService().init();
  }

  void _setupConnectivity() {
    _isOnline = SyncService().isOnline;
    _connectivitySubscription = SyncService().onlineStatus.listen((online) {
      if (mounted) setState(() => _isOnline = online);
    });
    SyncService().checkConnectivity().then((online) {
      if (mounted) setState(() => _isOnline = online);
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    _paidController.dispose();
    _connectivitySubscription?.cancel();
    super.dispose();
  }

  Future<void> _loadData() async {
    final posProvider = context.read<PosProvider>();
    final shiftProvider = context.read<ShiftProvider>();
    await shiftProvider.loadCurrentShift();
    await posProvider.loadStoreSettings();
    await posProvider.loadCategories();
    await posProvider.loadProducts();
    await posProvider.loadDiscounts();
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final pos = context.watch<PosProvider>();
    final shift = context.watch<ShiftProvider>();
    final screenWidth = MediaQuery.of(context).size.width;
    final isWide = screenWidth > 800; // Tablet/landscape mode

    return Scaffold(
      backgroundColor: context.theme.background,
      body: SafeArea(
        child: shift.isLoading
            ? const Center(child: CircularProgressIndicator())
            : !shift.hasActiveShift
            ? _buildShiftGate(shift)
            : isWide
            ? _buildWideLayout(auth, pos, shift)
            : _buildNarrowLayout(auth, pos, shift),
      ),
    );
  }

  Widget _buildShiftGate(ShiftProvider shift) {
    final openingCashController = TextEditingController();

    return Center(
      child: Container(
        width: 400,
        padding: EdgeInsets.all(32),
        decoration: BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.circular(20),
          boxShadow: [
            BoxShadow(color: Colors.black.withOpacity(0.3), blurRadius: 20),
          ],
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 80,
              height: 80,
              decoration: BoxDecoration(
                gradient: AppTheme.primaryGradient,
                shape: BoxShape.circle,
              ),
              child: Icon(Icons.store, color: Colors.white, size: 40),
            ),
            SizedBox(height: 20),
            Text(
              'Buka Shift',
              style: TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
            ),
            SizedBox(height: 8),
            Text(
              'Masukkan modal awal kasir untuk memulai shift',
              textAlign: TextAlign.center,
              style: TextStyle(color: context.theme.textMuted),
            ),
            SizedBox(height: 24),
            TextField(
              controller: openingCashController,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(
                labelText: 'Modal Awal (Rp)',
                prefixText: 'Rp ',
                filled: true,
                fillColor: context.theme.cardAlt,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(12),
                  borderSide: BorderSide.none,
                ),
              ),
              style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
            ),
            SizedBox(height: 8),
            // Quick amounts
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [100000, 200000, 300000, 500000].map((amt) {
                return GestureDetector(
                  onTap: () => openingCashController.text = amt.toString(),
                  child: Container(
                    padding: EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: 8,
                    ),
                    decoration: BoxDecoration(
                      color: AppTheme.bgDark,
                      borderRadius: BorderRadius.circular(8),
                      border: Border.all(color: context.theme.cardAlt),
                    ),
                    child: Text('${amt ~/ 1000}rb'),
                  ),
                );
              }).toList(),
            ),
            SizedBox(height: 24),
            SizedBox(
              width: double.infinity,
              height: 50,
              child: ElevatedButton(
                onPressed: shift.isLoading
                    ? null
                    : () async {
                        final opening =
                            double.tryParse(openingCashController.text) ?? 0;
                        if (opening >= 0) {
                          final success = await shift.openShift(opening);
                          if (!success && mounted) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                content: Text(
                                  shift.error ?? 'Gagal membuka shift',
                                ),
                              ),
                            );
                          }
                        }
                      },
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppTheme.success,
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
                child: shift.isLoading
                    ? SizedBox(
                        width: 20,
                        height: 20,
                        child: CircularProgressIndicator(
                          strokeWidth: 2,
                          color: Colors.white,
                        ),
                      )
                    : Text(
                        'Buka Shift',
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  // Wide layout (tablet/landscape) - like web
  Widget _buildWideLayout(
    AuthProvider auth,
    PosProvider pos,
    ShiftProvider shift,
  ) {
    return Row(
      children: [
        // Left: Products
        Expanded(
          flex: 3,
          child: Column(
            children: [
              _buildHeader(auth, shift),
              _buildCategoryBar(pos),
              Expanded(child: _buildProductsGrid(pos)),
            ],
          ),
        ),
        // Right: Cart Panel
        Container(
          width: 360,
          decoration: BoxDecoration(
            color: context.theme.card,
            border: Border(left: BorderSide(color: context.theme.cardAlt)),
          ),
          child: _buildCartPanel(pos),
        ),
      ],
    );
  }

  // Narrow layout (phone portrait)
  Widget _buildNarrowLayout(
    AuthProvider auth,
    PosProvider pos,
    ShiftProvider shift,
  ) {
    return Stack(
      children: [
        Column(
          children: [
            _buildHeader(auth, shift),
            _buildCategoryBar(pos),
            Expanded(child: _buildProductsGrid(pos)),
          ],
        ),
        // Bottom cart button
        if (pos.cartItemCount > 0)
          Positioned(
            bottom: 16,
            left: 16,
            right: 16,
            child: _buildCartButton(pos),
          ),
      ],
    );
  }

  Widget _buildHeader(AuthProvider auth, ShiftProvider shift) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      color: context.theme.card,
      child: Row(
        children: [
          // Logo
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              gradient: AppTheme.primaryGradient,
              borderRadius: BorderRadius.circular(10),
            ),
            child: const Center(
              child: Text(
                'W',
                style: TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.bold,
                  fontSize: 18,
                ),
              ),
            ),
          ),
          SizedBox(width: 12),
          // Title
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'WePOS Kasir',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
              ),
              Text(
                auth.user?.name ?? '',
                style: TextStyle(fontSize: 12, color: context.theme.textMuted),
              ),
            ],
          ),
          SizedBox(width: 16),

          // Shift info badge
          if (shift.hasActiveShift && shift.currentShift != null)
            GestureDetector(
              onTap: () => _showCloseShiftModal(shift),
              child: Container(
                padding: EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 6,
                ),
                decoration: BoxDecoration(
                  color: AppTheme.success.withOpacity(0.15),
                  borderRadius: BorderRadius.circular(20),
                  border: Border.all(color: AppTheme.success.withOpacity(0.3)),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      Icons.access_time,
                      size: 14,
                      color: AppTheme.success,
                    ),
                    SizedBox(width: 4),
                    Text(
                      'Shift: ${shift.currentShift!.durationDisplay}',
                      style: TextStyle(
                        fontSize: 11,
                        color: AppTheme.success,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    SizedBox(width: 4),
                    Icon(
                      Icons.keyboard_arrow_down,
                      size: 14,
                      color: AppTheme.success,
                    ),
                  ],
                ),
              ),
            ),

          const Spacer(),
          // Search
          Expanded(
            flex: 2,
            child: Container(
              height: 42,
              margin: EdgeInsets.symmetric(horizontal: 16),
              child: TextField(
                controller: _searchController,
                onChanged: (v) => setState(() => _searchQuery = v),
                decoration: InputDecoration(
                  hintText: 'Cari produk...',
                  prefixIcon: Icon(Icons.search, size: 20),
                  filled: true,
                  fillColor: context.theme.cardAlt,
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(12),
                    borderSide: BorderSide.none,
                  ),
                  contentPadding: EdgeInsets.symmetric(horizontal: 16),
                ),
              ),
            ),
          ),
          // Online indicator
          Container(
            padding: EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            decoration: BoxDecoration(
              color: _isOnline
                  ? AppTheme.success.withOpacity(0.15)
                  : AppTheme.warning.withOpacity(0.15),
              borderRadius: BorderRadius.circular(20),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  width: 8,
                  height: 8,
                  decoration: BoxDecoration(
                    color: _isOnline ? AppTheme.success : AppTheme.warning,
                    shape: BoxShape.circle,
                  ),
                ),
                SizedBox(width: 6),
                Text(
                  _isOnline ? 'Online' : 'Offline',
                  style: TextStyle(
                    color: _isOnline ? AppTheme.success : AppTheme.warning,
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
          SizedBox(width: 8),
          // Settings
          IconButton(
            icon: Icon(Icons.print, color: context.theme.textMuted),
            onPressed: () => _showPrintSettings(),
            tooltip: 'Pengaturan Printer',
          ),
          // More menu with logout
          PopupMenuButton<String>(
            icon: Icon(Icons.more_vert, color: context.theme.textMuted),
            color: context.theme.card,
            onSelected: (value) {
              if (value == 'logout') {
                _confirmLogout(auth);
              } else if (value == 'theme') {
                _showThemeDialog();
              }
            },
            itemBuilder: (context) => [
              PopupMenuItem(
                value: 'profile',
                child: Row(
                  children: [
                    CircleAvatar(
                      radius: 16,
                      backgroundColor: AppTheme.primaryColor.withOpacity(0.2),
                      child: Text(
                        (auth.user?.name ?? 'U')[0].toUpperCase(),
                        style: TextStyle(
                          color: AppTheme.primaryColor,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                    ),
                    SizedBox(width: 12),
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          auth.user?.name ?? 'User',
                          style: TextStyle(fontWeight: FontWeight.w600),
                        ),
                        Text(
                          auth.user?.email ?? '',
                          style: TextStyle(
                            fontSize: 11,
                            color: context.theme.textMuted,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              PopupMenuDivider(),
              PopupMenuItem(
                value: 'theme',
                child: Row(
                  children: [
                    Icon(
                      Theme.of(context).brightness == Brightness.dark
                          ? Icons.light_mode
                          : Icons.dark_mode,
                      size: 20,
                    ),
                    SizedBox(width: 12),
                    Text('Ubah Tema'),
                  ],
                ),
              ),
              PopupMenuDivider(),
              PopupMenuItem(
                value: 'logout',
                child: Row(
                  children: [
                    Icon(Icons.logout, color: AppTheme.danger, size: 20),
                    SizedBox(width: 12),
                    Text('Logout', style: TextStyle(color: AppTheme.danger)),
                  ],
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  void _confirmLogout(AuthProvider auth) {
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        backgroundcolor: context.theme.card,
        title: Text('Logout?'),
        content: Text('Apakah Anda yakin ingin keluar dari aplikasi?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: Text('Batal'),
          ),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(context);
              await auth.logout();
            },
            style: ElevatedButton.styleFrom(
              backgroundColor: AppTheme.danger,
              foregroundColor: Colors.white,
            ),
            child: Text('Logout'),
          ),
        ],
      ),
    );
  }

  void _showThemeDialog() {
    final themeProvider = context.read<ThemeProvider>();

    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        backgroundcolor: context.theme.card,
        title: Text('Pilih Tema'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            _buildThemeOption(
              'Sistem',
              Icons.settings,
              ThemeMode.system,
              themeProvider,
            ),
            _buildThemeOption(
              'Terang',
              Icons.light_mode,
              ThemeMode.light,
              themeProvider,
            ),
            _buildThemeOption(
              'Gelap',
              Icons.dark_mode,
              ThemeMode.dark,
              themeProvider,
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildThemeOption(
    String label,
    IconData icon,
    ThemeMode mode,
    ThemeProvider themeProvider,
  ) {
    final isSelected = themeProvider.themeMode == mode;

    return ListTile(
      leading: Icon(icon, color: isSelected ? AppTheme.primaryColor : null),
      title: Text(
        label,
        style: TextStyle(
          color: isSelected ? AppTheme.primaryColor : null,
          fontWeight: isSelected ? FontWeight.bold : null,
        ),
      ),
      trailing: isSelected
          ? Icon(Icons.check, color: AppTheme.primaryColor)
          : null,
      onTap: () {
        themeProvider.setThemeMode(mode);
        Navigator.pop(context);
      },
    );
  }

  void _showCloseShiftModal(ShiftProvider shift) async {
    // Load summary first
    await shift.loadSummary();
    if (!mounted) return;

    final closingCashController = TextEditingController();
    final summary = shift.summary;

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setModalState) {
          final closingCash = double.tryParse(closingCashController.text) ?? 0;
          final expectedCash = summary?.expectedCash ?? 0;
          final difference = closingCash - expectedCash;

          return Container(
            padding: EdgeInsets.only(
              bottom: MediaQuery.of(context).viewInsets.bottom,
            ),
            decoration: const BoxDecoration(
              color: context.theme.card,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: SingleChildScrollView(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    // Handle
                    Container(
                      margin: EdgeInsets.only(bottom: 16),
                      width: 40,
                      height: 4,
                      decoration: BoxDecoration(
                        color: context.theme.textMuted,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),

                    Text(
                      'Tutup Shift',
                      style: TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    if (shift.currentShift != null)
                      Text(
                        'Durasi: ${shift.currentShift!.durationDisplay}',
                        style: TextStyle(color: context.theme.textMuted),
                      ),
                    SizedBox(height: 20),

                    // Summary
                    if (summary != null) ...[
                      _shiftSummaryRow('Modal Awal', summary.openingCash),
                      _shiftSummaryRow(
                        'Penjualan Cash',
                        summary.byPaymentMethod['cash'] ?? 0,
                      ),
                      _shiftSummaryRow(
                        'Penjualan QRIS',
                        summary.byPaymentMethod['qris'] ?? 0,
                        color: context.theme.textMuted,
                      ),
                      _shiftSummaryRow(
                        'Penjualan Kartu',
                        summary.byPaymentMethod['card'] ?? 0,
                        color: context.theme.textMuted,
                      ),
                      _shiftSummaryRow(
                        'Total Transaksi',
                        summary.totalTransactions.toDouble(),
                        isCount: true,
                      ),
                      Divider(height: 20),
                      _shiftSummaryRow(
                        'Kas Seharusnya',
                        summary.expectedCash,
                        isBold: true,
                        color: AppTheme.primaryColor,
                      ),
                      SizedBox(height: 16),
                    ],

                    // Closing cash input
                    TextField(
                      controller: closingCashController,
                      keyboardType: TextInputType.number,
                      onChanged: (_) => setModalState(() {}),
                      decoration: InputDecoration(
                        labelText: 'Kas Penutupan',
                        prefixText: 'Rp ',
                        filled: true,
                        fillColor: context.theme.cardAlt,
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(12),
                          borderSide: BorderSide.none,
                        ),
                      ),
                      style: TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                    SizedBox(height: 12),

                    // Difference display
                    if (closingCash > 0)
                      Container(
                        padding: EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: difference.abs() < 1
                              ? AppTheme.success.withOpacity(0.15)
                              : difference > 0
                              ? AppTheme.success.withOpacity(0.15)
                              : AppTheme.danger.withOpacity(0.15),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              difference.abs() < 1
                                  ? 'Pas'
                                  : (difference > 0
                                        ? 'Kelebihan'
                                        : 'Selisih Kurang'),
                              style: TextStyle(
                                color: difference.abs() < 1
                                    ? AppTheme.success
                                    : difference > 0
                                    ? AppTheme.success
                                    : AppTheme.danger,
                              ),
                            ),
                            Text(
                              'Rp ${_formatCurrency(difference.abs())}',
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 16,
                                color: difference.abs() < 1
                                    ? AppTheme.success
                                    : difference > 0
                                    ? AppTheme.success
                                    : AppTheme.danger,
                              ),
                            ),
                          ],
                        ),
                      ),
                    SizedBox(height: 20),

                    // Buttons
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => Navigator.pop(context),
                            style: OutlinedButton.styleFrom(
                              padding: EdgeInsets.symmetric(vertical: 14),
                            ),
                            child: Text('Batal'),
                          ),
                        ),
                        SizedBox(width: 12),
                        Expanded(
                          child: ElevatedButton(
                            onPressed: closingCash > 0
                                ? () async {
                                    Navigator.pop(context);
                                    final success = await shift.closeShift(
                                      closingCash,
                                    );
                                    if (success && mounted) {
                                      ScaffoldMessenger.of(
                                        context,
                                      ).showSnackBar(
                                        const SnackBar(
                                          content: Text(
                                            'Shift berhasil ditutup',
                                          ),
                                        ),
                                      );
                                    }
                                  }
                                : null,
                            style: ElevatedButton.styleFrom(
                              backgroundColor: AppTheme.danger,
                              padding: EdgeInsets.symmetric(vertical: 14),
                            ),
                            child: Text(
                              'Tutup Shift',
                              style: TextStyle(fontWeight: FontWeight.bold),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _shiftSummaryRow(
    String label,
    double value, {
    bool isBold = false,
    Color? color,
    bool isCount = false,
  }) {
    return Padding(
      padding: EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: TextStyle(
              color: context.theme.textMuted,
              fontWeight: isBold ? FontWeight.bold : FontWeight.normal,
            ),
          ),
          Text(
            isCount ? value.toInt().toString() : 'Rp ${_formatCurrency(value)}',
            style: TextStyle(
              fontWeight: isBold ? FontWeight.bold : FontWeight.normal,
              color: color,
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildCategoryBar(PosProvider pos) {
    return Container(
      height: 50,
      color: context.theme.card,
      padding: EdgeInsets.symmetric(horizontal: 16),
      child: ListView(
        scrollDirection: Axis.horizontal,
        children: [
          _buildCategoryChip(null, 'Semua', pos),
          ...pos.categories.map(
            (cat) => _buildCategoryChip(cat.id, cat.name, pos),
          ),
        ],
      ),
    );
  }

  Widget _buildCategoryChip(int? id, String name, PosProvider pos) {
    final isSelected = pos.selectedCategoryId == id;
    return Padding(
      padding: EdgeInsets.only(right: 8, top: 8, bottom: 8),
      child: GestureDetector(
        onTap: () => pos.selectCategory(id),
        child: Container(
          padding: EdgeInsets.symmetric(horizontal: 16),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgDark,
            borderRadius: BorderRadius.circular(20),
          ),
          alignment: Alignment.center,
          child: Text(
            name,
            style: TextStyle(
              color: isSelected ? Colors.white : AppTheme.textSecondary,
              fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal,
              fontSize: 13,
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildProductsGrid(PosProvider pos) {
    final products = pos.filteredProducts
        .where(
          (p) =>
              _searchQuery.isEmpty ||
              p.name.toLowerCase().contains(_searchQuery.toLowerCase()),
        )
        .toList();

    if (pos.isLoading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (products.isEmpty) {
      return Center(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(
              Icons.fastfood,
              size: 64,
              color: AppTheme.textMuted.withOpacity(0.5),
            ),
            SizedBox(height: 16),
            Text(
              'Tidak ada produk',
              style: TextStyle(color: context.theme.textMuted),
            ),
          ],
        ),
      );
    }

    return GridView.builder(
      padding: EdgeInsets.all(16),
      gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
        maxCrossAxisExtent: 180,
        childAspectRatio: 0.75,
        crossAxisSpacing: 12,
        mainAxisSpacing: 12,
      ),
      itemCount: products.length,
      itemBuilder: (context, index) => _buildProductCard(products[index], pos),
    );
  }

  Widget _buildProductCard(Product product, PosProvider pos) {
    final inCart = pos.cart.any((item) => item.product.id == product.id);
    final cartQty = pos.cart
        .where((item) => item.product.id == product.id)
        .fold(0, (sum, item) => sum + item.quantity);

    return GestureDetector(
      onTap: () {
        if (product.hasModifiers && product.modifiers.isNotEmpty) {
          _showModifierModal(product, pos);
        } else {
          pos.addToCart(product);
        }
      },
      child: Container(
        decoration: BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.circular(14),
          border: inCart
              ? Border.all(color: AppTheme.primaryColor, width: 2)
              : Border.all(color: context.theme.cardAlt),
          boxShadow: [
            BoxShadow(
              color: Colors.black.withOpacity(0.1),
              blurRadius: 8,
              offset: const Offset(0, 2),
            ),
          ],
        ),
        child: Stack(
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Image
                Expanded(
                  flex: 3,
                  child: Container(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        colors: [
                          AppTheme.primaryColor.withOpacity(0.1),
                          AppTheme.bgCardLight,
                        ],
                      ),
                      borderRadius: const BorderRadius.vertical(
                        top: Radius.circular(12),
                      ),
                    ),
                    child: Center(
                      child: product.imageUrl != null
                          ? ClipRRect(
                              borderRadius: const BorderRadius.vertical(
                                top: Radius.circular(12),
                              ),
                              child: Image.network(
                                product.imageUrl!,
                                fit: BoxFit.cover,
                                width: double.infinity,
                                height: double.infinity,
                                errorBuilder: (_, __, ___) => _productIcon(),
                              ),
                            )
                          : _productIcon(),
                    ),
                  ),
                ),
                // Info
                Padding(
                  padding: EdgeInsets.all(10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        product.name,
                        style: TextStyle(
                          fontWeight: FontWeight.w600,
                          fontSize: 13,
                        ),
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      SizedBox(height: 4),
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              'Rp ${_formatCurrency(product.price)}',
                              style: TextStyle(
                                color: AppTheme.primaryColor,
                                fontWeight: FontWeight.bold,
                                fontSize: 14,
                              ),
                            ),
                          ),
                          Container(
                            padding: EdgeInsets.all(4),
                            decoration: BoxDecoration(
                              color: inCart
                                  ? AppTheme.primaryColor
                                  : AppTheme.primaryColor.withOpacity(0.15),
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Icon(
                              inCart ? Icons.check : Icons.add,
                              size: 16,
                              color: inCart
                                  ? Colors.white
                                  : AppTheme.primaryColor,
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
            if (inCart)
              Positioned(
                top: 6,
                right: 6,
                child: Container(
                  padding: EdgeInsets.symmetric(
                    horizontal: 8,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    gradient: AppTheme.primaryGradient,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Text(
                    '$cartQty',
                    style: TextStyle(
                      color: Colors.white,
                      fontSize: 11,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _productIcon() => Icon(
    Icons.fastfood_rounded,
    size: 40,
    color: AppTheme.primaryColor.withOpacity(0.5),
  );

  // Cart Panel (Right side for wide screens)
  Widget _buildCartPanel(PosProvider pos) {
    return Column(
      children: [
        // Cart Header
        Container(
          padding: EdgeInsets.all(16),
          decoration: BoxDecoration(
            border: Border(bottom: BorderSide(color: context.theme.cardAlt)),
          ),
          child: Row(
            children: [
              Icon(Icons.shopping_cart, color: AppTheme.primaryColor),
              SizedBox(width: 8),
              Text(
                'Keranjang (${pos.cartItemCount})',
                style: TextStyle(
                  fontWeight: FontWeight.bold,
                  fontSize: 16,
                ),
              ),
              const Spacer(),
              if (pos.cart.isNotEmpty)
                TextButton(
                  onPressed: () => pos.clearCart(),
                  child: Text(
                    'Hapus',
                    style: TextStyle(color: AppTheme.danger, fontSize: 12),
                  ),
                ),
            ],
          ),
        ),

        // Order Type
        Padding(
          padding: EdgeInsets.all(12),
          child: Row(
            children: [
              _orderTypeBtnNew(pos, 'dine_in', 'Dine In', Icons.restaurant),
              SizedBox(width: 8),
              _orderTypeBtnNew(
                pos,
                'takeaway',
                'Take Away',
                Icons.shopping_bag,
              ),
              SizedBox(width: 8),
              _orderTypeBtnNew(
                pos,
                'delivery',
                'Delivery',
                Icons.delivery_dining,
              ),
            ],
          ),
        ),

        // Table Number (for Dine In only)
        if (pos.orderType == 'dine_in')
          Padding(
            padding: EdgeInsets.symmetric(horizontal: 12),
            child: TextField(
              onChanged: (v) => pos.setTableNumber(v),
              decoration: InputDecoration(
                hintText: 'Nomor Meja',
                prefixIcon: Icon(Icons.table_restaurant, size: 18),
                filled: true,
                fillColor: context.theme.cardAlt,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: BorderSide.none,
                ),
                contentPadding: EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 10,
                ),
                isDense: true,
              ),
              style: TextStyle(fontSize: 13),
            ),
          ),
        if (pos.orderType == 'dine_in') SizedBox(height: 8),

        // Customer Selection
        Padding(
          padding: EdgeInsets.symmetric(horizontal: 12),
          child: GestureDetector(
            onTap: () => _showCustomerModal(pos),
            child: Container(
              padding: EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppTheme.bgDark,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(
                  color: pos.selectedCustomer != null
                      ? AppTheme.primaryColor
                      : AppTheme.bgCardLight,
                ),
              ),
              child: Row(
                children: [
                  Icon(
                    Icons.person,
                    size: 18,
                    color: pos.selectedCustomer != null
                        ? AppTheme.primaryColor
                        : AppTheme.textMuted,
                  ),
                  SizedBox(width: 8),
                  Expanded(
                    child: pos.selectedCustomer != null
                        ? Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                pos.selectedCustomer!.name,
                                style: TextStyle(
                                  fontWeight: FontWeight.w600,
                                  fontSize: 13,
                                ),
                              ),
                              if (pos.selectedCustomer!.phone != null)
                                Text(
                                  pos.selectedCustomer!.phone!,
                                  style: TextStyle(
                                    fontSize: 10,
                                    color: context.theme.textMuted,
                                  ),
                                ),
                            ],
                          )
                        : Text(
                            'Pilih Customer (opsional)',
                            style: TextStyle(
                              color: context.theme.textMuted,
                              fontSize: 13,
                            ),
                          ),
                  ),
                  if (pos.selectedCustomer != null)
                    GestureDetector(
                      onTap: () => pos.clearCustomer(),
                      child: Icon(
                        Icons.close,
                        size: 18,
                        color: context.theme.textMuted,
                      ),
                    )
                  else
                    Icon(
                      Icons.chevron_right,
                      size: 18,
                      color: context.theme.textMuted,
                    ),
                ],
              ),
            ),
          ),
        ),
        SizedBox(height: 8),

        // Voucher Selection
        Padding(
          padding: EdgeInsets.symmetric(horizontal: 12),
          child: GestureDetector(
            onTap: () => _showVoucherModal(pos),
            child: Container(
              padding: EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: AppTheme.bgDark,
                borderRadius: BorderRadius.circular(10),
                border: Border.all(
                  color: pos.selectedDiscount != null
                      ? AppTheme.warning
                      : AppTheme.bgCardLight,
                ),
              ),
              child: Row(
                children: [
                  Icon(
                    Icons.local_offer,
                    size: 18,
                    color: pos.selectedDiscount != null
                        ? AppTheme.warning
                        : AppTheme.textMuted,
                  ),
                  SizedBox(width: 8),
                  Expanded(
                    child: pos.selectedDiscount != null
                        ? Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                pos.selectedDiscount!.name,
                                style: TextStyle(
                                  fontWeight: FontWeight.w600,
                                  fontSize: 13,
                                  color: AppTheme.warning,
                                ),
                              ),
                              Text(
                                '-Rp ${_formatCurrency(pos.cartDiscount)}',
                                style: TextStyle(
                                  fontSize: 10,
                                  color: AppTheme.success,
                                ),
                              ),
                            ],
                          )
                        : Text(
                            'Voucher / Diskon',
                            style: TextStyle(
                              color: context.theme.textMuted,
                              fontSize: 13,
                            ),
                          ),
                  ),
                  if (pos.selectedDiscount != null)
                    GestureDetector(
                      onTap: () => pos.clearDiscount(),
                      child: Icon(
                        Icons.close,
                        size: 18,
                        color: context.theme.textMuted,
                      ),
                    )
                  else
                    Icon(
                      Icons.chevron_right,
                      size: 18,
                      color: context.theme.textMuted,
                    ),
                ],
              ),
            ),
          ),
        ),
        SizedBox(height: 8),

        // Cart Items
        Expanded(
          child: pos.cart.isEmpty
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        Icons.shopping_cart_outlined,
                        size: 48,
                        color: AppTheme.textMuted.withOpacity(0.5),
                      ),
                      SizedBox(height: 8),
                      Text(
                        'Keranjang kosong',
                        style: TextStyle(color: context.theme.textMuted),
                      ),
                    ],
                  ),
                )
              : ListView.builder(
                  padding: EdgeInsets.symmetric(horizontal: 12),
                  itemCount: pos.cart.length,
                  itemBuilder: (context, index) =>
                      _buildCartItem(pos.cart[index], pos),
                ),
        ),

        // Payment Section
        if (pos.cart.isNotEmpty) _buildPaymentSection(pos),
      ],
    );
  }

  void _showModifierModal(Product product, PosProvider pos) {
    // Track selected options per modifier
    final Map<int, List<ModifierOption>> selectedOptions = {};

    // Pre-select default options
    for (final modifier in product.modifiers) {
      selectedOptions[modifier.id] = modifier.options
          .where((o) => o.isDefault)
          .toList();
    }

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setModalState) {
          double modifiersTotal = 0;
          for (final options in selectedOptions.values) {
            for (final opt in options) {
              modifiersTotal += opt.price;
            }
          }
          final totalPrice = product.price + modifiersTotal;

          return Container(
            constraints: BoxConstraints(
              maxHeight: MediaQuery.of(context).size.height * 0.85,
            ),
            decoration: const BoxDecoration(
              color: context.theme.card,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                // Handle
                Container(
                  margin: EdgeInsets.only(top: 12),
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: context.theme.textMuted,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
                // Header
                Padding(
                  padding: EdgeInsets.all(16),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              product.name,
                              style: TextStyle(
                                fontSize: 18,
                                fontWeight: FontWeight.bold,
                              ),
                            ),
                            SizedBox(height: 4),
                            Text(
                              'Rp ${_formatCurrency(product.price)}',
                              style: TextStyle(
                                color: AppTheme.primaryColor,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                      IconButton(
                        icon: Icon(Icons.close),
                        onPressed: () => Navigator.pop(context),
                      ),
                    ],
                  ),
                ),
                Divider(height: 1),

                // Modifiers list
                Flexible(
                  child: ListView.builder(
                    shrinkWrap: true,
                    padding: EdgeInsets.symmetric(horizontal: 16),
                    itemCount: product.modifiers.length,
                    itemBuilder: (context, index) {
                      final modifier = product.modifiers[index];
                      final selected = selectedOptions[modifier.id] ?? [];

                      return Container(
                        margin: EdgeInsets.only(top: 16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    modifier.name,
                                    style: TextStyle(
                                      fontWeight: FontWeight.bold,
                                      fontSize: 15,
                                    ),
                                  ),
                                ),
                                if (modifier.isRequired)
                                  Container(
                                    padding: EdgeInsets.symmetric(
                                      horizontal: 8,
                                      vertical: 2,
                                    ),
                                    decoration: BoxDecoration(
                                      color: AppTheme.danger.withOpacity(0.15),
                                      borderRadius: BorderRadius.circular(8),
                                    ),
                                    child: Text(
                                      'Wajib',
                                      style: TextStyle(
                                        fontSize: 10,
                                        color: AppTheme.danger,
                                        fontWeight: FontWeight.w600,
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                            if (modifier.maxSelections > 1)
                              Text(
                                'Pilih maksimal ${modifier.maxSelections}',
                                style: TextStyle(
                                  fontSize: 11,
                                  color: context.theme.textMuted,
                                ),
                              ),
                            SizedBox(height: 8),
                            ...modifier.options.map((option) {
                              final isSelected = selected.any(
                                (s) => s.id == option.id,
                              );
                              return GestureDetector(
                                onTap: () {
                                  setModalState(() {
                                    if (modifier.maxSelections == 1) {
                                      // Single select - replace
                                      selectedOptions[modifier.id] = [option];
                                    } else {
                                      // Multi select
                                      final currentList =
                                          selectedOptions[modifier.id] ?? [];
                                      if (isSelected) {
                                        currentList.removeWhere(
                                          (s) => s.id == option.id,
                                        );
                                      } else if (currentList.length <
                                          modifier.maxSelections) {
                                        currentList.add(option);
                                      }
                                      selectedOptions[modifier.id] =
                                          currentList;
                                    }
                                  });
                                },
                                child: Container(
                                  margin: EdgeInsets.only(bottom: 8),
                                  padding: EdgeInsets.all(12),
                                  decoration: BoxDecoration(
                                    color: isSelected
                                        ? AppTheme.primaryColor.withOpacity(0.1)
                                        : AppTheme.bgDark,
                                    border: Border.all(
                                      color: isSelected
                                          ? AppTheme.primaryColor
                                          : AppTheme.bgCardLight,
                                      width: isSelected ? 2 : 1,
                                    ),
                                    borderRadius: BorderRadius.circular(10),
                                  ),
                                  child: Row(
                                    children: [
                                      Icon(
                                        isSelected
                                            ? Icons.check_circle
                                            : Icons.circle_outlined,
                                        color: isSelected
                                            ? AppTheme.primaryColor
                                            : AppTheme.textMuted,
                                        size: 20,
                                      ),
                                      SizedBox(width: 12),
                                      Expanded(child: Text(option.name)),
                                      if (option.price > 0)
                                        Text(
                                          '+Rp ${_formatCurrency(option.price)}',
                                          style: TextStyle(
                                            color: context.theme.textMuted,
                                            fontSize: 13,
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                              );
                            }),
                          ],
                        ),
                      );
                    },
                  ),
                ),

                // Add to cart button
                Container(
                  padding: EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: AppTheme.bgDark,
                    borderRadius: const BorderRadius.vertical(
                      top: Radius.circular(16),
                    ),
                  ),
                  child: SafeArea(
                    child: SizedBox(
                      width: double.infinity,
                      height: 52,
                      child: ElevatedButton(
                        onPressed: () {
                          // Check required modifiers
                          bool valid = true;
                          for (final modifier in product.modifiers) {
                            if (modifier.isRequired) {
                              final selected =
                                  selectedOptions[modifier.id] ?? [];
                              if (selected.length < modifier.minSelections) {
                                valid = false;
                                break;
                              }
                            }
                          }

                          if (!valid) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              const SnackBar(
                                content: Text('Pilih opsi yang wajib'),
                                backgroundColor: AppTheme.danger,
                              ),
                            );
                            return;
                          }

                          // Build selected modifiers list
                          final List<SelectedModifier> modifiers = [];
                          for (final modifier in product.modifiers) {
                            final selected = selectedOptions[modifier.id] ?? [];
                            for (final option in selected) {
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

                          pos.addToCartWithModifiers(product, modifiers);
                          Navigator.pop(context);
                        },
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppTheme.primaryColor,
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(12),
                          ),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(Icons.add_shopping_cart, size: 20),
                            SizedBox(width: 8),
                            Text(
                              'Tambah - Rp ${_formatCurrency(totalPrice)}',
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 15,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  void _showCustomerModal(PosProvider pos) {
    final searchController = TextEditingController();
    pos.loadCustomers();

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setModalState) {
          return Container(
            height: MediaQuery.of(context).size.height * 0.7,
            decoration: const BoxDecoration(
              color: context.theme.card,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: Column(
              children: [
                // Handle
                Container(
                  margin: EdgeInsets.only(top: 12),
                  width: 40,
                  height: 4,
                  decoration: BoxDecoration(
                    color: context.theme.textMuted,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
                // Header
                Padding(
                  padding: EdgeInsets.all(16),
                  child: Row(
                    children: [
                      Icon(Icons.people, color: AppTheme.primaryColor),
                      SizedBox(width: 8),
                      Text(
                        'Pilih Customer',
                        style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                      const Spacer(),
                      IconButton(
                        icon: Icon(Icons.close),
                        onPressed: () => Navigator.pop(context),
                      ),
                    ],
                  ),
                ),
                // Search
                Padding(
                  padding: EdgeInsets.symmetric(horizontal: 16),
                  child: TextField(
                    controller: searchController,
                    onChanged: (value) {
                      pos.loadCustomers(search: value);
                    },
                    decoration: InputDecoration(
                      hintText: 'Cari nama atau no HP...',
                      prefixIcon: Icon(Icons.search, size: 20),
                      filled: true,
                      fillColor: context.theme.cardAlt,
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(10),
                        borderSide: BorderSide.none,
                      ),
                      contentPadding: EdgeInsets.symmetric(
                        horizontal: 16,
                      ),
                    ),
                  ),
                ),
                SizedBox(height: 12),
                // Customer list
                Expanded(
                  child: Consumer<PosProvider>(
                    builder: (context, pos, _) {
                      if (pos.customers.isEmpty) {
                        return Center(
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                Icons.person_search,
                                size: 48,
                                color: AppTheme.textMuted.withOpacity(0.5),
                              ),
                              SizedBox(height: 8),
                              Text(
                                'Tidak ada customer',
                                style: TextStyle(color: context.theme.textMuted),
                              ),
                            ],
                          ),
                        );
                      }
                      return ListView.builder(
                        padding: EdgeInsets.symmetric(horizontal: 16),
                        itemCount: pos.customers.length,
                        itemBuilder: (context, index) {
                          final customer = pos.customers[index];
                          final isSelected =
                              pos.selectedCustomer?.id == customer.id;
                          return GestureDetector(
                            onTap: () {
                              pos.selectCustomer(customer);
                              Navigator.pop(context);
                            },
                            child: Container(
                              margin: EdgeInsets.only(bottom: 8),
                              padding: EdgeInsets.all(12),
                              decoration: BoxDecoration(
                                color: isSelected
                                    ? AppTheme.primaryColor.withOpacity(0.1)
                                    : AppTheme.bgDark,
                                border: Border.all(
                                  color: isSelected
                                      ? AppTheme.primaryColor
                                      : AppTheme.bgCardLight,
                                ),
                                borderRadius: BorderRadius.circular(10),
                              ),
                              child: Row(
                                children: [
                                  Container(
                                    width: 40,
                                    height: 40,
                                    decoration: BoxDecoration(
                                      color: AppTheme.primaryColor.withOpacity(
                                        0.15,
                                      ),
                                      borderRadius: BorderRadius.circular(20),
                                    ),
                                    child: Center(
                                      child: Text(
                                        customer.name.isNotEmpty
                                            ? customer.name[0].toUpperCase()
                                            : '?',
                                        style: TextStyle(
                                          color: AppTheme.primaryColor,
                                          fontWeight: FontWeight.bold,
                                        ),
                                      ),
                                    ),
                                  ),
                                  SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          customer.name,
                                          style: TextStyle(
                                            fontWeight: FontWeight.w600,
                                          ),
                                        ),
                                        if (customer.phone != null)
                                          Text(
                                            customer.phone!,
                                            style: TextStyle(
                                              fontSize: 12,
                                              color: context.theme.textMuted,
                                            ),
                                          ),
                                      ],
                                    ),
                                  ),
                                  if (customer.loyaltyPoints > 0)
                                    Container(
                                      padding: EdgeInsets.symmetric(
                                        horizontal: 8,
                                        vertical: 4,
                                      ),
                                      decoration: BoxDecoration(
                                        color: AppTheme.warning.withOpacity(
                                          0.15,
                                        ),
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: Row(
                                        mainAxisSize: MainAxisSize.min,
                                        children: [
                                          Icon(
                                            Icons.star,
                                            size: 12,
                                            color: AppTheme.warning,
                                          ),
                                          SizedBox(width: 4),
                                          Text(
                                            '${customer.loyaltyPoints}',
                                            style: TextStyle(
                                              fontSize: 11,
                                              color: AppTheme.warning,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  if (isSelected)
                                    Icon(
                                      Icons.check_circle,
                                      color: AppTheme.primaryColor,
                                      size: 20,
                                    ),
                                ],
                              ),
                            ),
                          );
                        },
                      );
                    },
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _orderTypeBtn(String value, String label, IconData icon) {
    final isSelected = _orderType == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _orderType = value),
        child: Container(
          padding: EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgDark,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Column(
            children: [
              Icon(
                icon,
                size: 18,
                color: isSelected ? Colors.white : AppTheme.textMuted,
              ),
              SizedBox(height: 2),
              Text(
                label,
                style: TextStyle(
                  fontSize: 10,
                  color: isSelected ? Colors.white : AppTheme.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _orderTypeBtnNew(
    PosProvider pos,
    String value,
    String label,
    IconData icon,
  ) {
    final isSelected = pos.orderType == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => pos.setOrderType(value),
        child: Container(
          padding: EdgeInsets.symmetric(vertical: 10),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgDark,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Column(
            children: [
              Icon(
                icon,
                size: 18,
                color: isSelected ? Colors.white : AppTheme.textMuted,
              ),
              SizedBox(height: 2),
              Text(
                label,
                style: TextStyle(
                  fontSize: 10,
                  color: isSelected ? Colors.white : AppTheme.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _showVoucherModal(PosProvider pos) {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => Container(
        height: MediaQuery.of(context).size.height * 0.6,
        decoration: const BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        ),
        child: Column(
          children: [
            // Handle
            Container(
              margin: EdgeInsets.only(top: 12),
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: context.theme.textMuted,
                borderRadius: BorderRadius.circular(2),
              ),
            ),
            // Header
            Padding(
              padding: EdgeInsets.all(16),
              child: Row(
                children: [
                  Icon(Icons.local_offer, color: AppTheme.warning),
                  SizedBox(width: 8),
                  Text(
                    'Voucher & Diskon',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                  ),
                  const Spacer(),
                  IconButton(
                    icon: Icon(Icons.close),
                    onPressed: () => Navigator.pop(context),
                  ),
                ],
              ),
            ),
            Divider(height: 1),
            // Voucher list
            Expanded(
              child: pos.discounts.isEmpty
                  ? Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(
                            Icons.local_offer_outlined,
                            size: 48,
                            color: AppTheme.textMuted.withOpacity(0.5),
                          ),
                          SizedBox(height: 8),
                          Text(
                            'Tidak ada voucher aktif',
                            style: TextStyle(color: context.theme.textMuted),
                          ),
                        ],
                      ),
                    )
                  : ListView.builder(
                      padding: EdgeInsets.all(16),
                      itemCount: pos.discounts.length,
                      itemBuilder: (context, index) {
                        final discount = pos.discounts[index];
                        final isValid = pos.cartSubtotal >= discount.minOrder;
                        final isSelected =
                            pos.selectedDiscount?.id == discount.id;

                        return GestureDetector(
                          onTap: isValid
                              ? () {
                                  pos.setDiscount(discount);
                                  Navigator.pop(context);
                                }
                              : null,
                          child: Container(
                            margin: EdgeInsets.only(bottom: 12),
                            padding: EdgeInsets.all(16),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? AppTheme.warning.withOpacity(0.1)
                                  : AppTheme.bgDark,
                              border: Border.all(
                                color: isSelected
                                    ? AppTheme.warning
                                    : (isValid
                                          ? AppTheme.bgCardLight
                                          : AppTheme.textMuted.withOpacity(
                                              0.3,
                                            )),
                              ),
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: Row(
                              children: [
                                Container(
                                  width: 50,
                                  height: 50,
                                  decoration: BoxDecoration(
                                    color: isValid
                                        ? AppTheme.warning.withOpacity(0.15)
                                        : AppTheme.textMuted.withOpacity(0.1),
                                    borderRadius: BorderRadius.circular(8),
                                  ),
                                  child: Center(
                                    child: Text(
                                      discount.displayValue,
                                      style: TextStyle(
                                        color: isValid
                                            ? AppTheme.warning
                                            : AppTheme.textMuted,
                                        fontWeight: FontWeight.bold,
                                        fontSize: 12,
                                      ),
                                    ),
                                  ),
                                ),
                                SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        discount.name,
                                        style: TextStyle(
                                          fontWeight: FontWeight.w600,
                                          color: isValid
                                              ? null
                                              : AppTheme.textMuted,
                                        ),
                                      ),
                                      if (discount.minOrder > 0)
                                        Text(
                                          isValid
                                              ? 'Min. Rp ${_formatCurrency(discount.minOrder)}'
                                              : 'Belanja min. Rp ${_formatCurrency(discount.minOrder)}',
                                          style: TextStyle(
                                            fontSize: 11,
                                            color: isValid
                                                ? AppTheme.textMuted
                                                : AppTheme.danger,
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                                if (isSelected)
                                  Icon(
                                    Icons.check_circle,
                                    color: AppTheme.warning,
                                  ),
                              ],
                            ),
                          ),
                        );
                      },
                    ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildCartItem(dynamic item, PosProvider pos) {
    return Container(
      margin: EdgeInsets.only(bottom: 8),
      padding: EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: AppTheme.bgDark,
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.product.name,
                  style: TextStyle(
                    fontWeight: FontWeight.w600,
                    fontSize: 13,
                  ),
                ),
                // Show modifiers if any
                if (item.modifiers.isNotEmpty)
                  Text(
                    item.modifiers.map((m) => m.optionName).join(', '),
                    style: TextStyle(
                      fontSize: 10,
                      color: context.theme.textMuted,
                    ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                Text(
                  'Rp ${_formatCurrency(item.unitPrice)}',
                  style: TextStyle(
                    fontSize: 11,
                    color: context.theme.textMuted,
                  ),
                ),
              ],
            ),
          ),
          Row(
            children: [
              _qtyButton(
                Icons.remove,
                () => pos.updateCartItemQuantity(
                  item.uniqueKey,
                  item.quantity - 1,
                ),
              ),
              Container(
                width: 28,
                alignment: Alignment.center,
                child: Text(
                  '${item.quantity}',
                  style: TextStyle(fontWeight: FontWeight.bold),
                ),
              ),
              _qtyButton(
                Icons.add,
                () => pos.updateCartItemQuantity(
                  item.uniqueKey,
                  item.quantity + 1,
                ),
              ),
            ],
          ),
          SizedBox(width: 8),
          Text(
            'Rp ${_formatCurrency(item.subtotal)}',
            style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12),
          ),
        ],
      ),
    );
  }

  Widget _qtyButton(IconData icon, VoidCallback onTap) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 28,
        height: 28,
        decoration: BoxDecoration(
          color: context.theme.cardAlt,
          borderRadius: BorderRadius.circular(6),
        ),
        child: Icon(icon, size: 16, color: context.theme.textSecondary),
      ),
    );
  }

  Widget _buildPaymentSection(PosProvider pos) {
    final settings = pos.storeSettings;
    final hasDiscount = pos.cartDiscount > 0;
    final hasTax = pos.cartTax > 0;
    final hasService = pos.cartServiceCharge > 0;

    return Container(
      padding: EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppTheme.bgDark,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(16)),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          // Summary rows
          _summaryRow('Subtotal', pos.cartSubtotal),
          if (hasDiscount)
            _summaryRow('Diskon', -pos.cartDiscount, color: AppTheme.success),
          if (hasTax)
            _summaryRow(
              'Pajak ${settings?.taxEnabled == true ? '(${settings!.taxRate}%)' : ''}',
              pos.cartTax,
            ),
          if (hasService)
            _summaryRow(
              'Service ${settings?.serviceChargeEnabled == true ? '(${settings!.serviceCharge}%)' : ''}',
              pos.cartServiceCharge,
            ),
          Divider(height: 16),

          // Total
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Total',
                style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
              ),
              Text(
                'Rp ${_formatCurrency(pos.cartTotal)}',
                style: TextStyle(
                  fontWeight: FontWeight.bold,
                  fontSize: 20,
                  color: AppTheme.success,
                ),
              ),
            ],
          ),
          SizedBox(height: 12),

          // Pay button - opens payment modal
          SizedBox(
            width: double.infinity,
            height: 52,
            child: ElevatedButton(
              onPressed: () => _showPaymentModal(pos),
              style: ElevatedButton.styleFrom(
                backgroundColor: AppTheme.success,
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(12),
                ),
              ),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(Icons.payment, size: 22),
                  SizedBox(width: 8),
                  Text(
                    'Bayar Rp ${_formatCurrency(pos.cartTotal)}',
                    style: TextStyle(
                      fontWeight: FontWeight.bold,
                      fontSize: 16,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _summaryRow(String label, double value, {Color? color}) {
    final isNegative = value < 0;
    return Padding(
      padding: EdgeInsets.symmetric(vertical: 2),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: TextStyle(fontSize: 12, color: context.theme.textMuted),
          ),
          Text(
            '${isNegative ? '-' : ''}Rp ${_formatCurrency(value.abs())}',
            style: TextStyle(
              fontSize: 12,
              color: color ?? AppTheme.textSecondary,
            ),
          ),
        ],
      ),
    );
  }

  void _showPaymentModal(PosProvider pos) {
    String selectedMethod = 'cash';
    final paidController = TextEditingController();

    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setModalState) {
          final paid = double.tryParse(paidController.text) ?? 0;
          final change = paid - pos.cartTotal;

          return Container(
            padding: EdgeInsets.only(
              bottom: MediaQuery.of(context).viewInsets.bottom,
            ),
            decoration: const BoxDecoration(
              color: context.theme.card,
              borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
            ),
            child: SingleChildScrollView(
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    // Handle
                    Container(
                      margin: EdgeInsets.only(bottom: 12),
                      width: 40,
                      height: 4,
                      decoration: BoxDecoration(
                        color: context.theme.textMuted,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),

                    // Total display
                    Text(
                      'Total Pembayaran',
                      style: TextStyle(color: context.theme.textMuted),
                    ),
                    Text(
                      'Rp ${_formatCurrency(pos.cartTotal)}',
                      style: TextStyle(
                        fontSize: 28,
                        fontWeight: FontWeight.bold,
                        color: AppTheme.success,
                      ),
                    ),
                    SizedBox(height: 16),

                    // Payment methods
                    Row(
                      children: [
                        _paymentMethodBtnModal(
                          selectedMethod,
                          'cash',
                          'Tunai',
                          Icons.money,
                          (v) => setModalState(() => selectedMethod = v),
                        ),
                        SizedBox(width: 8),
                        _paymentMethodBtnModal(
                          selectedMethod,
                          'qris',
                          'QRIS',
                          Icons.qr_code,
                          (v) => setModalState(() => selectedMethod = v),
                        ),
                        SizedBox(width: 8),
                        _paymentMethodBtnModal(
                          selectedMethod,
                          'card',
                          'Kartu',
                          Icons.credit_card,
                          (v) => setModalState(() => selectedMethod = v),
                        ),
                        SizedBox(width: 8),
                        _paymentMethodBtnModal(
                          selectedMethod,
                          'transfer',
                          'Transfer',
                          Icons.account_balance,
                          (v) => setModalState(() => selectedMethod = v),
                        ),
                      ],
                    ),

                    // Cash input
                    if (selectedMethod == 'cash') ...[
                      SizedBox(height: 16),
                      TextField(
                        controller: paidController,
                        keyboardType: TextInputType.number,
                        onChanged: (_) => setModalState(() {}),
                        decoration: InputDecoration(
                          hintText: 'Jumlah Bayar',
                          prefixText: 'Rp ',
                          filled: true,
                          fillColor: context.theme.cardAlt,
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(10),
                            borderSide: BorderSide.none,
                          ),
                        ),
                        style: TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                      SizedBox(height: 8),

                      // Quick cash buttons
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children:
                            [50000, 100000, 150000, 200000, 250000, 300000].map(
                              (amt) {
                                return GestureDetector(
                                  onTap: () {
                                    paidController.text = amt.toString();
                                    setModalState(() {});
                                  },
                                  child: Container(
                                    padding: EdgeInsets.symmetric(
                                      horizontal: 14,
                                      vertical: 8,
                                    ),
                                    decoration: BoxDecoration(
                                      color: AppTheme.bgDark,
                                      borderRadius: BorderRadius.circular(8),
                                      border: Border.all(
                                        color: context.theme.cardAlt,
                                      ),
                                    ),
                                    child: Text(
                                      '${amt ~/ 1000}rb',
                                      style: TextStyle(fontSize: 12),
                                    ),
                                  ),
                                );
                              },
                            ).toList(),
                      ),
                      SizedBox(height: 8),

                      // Uang pas button
                      GestureDetector(
                        onTap: () {
                          paidController.text = pos.cartTotal.toStringAsFixed(
                            0,
                          );
                          setModalState(() {});
                        },
                        child: Container(
                          padding: EdgeInsets.symmetric(
                            horizontal: 16,
                            vertical: 10,
                          ),
                          decoration: BoxDecoration(
                            gradient: AppTheme.primaryGradient,
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Text(
                            'Uang Pas',
                            style: TextStyle(
                              color: Colors.white,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ),
                      SizedBox(height: 12),

                      // Change display
                      if (paid > 0)
                        Container(
                          padding: EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: change >= 0
                                ? AppTheme.success.withOpacity(0.1)
                                : AppTheme.danger.withOpacity(0.1),
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text(
                                change >= 0 ? 'Kembalian' : 'Kurang',
                                style: TextStyle(
                                  color: change >= 0
                                      ? AppTheme.success
                                      : AppTheme.danger,
                                ),
                              ),
                              Text(
                                'Rp ${_formatCurrency(change.abs())}',
                                style: TextStyle(
                                  fontWeight: FontWeight.bold,
                                  fontSize: 18,
                                  color: change >= 0
                                      ? AppTheme.success
                                      : AppTheme.danger,
                                ),
                              ),
                            ],
                          ),
                        ),
                    ],

                    SizedBox(height: 16),

                    // Confirm button
                    SizedBox(
                      width: double.infinity,
                      height: 52,
                      child: ElevatedButton(
                        onPressed:
                            (selectedMethod != 'cash' || paid >= pos.cartTotal)
                            ? () {
                                Navigator.pop(context);
                                _processPaymentWithMethod(
                                  pos,
                                  selectedMethod,
                                  paid > 0 ? paid : null,
                                );
                              }
                            : null,
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppTheme.success,
                          disabledBackgroundColor: AppTheme.textMuted
                              .withOpacity(0.3),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(12),
                          ),
                        ),
                        child: const Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(Icons.check_circle, size: 22),
                            SizedBox(width: 8),
                            Text(
                              'Konfirmasi Pembayaran',
                              style: TextStyle(
                                fontWeight: FontWeight.bold,
                                fontSize: 16,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }

  Widget _paymentMethodBtnModal(
    String selected,
    String value,
    String label,
    IconData icon,
    Function(String) onTap,
  ) {
    final isSelected = selected == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => onTap(value),
        child: Container(
          padding: EdgeInsets.symmetric(vertical: 12),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgDark,
            borderRadius: BorderRadius.circular(10),
            border: isSelected ? null : Border.all(color: context.theme.cardAlt),
          ),
          child: Column(
            children: [
              Icon(
                icon,
                size: 20,
                color: isSelected ? Colors.white : AppTheme.textMuted,
              ),
              SizedBox(height: 4),
              Text(
                label,
                style: TextStyle(
                  fontSize: 10,
                  color: isSelected ? Colors.white : AppTheme.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _processPaymentWithMethod(
    PosProvider pos,
    String method,
    double? amountPaid,
  ) async {
    final order = await pos.checkout(method, amountPaid: amountPaid);
    if (order != null && mounted) {
      // Auto print if enabled and printer connected
      if (PrintService().autoPrint && PrintService().isPrinterConnected) {
        await PrintService().printReceipt(order);
      }
      _showSuccessDialog(order);
    }
  }

  Widget _paymentMethodBtn(String value, String label, IconData icon) {
    final isSelected = _paymentMethod == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _paymentMethod = value),
        child: Container(
          padding: EdgeInsets.symmetric(vertical: 8),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgCard,
            borderRadius: BorderRadius.circular(8),
          ),
          child: Column(
            children: [
              Icon(
                icon,
                size: 16,
                color: isSelected ? Colors.white : AppTheme.textMuted,
              ),
              SizedBox(height: 2),
              Text(
                label,
                style: TextStyle(
                  fontSize: 9,
                  color: isSelected ? Colors.white : AppTheme.textMuted,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  // Cart button for narrow screens
  Widget _buildCartButton(PosProvider pos) {
    return GestureDetector(
      onTap: () => _showQuickCheckout(pos),
      child: Container(
        padding: EdgeInsets.symmetric(horizontal: 20, vertical: 16),
        decoration: BoxDecoration(
          gradient: AppTheme.primaryGradient,
          borderRadius: BorderRadius.circular(16),
          boxShadow: [
            BoxShadow(
              color: AppTheme.primaryColor.withOpacity(0.4),
              blurRadius: 12,
              offset: const Offset(0, 4),
            ),
          ],
        ),
        child: Row(
          children: [
            Container(
              padding: EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: Colors.white.withOpacity(0.2),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Text(
                '${pos.cartItemCount}',
                style: TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.bold,
                ),
              ),
            ),
            SizedBox(width: 12),
            const Expanded(
              child: Text(
                'Keranjang',
                style: TextStyle(
                  color: Colors.white,
                  fontWeight: FontWeight.w600,
                  fontSize: 16,
                ),
              ),
            ),
            Text(
              'Rp ${_formatCurrency(pos.cartTotal)}',
              style: TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.bold,
                fontSize: 16,
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _showQuickCheckout(PosProvider pos) {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => Container(
        height: MediaQuery.of(context).size.height * 0.75,
        decoration: const BoxDecoration(
          color: context.theme.card,
          borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        ),
        child: Column(
          children: [
            Container(
              margin: EdgeInsets.only(top: 12),
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: context.theme.textMuted,
                borderRadius: BorderRadius.circular(2),
              ),
            ),
            Padding(
              padding: EdgeInsets.all(16),
              child: Row(
                children: [
                  Icon(Icons.shopping_cart, color: AppTheme.primaryColor),
                  SizedBox(width: 8),
                  Text(
                    'Checkout (${pos.cartItemCount} item)',
                    style: TextStyle(
                      fontWeight: FontWeight.bold,
                      fontSize: 16,
                    ),
                  ),
                  const Spacer(),
                  TextButton(
                    onPressed: () {
                      pos.clearCart();
                      Navigator.pop(context);
                    },
                    child: Text(
                      'Hapus',
                      style: TextStyle(color: AppTheme.danger),
                    ),
                  ),
                ],
              ),
            ),
            Expanded(child: _buildCartPanel(pos)),
          ],
        ),
      ),
    );
  }

  Future<void> _processPayment(PosProvider pos) async {
    final amountPaid = _paymentMethod == 'cash'
        ? (double.tryParse(_paidController.text) ?? pos.cartTotal)
        : pos.cartTotal;

    final order = await pos.checkout(_paymentMethod, amountPaid: amountPaid);
    if (order != null && mounted) {
      if (PrintService().autoPrint && PrintService().isPrinterConnected) {
        await PrintService().printReceipt(order);
      }
      _showSuccessDialog(order);
    }
  }

  void _showSuccessDialog(Order order) {
    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (context) => Dialog(
        backgroundcolor: context.theme.card,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
        child: Padding(
          padding: EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 64,
                height: 64,
                decoration: BoxDecoration(
                  gradient: AppTheme.successGradient,
                  shape: BoxShape.circle,
                ),
                child: Icon(Icons.check, color: Colors.white, size: 32),
              ),
              SizedBox(height: 16),
              Text(
                'Pembayaran Berhasil!',
                style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
              ),
              SizedBox(height: 4),
              Text(
                order.orderNumber,
                style: TextStyle(color: context.theme.textMuted),
              ),
              SizedBox(height: 12),

              // Total
              Text(
                'Rp ${_formatCurrency(order.total)}',
                style: TextStyle(
                  fontSize: 24,
                  fontWeight: FontWeight.bold,
                  color: AppTheme.success,
                ),
              ),

              // Change amount (for cash payments)
              if (order.paymentMethod == 'cash' && order.change > 0) ...[
                SizedBox(height: 8),
                Container(
                  padding: EdgeInsets.symmetric(
                    horizontal: 16,
                    vertical: 10,
                  ),
                  decoration: BoxDecoration(
                    color: AppTheme.warning.withOpacity(0.15),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Column(
                    children: [
                      Text(
                        'Kembalian',
                        style: TextStyle(
                          fontSize: 12,
                          color: context.theme.textMuted,
                        ),
                      ),
                      SizedBox(height: 2),
                      Text(
                        'Rp ${_formatCurrency(order.change)}',
                        style: TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.bold,
                          color: AppTheme.warning,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
              SizedBox(height: 12),

              // Order Status and Payment Status
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  // Payment status badge
                  Container(
                    padding: EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 5,
                    ),
                    decoration: BoxDecoration(
                      color: AppTheme.success.withOpacity(0.15),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          Icons.check_circle,
                          size: 14,
                          color: AppTheme.success,
                        ),
                        SizedBox(width: 4),
                        Text(
                          order.paymentStatusDisplay,
                          style: TextStyle(
                            fontSize: 11,
                            color: AppTheme.success,
                          ),
                        ),
                      ],
                    ),
                  ),
                  SizedBox(width: 8),
                  // Order status badge
                  Container(
                    padding: EdgeInsets.symmetric(
                      horizontal: 10,
                      vertical: 5,
                    ),
                    decoration: BoxDecoration(
                      color: order.status == 'pending'
                          ? AppTheme.warning.withOpacity(0.15)
                          : AppTheme.primaryColor.withOpacity(0.15),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(
                          order.status == 'pending'
                              ? Icons.kitchen
                              : Icons.check_circle,
                          size: 14,
                          color: order.status == 'pending'
                              ? AppTheme.warning
                              : AppTheme.primaryColor,
                        ),
                        SizedBox(width: 4),
                        Text(
                          order.statusDisplay,
                          style: TextStyle(
                            fontSize: 11,
                            color: order.status == 'pending'
                                ? AppTheme.warning
                                : AppTheme.primaryColor,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),

              // Kitchen display info
              if (order.kitchenEnabled && order.status == 'pending') ...[
                SizedBox(height: 8),
                Text(
                  'Order dikirim ke dapur',
                  style: TextStyle(fontSize: 11, color: context.theme.textMuted),
                ),
              ],
              SizedBox(height: 8),

              // Sync status
              Container(
                padding: EdgeInsets.symmetric(
                  horizontal: 12,
                  vertical: 6,
                ),
                decoration: BoxDecoration(
                  color: order.isSynced
                      ? AppTheme.success.withOpacity(0.1)
                      : AppTheme.warning.withOpacity(0.1),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      order.isSynced ? Icons.cloud_done : Icons.cloud_off,
                      size: 14,
                      color: order.isSynced
                          ? AppTheme.success
                          : AppTheme.warning,
                    ),
                    SizedBox(width: 4),
                    Text(
                      order.isSynced ? 'Tersimpan ke server' : 'Offline',
                      style: TextStyle(
                        fontSize: 11,
                        color: order.isSynced
                            ? AppTheme.success
                            : AppTheme.warning,
                      ),
                    ),
                  ],
                ),
              ),
              SizedBox(height: 20),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => PrintService().printReceipt(order),
                      icon: Icon(Icons.print, size: 18),
                      label: Text('Cetak'),
                      style: OutlinedButton.styleFrom(
                        padding: EdgeInsets.symmetric(vertical: 12),
                      ),
                    ),
                  ),
                  SizedBox(width: 12),
                  Expanded(
                    child: ElevatedButton(
                      onPressed: () => Navigator.pop(context),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppTheme.primaryColor,
                        padding: EdgeInsets.symmetric(vertical: 12),
                      ),
                      child: Text('Selesai'),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _showPrintSettings() {
    showModalBottomSheet(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (context) => _PrinterSettingsSheet(),
    );
  }

  String _formatCurrency(double amount) {
    return amount
        .toStringAsFixed(0)
        .replaceAllMapped(
          RegExp(r'(\d{1,3})(?=(\d{3})+(?!\d))'),
          (m) => '${m[1]}.',
        );
  }
}

// Printer Settings Sheet Widget
class _PrinterSettingsSheet extends StatefulWidget {
  @override
  State<_PrinterSettingsSheet> createState() => _PrinterSettingsSheetState();
}

class _PrinterSettingsSheetState extends State<_PrinterSettingsSheet> {
  bool _isScanning = false;
  List<PrinterDevice> _devices = [];
  bool _autoPrint = PrintService().autoPrint;

  @override
  void initState() {
    super.initState();
    _autoPrint = PrintService().autoPrint;
  }

  Future<void> _scanDevices() async {
    setState(() => _isScanning = true);

    try {
      final devices = await PrintService().scanDevices();
      setState(() {
        _devices = devices;
        _isScanning = false;
      });
    } catch (e) {
      setState(() => _isScanning = false);
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text('Gagal scan: $e')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: context.theme.card,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            // Handle
            Container(
              margin: EdgeInsets.only(top: 12),
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: context.theme.textMuted,
                borderRadius: BorderRadius.circular(2),
              ),
            ),

            Padding(
              padding: EdgeInsets.all(20),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Icon(Icons.print, color: AppTheme.primaryColor),
                      SizedBox(width: 12),
                      Text(
                        'Pengaturan Printer',
                        style: TextStyle(
                          fontSize: 18,
                          fontWeight: FontWeight.bold,
                        ),
                      ),
                      const Spacer(),
                      IconButton(
                        icon: Icon(Icons.close),
                        onPressed: () => Navigator.pop(context),
                      ),
                    ],
                  ),
                  SizedBox(height: 16),

                  // Current printer status
                  Container(
                    padding: EdgeInsets.all(16),
                    decoration: BoxDecoration(
                      color: AppTheme.bgDark,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      children: [
                        Container(
                          width: 48,
                          height: 48,
                          decoration: BoxDecoration(
                            color: PrintService().isPrinterConnected
                                ? AppTheme.success.withOpacity(0.2)
                                : AppTheme.textMuted.withOpacity(0.2),
                            borderRadius: BorderRadius.circular(12),
                          ),
                          child: Icon(
                            PrintService().isPrinterConnected
                                ? Icons.print
                                : Icons.print_disabled,
                            color: PrintService().isPrinterConnected
                                ? AppTheme.success
                                : AppTheme.textMuted,
                          ),
                        ),
                        SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                PrintService().isPrinterConnected
                                    ? 'Terhubung'
                                    : 'Tidak Terhubung',
                                style: TextStyle(
                                  fontWeight: FontWeight.bold,
                                  color: PrintService().isPrinterConnected
                                      ? AppTheme.success
                                      : AppTheme.textMuted,
                                ),
                              ),
                              Text(
                                PrintService().printerName ??
                                    'Belum ada printer',
                                style: TextStyle(
                                  color: context.theme.textMuted,
                                  fontSize: 12,
                                ),
                              ),
                            ],
                          ),
                        ),
                        if (PrintService().isPrinterConnected)
                          TextButton(
                            onPressed: () async {
                              await PrintService().disconnect();
                              setState(() {});
                            },
                            child: Text(
                              'Putus',
                              style: TextStyle(color: AppTheme.danger),
                            ),
                          ),
                      ],
                    ),
                  ),
                  SizedBox(height: 16),

                  // Auto print toggle
                  Container(
                    padding: EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: 4,
                    ),
                    decoration: BoxDecoration(
                      color: AppTheme.bgDark,
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: SwitchListTile(
                      title: Text('Cetak Otomatis'),
                      subtitle: Text(
                        'Cetak struk setelah checkout',
                        style: TextStyle(fontSize: 12),
                      ),
                      value: _autoPrint,
                      onChanged: (v) {
                        PrintService().setAutoPrint(v);
                        setState(() => _autoPrint = v);
                      },
                      contentPadding: EdgeInsets.zero,
                    ),
                  ),
                  SizedBox(height: 20),

                  // Scan button
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton.icon(
                      onPressed: _isScanning ? null : _scanDevices,
                      icon: _isScanning
                          ? SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : Icon(Icons.bluetooth_searching),
                      label: Text(
                        _isScanning ? 'Mencari...' : 'Cari Printer Bluetooth',
                      ),
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppTheme.primaryColor,
                        padding: EdgeInsets.symmetric(vertical: 14),
                      ),
                    ),
                  ),
                  SizedBox(height: 16),

                  // Device list
                  if (_devices.isNotEmpty) ...[
                    Text(
                      'Perangkat Ditemukan:',
                      style: TextStyle(fontWeight: FontWeight.bold),
                    ),
                    SizedBox(height: 8),
                    Container(
                      constraints: const BoxConstraints(maxHeight: 200),
                      child: ListView.builder(
                        shrinkWrap: true,
                        itemCount: _devices.length,
                        itemBuilder: (context, index) {
                          final device = _devices[index];
                          final isConnected =
                              PrintService().printerAddress == device.address;

                          return Container(
                            margin: EdgeInsets.only(bottom: 8),
                            decoration: BoxDecoration(
                              color: isConnected
                                  ? AppTheme.success.withOpacity(0.1)
                                  : AppTheme.bgDark,
                              borderRadius: BorderRadius.circular(10),
                              border: isConnected
                                  ? Border.all(color: AppTheme.success)
                                  : null,
                            ),
                            child: ListTile(
                              leading: Icon(
                                Icons.print,
                                color: isConnected
                                    ? AppTheme.success
                                    : AppTheme.textMuted,
                              ),
                              title: Text(device.name),
                              subtitle: Text(
                                device.address,
                                style: TextStyle(fontSize: 11),
                              ),
                              trailing: isConnected
                                  ? Icon(
                                      Icons.check_circle,
                                      color: AppTheme.success,
                                    )
                                  : ElevatedButton(
                                      onPressed: () async {
                                        final success = await PrintService()
                                            .connect(device);
                                        if (success) {
                                          setState(() {});
                                          if (mounted) {
                                            ScaffoldMessenger.of(
                                              context,
                                            ).showSnackBar(
                                              const SnackBar(
                                                content: Text(
                                                  'Printer terhubung!',
                                                ),
                                              ),
                                            );
                                          }
                                        } else {
                                          if (mounted) {
                                            ScaffoldMessenger.of(
                                              context,
                                            ).showSnackBar(
                                              const SnackBar(
                                                content: Text(
                                                  'Gagal menghubungkan printer',
                                                ),
                                              ),
                                            );
                                          }
                                        }
                                      },
                                      style: ElevatedButton.styleFrom(
                                        backgroundColor: AppTheme.success,
                                        minimumSize: const Size(80, 32),
                                      ),
                                      child: Text(
                                        'Hubungkan',
                                        style: TextStyle(fontSize: 12),
                                      ),
                                    ),
                            ),
                          );
                        },
                      ),
                    ),
                  ] else if (!_isScanning) ...[
                    Container(
                      padding: EdgeInsets.all(20),
                      decoration: BoxDecoration(
                        color: AppTheme.bgDark,
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: const Center(
                        child: Column(
                          children: [
                            Icon(
                              Icons.bluetooth,
                              size: 40,
                              color: context.theme.textMuted,
                            ),
                            SizedBox(height: 8),
                            Text(
                              'Klik "Cari Printer" untuk menemukan printer Bluetooth',
                              textAlign: TextAlign.center,
                              style: TextStyle(color: context.theme.textMuted),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],

                  SizedBox(height: 20),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
