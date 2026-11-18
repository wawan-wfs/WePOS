import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../config/theme.dart';
import '../../services/api_service.dart';

class ProductManagementScreen extends StatefulWidget {
  const ProductManagementScreen({super.key});

  @override
  State<ProductManagementScreen> createState() =>
      _ProductManagementScreenState();
}

class _ProductManagementScreenState extends State<ProductManagementScreen> {
  final ApiService _api = ApiService();
  bool _isLoading = true;
  List<dynamic> _products = [];
  List<dynamic> _categories = [];
  int? _selectedCategoryId;
  String _searchQuery = '';
  final _searchController = TextEditingController();
  final _currencyFormat = NumberFormat.currency(
    locale: 'id_ID',
    symbol: 'Rp ',
    decimalDigits: 0,
  );

  @override
  void initState() {
    super.initState();
    _loadData();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadData() async {
    setState(() => _isLoading = true);

    try {
      // Load categories
      final catResponse = await _api.get('/categories');
      if (catResponse.statusCode == 200) {
        _categories = catResponse.data['data'] ?? [];
      }

      // Load products
      await _loadProducts();
    } catch (e) {
      debugPrint('Load data error: $e');
    }

    setState(() => _isLoading = false);
  }

  Future<void> _loadProducts() async {
    try {
      String path = '/products';
      Map<String, dynamic> params = {};

      if (_selectedCategoryId != null) {
        params['category_id'] = _selectedCategoryId.toString();
      }
      if (_searchQuery.isNotEmpty) {
        params['search'] = _searchQuery;
      }

      final response = await _api.get(path, queryParams: params);
      if (response.statusCode == 200) {
        setState(() {
          _products = response.data['data'] ?? [];
        });
      }
    } catch (e) {
      debugPrint('Load products error: $e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _loadData,
      child: Column(
        children: [
          // Search bar
          Padding(
            padding: const EdgeInsets.all(16),
            child: TextField(
              controller: _searchController,
              onSubmitted: (value) {
                _searchQuery = value;
                _loadProducts();
              },
              decoration: InputDecoration(
                hintText: 'Cari produk...',
                prefixIcon: Icon(
                  Icons.search,
                  color:
                      Theme.of(context).textTheme.bodySmall?.color ??
                      Colors.grey,
                ),
                suffixIcon: _searchQuery.isNotEmpty
                    ? IconButton(
                        onPressed: () {
                          _searchController.clear();
                          _searchQuery = '';
                          _loadProducts();
                        },
                        icon: Icon(
                          Icons.clear,
                          color:
                              Theme.of(context).textTheme.bodySmall?.color ??
                              Colors.grey,
                        ),
                      )
                    : null,
                filled: true,
                fillColor: AppTheme.bgCard,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(12),
                  borderSide: BorderSide.none,
                ),
              ),
            ),
          ),

          // Category filter
          SizedBox(
            height: 40,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: [
                _buildCategoryChip(null, 'Semua'),
                ..._categories.map(
                  (cat) => _buildCategoryChip(cat['id'], cat['name']),
                ),
              ],
            ),
          ),

          const SizedBox(height: 16),

          // Add button and count
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  '${_products.length} Produk',
                  style: TextStyle(
                    fontWeight: FontWeight.w600,
                    color:
                        Theme.of(context).textTheme.bodySmall?.color ??
                        Colors.grey,
                  ),
                ),
                ElevatedButton.icon(
                  onPressed: _showAddProduct,
                  icon: Icon(Icons.add, size: 18),
                  label: Text('Tambah'),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: AppTheme.primaryColor,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(
                      horizontal: 16,
                      vertical: 8,
                    ),
                  ),
                ),
              ],
            ),
          ),

          const SizedBox(height: 12),

          // Product list
          Expanded(
            child: _isLoading
                ? const Center(child: CircularProgressIndicator())
                : _products.isEmpty
                ? Center(
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(
                          Icons.inventory_2_outlined,
                          size: 64,
                          color:
                              Theme.of(context).textTheme.bodySmall?.color ??
                              Colors.grey,
                        ),
                        const SizedBox(height: 16),
                        Text(
                          'Belum ada produk',
                          style: TextStyle(
                            color:
                                Theme.of(context).textTheme.bodySmall?.color ??
                                Colors.grey,
                          ),
                        ),
                        const SizedBox(height: 8),
                        TextButton.icon(
                          onPressed: _showAddProduct,
                          icon: Icon(Icons.add),
                          label: Text('Tambah Produk'),
                        ),
                      ],
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.symmetric(horizontal: 16),
                    itemCount: _products.length,
                    itemBuilder: (context, index) {
                      return _buildProductCard(_products[index]);
                    },
                  ),
          ),
        ],
      ),
    );
  }

  Widget _buildCategoryChip(int? id, String name) {
    final isSelected = _selectedCategoryId == id;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: GestureDetector(
        onTap: () {
          setState(() => _selectedCategoryId = id);
          _loadProducts();
        },
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          decoration: BoxDecoration(
            color: isSelected ? AppTheme.primaryColor : AppTheme.bgCard,
            borderRadius: BorderRadius.circular(20),
          ),
          child: Center(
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
      ),
    );
  }

  Widget _buildProductCard(dynamic product) {
    final name = product['name'] ?? '';
    final price = product['price'] ?? 0;
    final stock = product['stock'] ?? 0;
    final trackStock = product['track_stock'] ?? false;
    final image = product['image'];
    final category = product['category'];

    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      decoration: BoxDecoration(
        color: AppTheme.bgCard,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          onTap: () => _showProductDetail(product),
          borderRadius: BorderRadius.circular(12),
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Row(
              children: [
                // Image
                Container(
                  width: 60,
                  height: 60,
                  decoration: BoxDecoration(
                    color: AppTheme.bgCardLight,
                    borderRadius: BorderRadius.circular(8),
                    image: image != null
                        ? DecorationImage(
                            image: NetworkImage(image),
                            fit: BoxFit.cover,
                          )
                        : null,
                  ),
                  child: image == null
                      ? Icon(
                          Icons.inventory_2,
                          color:
                              Theme.of(context).textTheme.bodySmall?.color ??
                              Colors.grey,
                          size: 28,
                        )
                      : null,
                ),
                const SizedBox(width: 12),
                // Info
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        name,
                        style: TextStyle(
                          fontWeight: FontWeight.w600,
                          fontSize: 15,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      const SizedBox(height: 4),
                      if (category != null)
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 6,
                            vertical: 2,
                          ),
                          decoration: BoxDecoration(
                            color: AppTheme.primaryColor.withOpacity(0.1),
                            borderRadius: BorderRadius.circular(4),
                          ),
                          child: Text(
                            category['name'] ?? '',
                            style: TextStyle(
                              color: AppTheme.primaryColor,
                              fontSize: 10,
                              fontWeight: FontWeight.w500,
                            ),
                          ),
                        ),
                      const SizedBox(height: 4),
                      if (trackStock)
                        Row(
                          children: [
                            Icon(
                              Icons.inventory,
                              size: 12,
                              color: stock > 0
                                  ? AppTheme.success
                                  : AppTheme.danger,
                            ),
                            const SizedBox(width: 4),
                            Text(
                              'Stok: $stock',
                              style: TextStyle(
                                fontSize: 11,
                                color: stock > 0
                                    ? AppTheme.success
                                    : AppTheme.danger,
                              ),
                            ),
                          ],
                        ),
                    ],
                  ),
                ),
                // Price
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      _currencyFormat.format(price),
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        color: AppTheme.primaryColor,
                      ),
                    ),
                    const SizedBox(height: 8),
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        _buildActionButton(
                          icon: Icons.edit,
                          color: AppTheme.info,
                          onTap: () => _showEditProduct(product),
                        ),
                        const SizedBox(width: 4),
                        _buildActionButton(
                          icon: Icons.delete,
                          color: AppTheme.danger,
                          onTap: () => _confirmDelete(product),
                        ),
                      ],
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildActionButton({
    required IconData icon,
    required Color color,
    required VoidCallback onTap,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.all(6),
        decoration: BoxDecoration(
          color: color.withOpacity(0.1),
          borderRadius: BorderRadius.circular(6),
        ),
        child: Icon(icon, size: 16, color: color),
      ),
    );
  }

  void _showAddProduct() {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (context) => _ProductFormSheet(
        categories: _categories,
        onSuccess: () {
          Navigator.pop(context);
          _loadProducts();
        },
      ),
    );
  }

  void _showEditProduct(dynamic product) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (context) => _ProductFormSheet(
        product: product,
        categories: _categories,
        onSuccess: () {
          Navigator.pop(context);
          _loadProducts();
        },
      ),
    );
  }

  void _showProductDetail(dynamic product) {
    showModalBottomSheet(
      context: context,
      backgroundColor: AppTheme.bgCard,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => _ProductDetailSheet(
        product: product,
        currencyFormat: _currencyFormat,
        onStockUpdate: () {
          Navigator.pop(context);
          _loadProducts();
        },
      ),
    );
  }

  void _confirmDelete(dynamic product) {
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: AppTheme.bgCard,
        title: Text('Hapus Produk?'),
        content: Text(
          'Apakah Anda yakin ingin menghapus "${product['name']}"?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: Text('Batal'),
          ),
          ElevatedButton(
            onPressed: () async {
              Navigator.pop(context);
              await _deleteProduct(product['id']);
            },
            style: ElevatedButton.styleFrom(
              backgroundColor: AppTheme.danger,
              foregroundColor: Colors.white,
            ),
            child: Text('Hapus'),
          ),
        ],
      ),
    );
  }

  Future<void> _deleteProduct(int id) async {
    try {
      await _api.delete('/products/$id');
      _loadProducts();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Produk berhasil dihapus'),
            backgroundColor: AppTheme.success,
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Gagal menghapus: $e'),
            backgroundColor: AppTheme.danger,
          ),
        );
      }
    }
  }
}

// Product Form Sheet
class _ProductFormSheet extends StatefulWidget {
  final dynamic product;
  final List<dynamic> categories;
  final VoidCallback onSuccess;

  const _ProductFormSheet({
    this.product,
    required this.categories,
    required this.onSuccess,
  });

  @override
  State<_ProductFormSheet> createState() => _ProductFormSheetState();
}

class _ProductFormSheetState extends State<_ProductFormSheet> {
  final _formKey = GlobalKey<FormState>();
  final _nameController = TextEditingController();
  final _priceController = TextEditingController();
  final _skuController = TextEditingController();
  final _descriptionController = TextEditingController();
  final _stockController = TextEditingController();
  int? _selectedCategoryId;
  bool _trackStock = false;
  bool _isLoading = false;

  bool get isEditing => widget.product != null;

  @override
  void initState() {
    super.initState();
    if (isEditing) {
      _nameController.text = widget.product['name'] ?? '';
      _priceController.text = (widget.product['price'] ?? 0).toString();
      _skuController.text = widget.product['sku'] ?? '';
      _descriptionController.text = widget.product['description'] ?? '';
      _stockController.text = (widget.product['stock'] ?? 0).toString();
      _selectedCategoryId = widget.product['category_id'];
      _trackStock = widget.product['track_stock'] ?? false;
    }
  }

  @override
  void dispose() {
    _nameController.dispose();
    _priceController.dispose();
    _skuController.dispose();
    _descriptionController.dispose();
    _stockController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;

    setState(() => _isLoading = true);

    try {
      final data = {
        'name': _nameController.text,
        'price': double.parse(
          _priceController.text.replaceAll(RegExp(r'[^0-9]'), ''),
        ),
        'category_id': _selectedCategoryId,
        'sku': _skuController.text.isNotEmpty ? _skuController.text : null,
        'description': _descriptionController.text.isNotEmpty
            ? _descriptionController.text
            : null,
        'track_stock': _trackStock,
        'stock_quantity': _trackStock
            ? int.tryParse(_stockController.text) ?? 0
            : null,
      };

      dynamic response;
      if (isEditing) {
        response = await ApiService().put(
          '/products/${widget.product['id']}',
          data: data,
        );
      } else {
        response = await ApiService().post('/products', data: data);
      }

      if (response.statusCode == 200 || response.statusCode == 201) {
        widget.onSuccess();
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              content: Text(
                isEditing
                    ? 'Produk berhasil diupdate'
                    : 'Produk berhasil ditambahkan',
              ),
              backgroundColor: AppTheme.success,
            ),
          );
        }
      } else {
        throw Exception(response.data['message'] ?? 'Gagal menyimpan');
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text('Error: $e'),
            backgroundColor: AppTheme.danger,
          ),
        );
      }
    }

    setState(() => _isLoading = false);
  }

  @override
  Widget build(BuildContext context) {
    return Container(
      height: MediaQuery.of(context).size.height * 0.85,
      decoration: const BoxDecoration(
        color: AppTheme.bgCard,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      child: Column(
        children: [
          Container(
            margin: const EdgeInsets.only(top: 12),
            width: 40,
            height: 4,
            decoration: BoxDecoration(
              color: AppTheme.bgCardLight,
              borderRadius: BorderRadius.circular(2),
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  isEditing ? 'Edit Produk' : 'Tambah Produk',
                  style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
                ),
                IconButton(
                  onPressed: () => Navigator.pop(context),
                  icon: Icon(Icons.close),
                ),
              ],
            ),
          ),
          Divider(height: 1, color: AppTheme.bgCardLight),
          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // Name
                    TextFormField(
                      controller: _nameController,
                      validator: (v) => v!.isEmpty ? 'Nama wajib diisi' : null,
                      decoration: _inputDecoration(
                        label: 'Nama Produk',
                        icon: Icons.inventory,
                      ),
                    ),

                    const SizedBox(height: 16),

                    // Price
                    TextFormField(
                      controller: _priceController,
                      keyboardType: TextInputType.number,
                      validator: (v) => v!.isEmpty ? 'Harga wajib diisi' : null,
                      decoration: _inputDecoration(
                        label: 'Harga',
                        icon: Icons.attach_money,
                        prefix: 'Rp ',
                      ),
                    ),

                    const SizedBox(height: 16),

                    // Category
                    Text(
                      'Kategori',
                      style: TextStyle(fontWeight: FontWeight.w600),
                    ),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: widget.categories.map((cat) {
                        final isSelected = _selectedCategoryId == cat['id'];
                        return GestureDetector(
                          onTap: () =>
                              setState(() => _selectedCategoryId = cat['id']),
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 12,
                              vertical: 8,
                            ),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? AppTheme.primaryColor
                                  : AppTheme.bgDark,
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              cat['name'],
                              style: TextStyle(
                                color: isSelected
                                    ? Colors.white
                                    : AppTheme.textSecondary,
                                fontSize: 12,
                              ),
                            ),
                          ),
                        );
                      }).toList(),
                    ),

                    const SizedBox(height: 16),

                    // SKU
                    TextFormField(
                      controller: _skuController,
                      decoration: _inputDecoration(
                        label: 'SKU (Opsional)',
                        icon: Icons.qr_code,
                      ),
                    ),

                    const SizedBox(height: 16),

                    // Description
                    TextFormField(
                      controller: _descriptionController,
                      maxLines: 3,
                      decoration: _inputDecoration(
                        label: 'Deskripsi (Opsional)',
                        icon: Icons.description,
                      ),
                    ),

                    const SizedBox(height: 16),

                    // Track stock toggle
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: AppTheme.bgDark,
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Lacak Stok',
                                style: TextStyle(fontWeight: FontWeight.w600),
                              ),
                              Text(
                                'Aktifkan untuk memantau stok produk',
                                style: TextStyle(
                                  color: AppTheme.textMuted,
                                  fontSize: 12,
                                ),
                              ),
                            ],
                          ),
                          Switch(
                            value: _trackStock,
                            onChanged: (v) => setState(() => _trackStock = v),
                            activeColor: AppTheme.primaryColor,
                          ),
                        ],
                      ),
                    ),

                    if (_trackStock) ...[
                      const SizedBox(height: 16),
                      TextFormField(
                        controller: _stockController,
                        keyboardType: TextInputType.number,
                        decoration: _inputDecoration(
                          label: 'Jumlah Stok',
                          icon: Icons.inventory_2,
                        ),
                      ),
                    ],

                    const SizedBox(height: 24),

                    // Submit
                    SizedBox(
                      width: double.infinity,
                      child: ElevatedButton(
                        onPressed: _isLoading ? null : _submit,
                        style: ElevatedButton.styleFrom(
                          backgroundColor: AppTheme.primaryColor,
                          foregroundColor: Colors.white,
                          padding: const EdgeInsets.symmetric(vertical: 16),
                          shape: RoundedRectangleBorder(
                            borderRadius: BorderRadius.circular(12),
                          ),
                        ),
                        child: _isLoading
                            ? const SizedBox(
                                width: 20,
                                height: 20,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                  color: Colors.white,
                                ),
                              )
                            : Text(
                                isEditing ? 'Update Produk' : 'Simpan Produk',
                              ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  InputDecoration _inputDecoration({
    required String label,
    required IconData icon,
    String? prefix,
  }) {
    return InputDecoration(
      labelText: label,
      prefixIcon: Icon(
        icon,
        color: AppTheme.textMuted,
      ),
      prefixText: prefix,
      filled: true,
      fillColor: AppTheme.bgDark,
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: BorderSide.none,
      ),
    );
  }
}

// Product Detail Sheet
class _ProductDetailSheet extends StatelessWidget {
  final dynamic product;
  final NumberFormat currencyFormat;
  final VoidCallback onStockUpdate;

  const _ProductDetailSheet({
    required this.product,
    required this.currencyFormat,
    required this.onStockUpdate,
  });

  @override
  Widget build(BuildContext context) {
    final name = product['name'] ?? '';
    final price = product['price'] ?? 0;
    final stock = product['stock'] ?? 0;
    final trackStock = product['track_stock'] ?? false;
    final sku = product['sku'] ?? '-';
    final category = product['category'];

    return Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            margin: const EdgeInsets.only(bottom: 16),
            width: 40,
            height: 4,
            decoration: BoxDecoration(
              color: AppTheme.bgCardLight,
              borderRadius: BorderRadius.circular(2),
            ),
          ),
          Text(
            name,
            style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),
          Text(
            currencyFormat.format(price),
            style: TextStyle(
              fontSize: 24,
              fontWeight: FontWeight.bold,
              color: AppTheme.primaryColor,
            ),
          ),
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: AppTheme.bgDark,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Column(
              children: [
                _buildInfoRow('SKU', sku),
                Divider(color: AppTheme.bgCardLight),
                _buildInfoRow('Kategori', category?['name'] ?? '-'),
                if (trackStock) ...[
                  Divider(color: AppTheme.bgCardLight),
                  _buildInfoRow(
                    'Stok',
                    stock.toString(),
                    valueColor: stock > 0 ? AppTheme.success : AppTheme.danger,
                  ),
                ],
              ],
            ),
          ),
          if (trackStock) ...[
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _showStockUpdate(context, 'subtract'),
                    icon: Icon(Icons.remove),
                    label: Text('Kurangi'),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: AppTheme.danger,
                      padding: const EdgeInsets.symmetric(vertical: 12),
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: ElevatedButton.icon(
                    onPressed: () => _showStockUpdate(context, 'add'),
                    icon: Icon(Icons.add),
                    label: Text('Tambah'),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: AppTheme.success,
                      foregroundColor: Colors.white,
                      padding: const EdgeInsets.symmetric(vertical: 12),
                    ),
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(height: 16),
        ],
      ),
    );
  }

  Widget _buildInfoRow(String label, String value, {Color? valueColor}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: TextStyle(
              color:
                  AppTheme.textMuted,
            ),
          ),
          Text(
            value,
            style: TextStyle(fontWeight: FontWeight.w600, color: valueColor),
          ),
        ],
      ),
    );
  }

  void _showStockUpdate(BuildContext context, String type) {
    final controller = TextEditingController();

    showDialog(
      context: context,
      builder: (ctx) => AlertDialog(
        backgroundColor: AppTheme.bgCard,
        title: Text(type == 'add' ? 'Tambah Stok' : 'Kurangi Stok'),
        content: TextField(
          controller: controller,
          keyboardType: TextInputType.number,
          autofocus: true,
          decoration: InputDecoration(
            labelText: 'Jumlah',
            filled: true,
            fillColor: AppTheme.bgDark,
            border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(12),
              borderSide: BorderSide.none,
            ),
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text('Batal')),
          ElevatedButton(
            onPressed: () async {
              final qty = int.tryParse(controller.text) ?? 0;
              if (qty > 0) {
                try {
                  await ApiService().put(
                    '/products/${product['id']}/stock',
                    data: {'quantity': qty, 'type': type},
                  );
                  Navigator.pop(ctx);
                  onStockUpdate();
                } catch (e) {
                  ScaffoldMessenger.of(
                    context,
                  ).showSnackBar(SnackBar(content: Text('Error: $e')));
                }
              }
            },
            style: ElevatedButton.styleFrom(
              backgroundColor: type == 'add'
                  ? AppTheme.success
                  : AppTheme.danger,
              foregroundColor: Colors.white,
            ),
            child: Text('Simpan'),
          ),
        ],
      ),
    );
  }
}
