import 'package:flutter/material.dart';
import 'package:fl_chart/fl_chart.dart';
import '../../config/theme.dart';
import '../../services/api_service.dart';

class OwnerDashboardScreen extends StatefulWidget {
  const OwnerDashboardScreen({super.key});

  @override
  State<OwnerDashboardScreen> createState() => _OwnerDashboardScreenState();
}

class _OwnerDashboardScreenState extends State<OwnerDashboardScreen> {
  final ApiService _api = ApiService();
  String _selectedPeriod = 'today';
  bool _isLoading = true;

  // Dashboard data
  Map<String, dynamic> _summary = {};
  List<dynamic> _hourlySales = [];
  List<dynamic> _salesByPayment = [];
  List<dynamic> _topProducts = [];
  List<dynamic> _recentOrders = [];
  Map<String, dynamic> _attendance = {};

  @override
  void initState() {
    super.initState();
    _loadDashboard();
  }

  Future<void> _loadDashboard() async {
    setState(() => _isLoading = true);

    try {
      final response = await _api.get(
        '/owner/dashboard',
        queryParams: {'period': _selectedPeriod},
      );
      if (response.statusCode == 200) {
        setState(() {
          _summary = response.data['summary'] ?? {};
          _hourlySales = response.data['hourly_sales'] ?? [];
          _salesByPayment = response.data['sales_by_payment'] ?? [];
          _topProducts = response.data['top_products'] ?? [];
          _recentOrders = response.data['recent_orders'] ?? [];
          _attendance = response.data['attendance'] ?? {};
        });
      }
    } catch (e) {
      debugPrint('Dashboard load error: $e');
    }

    setState(() => _isLoading = false);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: RefreshIndicator(
        onRefresh: _loadDashboard,
        child: _isLoading
            ? const Center(child: CircularProgressIndicator())
            : SingleChildScrollView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // Period Selector
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      child: Row(
                        children: [
                          _buildPeriodChip('today', 'Hari Ini'),
                          const SizedBox(width: 8),
                          _buildPeriodChip('week', 'Minggu Ini'),
                          const SizedBox(width: 8),
                          _buildPeriodChip('month', 'Bulan Ini'),
                          const SizedBox(width: 8),
                          _buildPeriodChip('year', 'Tahun Ini'),
                        ],
                      ),
                    ),

                    const SizedBox(height: 20),

                    // Stats Cards
                    _buildSummaryCards(),

                    const SizedBox(height: 24),

                    // Sales Chart
                    _buildSalesChart(),

                    const SizedBox(height: 24),

                    // Payment Breakdown
                    _buildPaymentBreakdown(),

                    const SizedBox(height: 24),

                    // Top Products
                    _buildTopProducts(),

                    const SizedBox(height: 24),

                    // Recent Transactions
                    _buildRecentTransactions(),

                    const SizedBox(height: 80),
                  ],
                ),
              ),
      ),
    );
  }

  Widget _buildPeriodChip(String value, String label) {
    final isSelected = _selectedPeriod == value;

    return GestureDetector(
      onTap: () {
        setState(() => _selectedPeriod = value);
        _loadDashboard();
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        decoration: BoxDecoration(
          color: isSelected ? AppTheme.primaryColor : AppTheme.bgCard,
          borderRadius: BorderRadius.circular(20),
        ),
        child: Text(
          label,
          style: TextStyle(
            color: isSelected ? Colors.white : AppTheme.textMuted,
            fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal,
          ),
        ),
      ),
    );
  }

  Widget _buildSummaryCards() {
    final totalSales = (_summary['total_sales'] ?? 0).toDouble();
    final totalOrders = _summary['total_orders'] ?? 0;
    final avgOrder = (_summary['average_order'] ?? 0).toDouble();
    final totalItems = _summary['total_items'] ?? 0;
    final presentToday = _attendance['present_today'] ?? 0;
    final totalEmployees = _attendance['total_employees'] ?? 0;

    return Column(
      children: [
        Row(
          children: [
            Expanded(
              child: _buildStatCard(
                title: 'Penjualan',
                value: 'Rp ${_formatCurrency(totalSales)}',
                icon: Icons.trending_up,
                color: AppTheme.success,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _buildStatCard(
                title: 'Transaksi',
                value: '$totalOrders',
                icon: Icons.receipt_long,
                color: AppTheme.primaryColor,
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: _buildStatCard(
                title: 'Rata-rata',
                value: 'Rp ${_formatCurrency(avgOrder)}',
                icon: Icons.analytics,
                color: AppTheme.info,
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _buildStatCard(
                title: 'Karyawan Hadir',
                value: '$presentToday / $totalEmployees',
                icon: Icons.people,
                color: AppTheme.warning,
              ),
            ),
          ],
        ),
      ],
    );
  }

  Widget _buildStatCard({
    required String title,
    required String value,
    required IconData icon,
    required Color color,
    String? trend,
  }) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: AppTheme.bgCard,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: color.withOpacity(0.2),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(icon, color: color, size: 20),
              ),
              if (trend != null) ...[
                const Spacer(),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 6,
                    vertical: 2,
                  ),
                  decoration: BoxDecoration(
                    color: AppTheme.success.withOpacity(0.2),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Text(
                    trend,
                    style: TextStyle(
                      color: AppTheme.success,
                      fontSize: 11,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ],
            ],
          ),
          const SizedBox(height: 12),
          Text(
            value,
            style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 4),
          Text(
            title,
            style: TextStyle(color: AppTheme.textMuted, fontSize: 13),
          ),
        ],
      ),
    );
  }

  Widget _buildSalesChart() {
    if (_hourlySales.isEmpty) {
      return _buildEmptySection(
        'Grafik Penjualan per Jam',
        'Belum ada data penjualan',
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Grafik Penjualan per Jam',
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
        ),
        const SizedBox(height: 16),
        Container(
          height: 200,
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: AppTheme.bgCard,
            borderRadius: BorderRadius.circular(16),
          ),
          child: BarChart(
            BarChartData(
              alignment: BarChartAlignment.spaceAround,
              maxY:
                  _hourlySales
                      .map((e) => (e['total'] ?? 0).toDouble())
                      .reduce((a, b) => a > b ? a : b) *
                  1.2,
              barTouchData: BarTouchData(
                enabled: true,
                touchTooltipData: BarTouchTooltipData(
                  getTooltipItem: (group, groupIndex, rod, rodIndex) {
                    return BarTooltipItem(
                      'Rp ${_formatCurrency(rod.toY)}',
                      TextStyle(color: Colors.white, fontSize: 12),
                    );
                  },
                ),
              ),
              titlesData: FlTitlesData(
                show: true,
                bottomTitles: AxisTitles(
                  sideTitles: SideTitles(
                    showTitles: true,
                    getTitlesWidget: (value, meta) {
                      if (value.toInt() < _hourlySales.length) {
                        return Padding(
                          padding: const EdgeInsets.only(top: 8),
                          child: Text(
                            '${_hourlySales[value.toInt()]['hour']}',
                            style: TextStyle(
                              fontSize: 10,
                              color: AppTheme.textMuted,
                            ),
                          ),
                        );
                      }
                      return const SizedBox();
                    },
                  ),
                ),
                leftTitles: const AxisTitles(
                  sideTitles: SideTitles(showTitles: false),
                ),
                topTitles: const AxisTitles(
                  sideTitles: SideTitles(showTitles: false),
                ),
                rightTitles: const AxisTitles(
                  sideTitles: SideTitles(showTitles: false),
                ),
              ),
              gridData: const FlGridData(show: false),
              borderData: FlBorderData(show: false),
              barGroups: _hourlySales.asMap().entries.map((entry) {
                return BarChartGroupData(
                  x: entry.key,
                  barRods: [
                    BarChartRodData(
                      toY: (entry.value['total'] ?? 0).toDouble(),
                      gradient: AppTheme.primaryGradient,
                      width: 16,
                      borderRadius: const BorderRadius.vertical(
                        top: Radius.circular(4),
                      ),
                    ),
                  ],
                );
              }).toList(),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildPaymentBreakdown() {
    if (_salesByPayment.isEmpty) {
      return _buildEmptySection('Metode Pembayaran', 'Belum ada data');
    }

    final total = _salesByPayment
        .map((e) => (e['total'] ?? 0).toDouble())
        .fold(0.0, (a, b) => a + b);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Metode Pembayaran',
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
        ),
        const SizedBox(height: 16),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: AppTheme.bgCard,
            borderRadius: BorderRadius.circular(16),
          ),
          child: Column(
            children: _salesByPayment.map((item) {
              final amount = (item['total'] ?? 0).toDouble();
              final percent = total > 0 ? (amount / total * 100) : 0;
              final method = item['payment_method'] ?? 'cash';

              return Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(
                          _getPaymentLabel(method),
                          style: TextStyle(fontWeight: FontWeight.w500),
                        ),
                        Text(
                          'Rp ${_formatCurrency(amount)}',
                          style: TextStyle(fontWeight: FontWeight.bold),
                        ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Stack(
                      children: [
                        Container(
                          height: 8,
                          decoration: BoxDecoration(
                            color: AppTheme.bgDark,
                            borderRadius: BorderRadius.circular(4),
                          ),
                        ),
                        FractionallySizedBox(
                          widthFactor: percent / 100,
                          child: Container(
                            height: 8,
                            decoration: BoxDecoration(
                              gradient: _getPaymentGradient(method),
                              borderRadius: BorderRadius.circular(4),
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 2),
                    Text(
                      '${percent.toStringAsFixed(1)}%',
                      style: TextStyle(
                        fontSize: 10,
                        color: AppTheme.textMuted,
                      ),
                    ),
                  ],
                ),
              );
            }).toList(),
          ),
        ),
      ],
    );
  }

  Widget _buildTopProducts() {
    if (_topProducts.isEmpty) {
      return _buildEmptySection('Produk Terlaris', 'Belum ada penjualan');
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(
              'Produk Terlaris',
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
            ),
            Icon(Icons.star, color: AppTheme.warning, size: 20),
          ],
        ),
        const SizedBox(height: 16),
        ...(_topProducts.take(5).toList()).asMap().entries.map((entry) {
          final index = entry.key;
          final product = entry.value;

          return Container(
            margin: const EdgeInsets.only(bottom: 8),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppTheme.bgCard,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                Container(
                  width: 32,
                  height: 32,
                  decoration: BoxDecoration(
                    color: index == 0
                        ? Colors.amber
                        : index == 1
                        ? Colors.grey[400]
                        : Colors.orange[300],
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Center(
                    child: Text(
                      '${index + 1}',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        color: Colors.black87,
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        product['name'] ?? '-',
                        style: TextStyle(fontWeight: FontWeight.w600),
                      ),
                      Text(
                        '${product['total_qty'] ?? 0} terjual',
                        style: TextStyle(
                          fontSize: 12,
                          color: AppTheme.textMuted,
                        ),
                      ),
                    ],
                  ),
                ),
                Text(
                  'Rp ${_formatCurrency((product['total_revenue'] ?? 0).toDouble())}',
                  style: TextStyle(
                    fontWeight: FontWeight.w600,
                    color: AppTheme.success,
                  ),
                ),
              ],
            ),
          );
        }),
      ],
    );
  }

  Widget _buildRecentTransactions() {
    if (_recentOrders.isEmpty) {
      return _buildEmptySection('Transaksi Terbaru', 'Belum ada transaksi');
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text('Transaksi Terbaru',
          style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold),
        ),
        const SizedBox(height: 16),
        ...(_recentOrders.take(5)).map((order) {
          return Container(
            margin: const EdgeInsets.only(bottom: 8),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: AppTheme.bgCard,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: AppTheme.primaryColor.withOpacity(0.2),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Icon(
                    Icons.receipt_long,
                    color: AppTheme.primaryColor,
                    size: 20,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        order['order_number'] ?? '-',
                        style: TextStyle(fontWeight: FontWeight.w600),
                      ),
                      Text(
                        order['created_at'] != null
                            ? _formatDateTime(
                                DateTime.tryParse(order['created_at']),
                              )
                            : '-',
                        style: TextStyle(
                          fontSize: 12,
                          color: AppTheme.textMuted,
                        ),
                      ),
                    ],
                  ),
                ),
                Column(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    Text(
                      'Rp ${_formatCurrency((order['total'] ?? 0).toDouble())}',
                      style: TextStyle(fontWeight: FontWeight.w600),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 6,
                        vertical: 2,
                      ),
                      decoration: BoxDecoration(
                        color: AppTheme.success.withOpacity(0.2),
                        borderRadius: BorderRadius.circular(4),
                      ),
                      child: Text(
                        (order['payment_method'] ?? 'cash')
                            .toString()
                            .toUpperCase(),
                        style: TextStyle(
                          fontSize: 10,
                          color: AppTheme.success,
                        ),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          );
        }),
      ],
    );
  }

  Widget _buildEmptySection(String title, String message) {
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        color: AppTheme.bgCard,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        children: [
          Text(
            title,
            style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 20),
          Icon(
            Icons.inbox_outlined,
            size: 48,
            color: AppTheme.textMuted.withOpacity(0.5),
          ),
          const SizedBox(height: 8),
          Text(message, style: TextStyle(color: AppTheme.textMuted)),
        ],
      ),
    );
  }

  String _formatCurrency(double amount) {
    return amount
        .toStringAsFixed(0)
        .replaceAllMapped(
          RegExp(r'(\d{1,3})(?=(\d{3})+(?!\d))'),
          (Match m) => '${m[1]}.',
        );
  }

  String _formatDateTime(DateTime? dt) {
    if (dt == null) return '-';
    return '${dt.day.toString().padLeft(2, '0')}/${dt.month.toString().padLeft(2, '0')} ${dt.hour.toString().padLeft(2, '0')}:${dt.minute.toString().padLeft(2, '0')}';
  }

  String _getPaymentLabel(String method) {
    switch (method) {
      case 'cash':
        return 'Tunai';
      case 'qris':
        return 'QRIS';
      case 'card':
        return 'Kartu';
      case 'transfer':
        return 'Transfer';
      default:
        return method.toUpperCase();
    }
  }

  LinearGradient _getPaymentGradient(String method) {
    switch (method) {
      case 'cash':
        return const LinearGradient(
          colors: [Color(0xFF22C55E), Color(0xFF10B981)],
        );
      case 'qris':
        return const LinearGradient(
          colors: [Color(0xFF6366F1), Color(0xFF8B5CF6)],
        );
      case 'card':
        return const LinearGradient(
          colors: [Color(0xFFF59E0B), Color(0xFFF97316)],
        );
      case 'transfer':
        return const LinearGradient(
          colors: [Color(0xFF3B82F6), Color(0xFF0EA5E9)],
        );
      default:
        return AppTheme.primaryGradient;
    }
  }
}
