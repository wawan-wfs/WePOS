import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';
import '../../models/product.dart';
import '../../models/store_settings.dart';
import '../../providers/auth_provider.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../pos/checkout_pilot_screen.dart';
import '../dashboard/insights_screen.dart';
import '../workspace/workspace_screen.dart';
import 'catalog_admin_screen.dart';

class CatalogScreen extends StatefulWidget {
  const CatalogScreen({super.key, required this.api});
  final ApiService api;

  @override
  State<CatalogScreen> createState() => _CatalogScreenState();
}

class _CatalogScreenState extends State<CatalogScreen> {
  List<Category> _categories = [];
  List<Product> _products = [];
  StoreSettings? _settings;
  int? _categoryId;
  final _search = TextEditingController();
  String _query = '';

  @override
  void dispose() { _search.dispose(); super.dispose(); }
  int _page = 1;
  int _lastPage = 1;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load(1);
  }

  Future<void> _load(int page) async {
    if (_busy) return;
    setState(() { _busy = true; _error = null; });
    try {
      final responses = await Future.wait([
        widget.api.getProducts(page: page, categoryId: _categoryId, search: _query),
        widget.api.getCategories(),
        widget.api.getStoreSettings(),
      ]);
      final catalog = responses[0].data as Map;
      final categories = (responses[1].data as Map)['data'] as List;
      final settings = StoreSettings.fromJson(
        Map<String, dynamic>.from(responses[2].data as Map),
      );
      final products = (catalog['data'] as List)
          .map((item) => Product.fromJson(Map<String, dynamic>.from(item as Map)))
          .toList();
      if (!mounted) return;
      setState(() {
        _settings = settings;
        _products = products;
        _categories = categories
            .map((item) => Category.fromJson(Map<String, dynamic>.from(item as Map)))
            .toList();
        _page = catalog['meta']['current_page'] as int;
        _lastPage = catalog['meta']['last_page'] as int;
        if (!_categories.any((category) => category.id == _categoryId)) {
          _categoryId = null;
        }
      });
    } on DioException catch (exception) {
      if (!mounted) return;
      final status = exception.response?.statusCode;
      if (status == 401) {
        await context.read<AuthProvider>().expireSession();
        return;
      }
      setState(() {
        _error = status == 403
          ? 'Akun ini tidak memiliki izin mengakses katalog kasir.'
          : 'Data katalog tidak dapat dimuat. Coba lagi saat online.';
      });
    } catch (_) {
      if (mounted) setState(() => _error = 'Format katalog dari server tidak valid.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _detail(Product product) async {
    final origin = widget.api.origin;
    if (origin == null || _busy) return;
    final epoch = widget.api.sessionEpoch;
    setState(() => _busy = true);
    try {
      final response = await widget.api.checkoutRequest('GET', '/products/'+product.id.toString(),
        origin: origin, epoch: epoch);
      if (!mounted || widget.api.sessionEpoch != epoch) return;
      final data = response.data as Map;
      final money = NumberFormat.simpleCurrency(name: _settings?.currency ?? 'IDR', locale: 'id_ID');
      String price(Object? value) => money.format(num.tryParse(value.toString()) ?? 0);
      await showModalBottomSheet<void>(context: context, isScrollControlled: true,
        builder: (context) => SafeArea(child: FractionallySizedBox(heightFactor: 0.8,
          child: ListView(padding: const EdgeInsets.all(20), children: [
            Text(data['name'].toString(), style: Theme.of(context).textTheme.headlineSmall),
            Text(price(data['price'])),
            if (data['track_stock'] == true) Text('Stok: '+data['stock'].toString()),
            const SizedBox(height: 16),
            const Text('Pratinjau opsi produk — transaksi varian/modifier belum aktif.'),
            const Divider(),
            Text('Varian', style: Theme.of(context).textTheme.titleMedium),
            if ((data['variants'] as List).isEmpty) const Text('Tidak ada varian aktif.'),
            for (final variant in data['variants'] as List)
              ListTile(title: Text(variant['name'].toString()), trailing: Text(price(variant['price']))),
            const Divider(),
            Text('Modifier', style: Theme.of(context).textTheme.titleMedium),
            if ((data['modifiers'] as List).isEmpty) const Text('Tidak ada modifier aktif.'),
            for (final modifier in data['modifiers'] as List) ...[
              ListTile(title: Text(modifier['name'].toString()),
                subtitle: Text('Min '+modifier['min_selections'].toString()+' • maks '+modifier['max_selections'].toString()+
                  (modifier['is_required'] == true ? ' • wajib' : ''))),
              for (final option in modifier['options'] as List)
                ListTile(contentPadding: const EdgeInsets.only(left: 28),
                  title: Text(option['name'].toString()), trailing: Text(price(option['price']))),
            ],
            FilledButton(onPressed: () => Navigator.pop(context), child: const Text('Tutup')),
          ]),
        )));
    } catch (_) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Detail produk tidak tersedia. Periksa sesi dan koneksi.')));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final currency = NumberFormat.simpleCurrency(
      name: _settings?.currency ?? 'IDR', locale: 'id_ID',
    );
    return Scaffold(
      appBar: AppBar(
        title: Text(_settings?.name ?? auth.user?.storeName ?? 'WePOS'),
        actions: [
          if(auth.user!=null&&widget.api.origin!=null) IconButton(tooltip:'Kelola katalog',icon:const Icon(Icons.edit_note),
            onPressed:auth.isLoading?null:()=>Navigator.of(context).push(MaterialPageRoute(builder:(_)=>CatalogAdminScreen(api:widget.api)))),
          if (auth.user != null && widget.api.origin != null)
            IconButton(icon: const Icon(Icons.grid_view_rounded), tooltip: 'Workspace operasional',
              onPressed: auth.isLoading ? null : () {
                final user = auth.user!;
                Navigator.of(context).push(MaterialPageRoute(builder: (_) =>
                  WorkspaceScreen(api: widget.api, user: user)));
              }),
          if ((auth.user?.canViewReports ?? false) || (auth.user?.canViewInventory ?? false))
            IconButton(tooltip: 'Insights', icon: const Icon(Icons.insights),
              onPressed: auth.isLoading ? null : () {
                final user = auth.user!;
                Navigator.of(context).push(MaterialPageRoute(builder: (_) =>
                  InsightsScreen(api: widget.api, reports: user.canViewReports, inventory: user.canViewInventory)));
              }),
          if (const bool.fromEnvironment('WEPOS_CHECKOUT_PILOT') &&
              auth.user != null && widget.api.origin != null)
            IconButton(tooltip: 'Kasir pilot', icon: const Icon(Icons.point_of_sale),
              onPressed: auth.isLoading ? null : () {
                final user = auth.user!;
                Navigator.of(context).push(MaterialPageRoute(builder: (_) =>
                  CheckoutPilotScreen(api: widget.api, scope: CheckoutScope(
                    widget.api.origin!, user.storeId, user.id))));
              }),

          IconButton(
            tooltip: 'Muat ulang katalog',
            onPressed: _busy || auth.isLoading ? null : () => _load(_page),
            icon: const Icon(Icons.refresh),
          ),
          IconButton(
            tooltip: 'Keluar',
            onPressed: auth.isLoading ? null : auth.logout,
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            const ListTile(
              leading: Icon(Icons.inventory_2_outlined),
              title: Text('Katalog toko'),
              subtitle: Text('Mode baca-saja. Penjualan mobile belum aktif.'),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
              child: TextField(controller: _search, enabled: !_busy,
                textInputAction: TextInputAction.search,
                maxLength: 80,
                onSubmitted: (value) { _query = value.trim(); _load(1); },
                decoration: InputDecoration(labelText: 'Cari nama, SKU atau barcode',
                  counterText: '', border: const OutlineInputBorder(),
                  suffixIcon: IconButton(icon: const Icon(Icons.search),
                    onPressed: _busy ? null : () { _query = _search.text.trim(); _load(1); }))),
            ),
            if (_categories.isNotEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: DropdownButton<int>(
                  value: _categoryId ?? 0,
                  isExpanded: true,
                  items: [
                    const DropdownMenuItem(value: 0, child: Text('Semua kategori')),
                    ..._categories.map(
                      (category) => DropdownMenuItem(value: category.id, child: Text(category.name)),
                    ),
                  ],
                  onChanged: _busy ? null : (value) {
                    setState(() => _categoryId = value == 0 ? null : value);
                    _load(1);
                  },
                ),
              ),
            if (_busy) const LinearProgressIndicator(),
            if (_error != null)
              ListTile(
                leading: const Icon(Icons.info_outline),
                title: Text(_error!),
                trailing: TextButton(onPressed: _busy ? null : () => _load(_page), child: const Text('Coba lagi')),
              ),
            Expanded(
              child: _products.isEmpty && !_busy && _error == null
                ? const Center(child: Text('Tidak ada produk aktif.'))
                : ListView.separated(
                    itemCount: _products.length,
                    separatorBuilder: (_, _) => const Divider(height: 1),
                    itemBuilder: (context, index) {
                      final product = _products[index];
                      return ListTile(
                        onTap: _busy ? null : () => _detail(product),
                        title: Text(product.name),
                        subtitle: Text(product.categoryName ?? 'Tanpa kategori'),
                        trailing: Text(
                          product.trackStock
                            ? [currency.format(product.price), 'Stok '+product.stock.toString()].join('\n')
                            : currency.format(product.price),
                          textAlign: TextAlign.end,
                        ),
                      );
                    },
                  ),
            ),
            if (_lastPage > 1)
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  IconButton(
                    tooltip: 'Halaman sebelumnya',
                    onPressed: _busy || _page <= 1 ? null : () => _load(_page - 1),
                    icon: const Icon(Icons.chevron_left),
                  ),
                  Text('$_page / $_lastPage'),
                  IconButton(
                    tooltip: 'Halaman berikutnya',
                    onPressed: _busy || _page >= _lastPage ? null : () => _load(_page + 1),
                    icon: const Icon(Icons.chevron_right),
                  ),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
