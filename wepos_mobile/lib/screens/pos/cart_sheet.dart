import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../config/theme.dart';
import '../../providers/pos_provider.dart';
import '../../services/print_service.dart';
import '../../services/sync_service.dart';
import '../../models/order.dart';

class CartSheet extends StatefulWidget {
  const CartSheet({super.key});

  @override
  State<CartSheet> createState() => _CartSheetState();
}

class _CartSheetState extends State<CartSheet> {
  String _paymentMethod = 'cash';
  bool _isProcessing = false;
  final TextEditingController _paidAmountController = TextEditingController();
  String _orderType = 'dine_in';

  // Quick cash buttons
  final List<int> _quickCashAmounts = [
    50000,
    100000,
    150000,
    200000,
    250000,
    300000,
  ];

  double get _paidAmount {
    final text = _paidAmountController.text
        .replaceAll('.', '')
        .replaceAll(',', '');
    return double.tryParse(text) ?? 0;
  }

  double get _change {
    final pos = context.read<PosProvider>();
    return _paidAmount - pos.cartTotal;
  }

  @override
  void initState() {
    super.initState();
    // Set default paid amount to total
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final pos = context.read<PosProvider>();
      _paidAmountController.text = _formatCurrency(pos.cartTotal);
    });
  }

  @override
  void dispose() {
    _paidAmountController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final pos = context.watch<PosProvider>();
    final isLandscape =
        MediaQuery.of(context).orientation == Orientation.landscape;

    return Container(
      height: MediaQuery.of(context).size.height * (isLandscape ? 0.95 : 0.9),
      decoration: const BoxDecoration(
        color: AppTheme.bgDark,
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      child: Column(
        children: [
          // Handle
          Container(
            margin: const EdgeInsets.only(top: 12),
            width: 40,
            height: 4,
            decoration: BoxDecoration(
              color: AppTheme.textMuted,
              borderRadius: BorderRadius.circular(2),
            ),
          ),

          // Header
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Row(
                  children: [
                    Icon(
                      Icons.shopping_cart,
                      color: AppTheme.primaryColor,
                    ),
                    const SizedBox(width: 8),
                    Text(
                      'Checkout (${pos.cartItemCount} item)',
                      style: TextStyle(
                        fontSize: 18,
                        fontWeight: FontWeight.bold,
                      ),
                    ),
                  ],
                ),
                Row(
                  children: [
                    // Sync indicator
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 4,
                      ),
                      decoration: BoxDecoration(
                        color: SyncService().isOnline
                            ? AppTheme.success.withOpacity(0.2)
                            : AppTheme.warning.withOpacity(0.2),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Container(
                            width: 6,
                            height: 6,
                            decoration: BoxDecoration(
                              color: SyncService().isOnline
                                  ? AppTheme.success
                                  : AppTheme.warning,
                              shape: BoxShape.circle,
                            ),
                          ),
                          const SizedBox(width: 4),
                          Text(
                            SyncService().isOnline ? 'Online' : 'Offline',
                            style: TextStyle(
                              color: SyncService().isOnline
                                  ? AppTheme.success
                                  : AppTheme.warning,
                              fontSize: 10,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    TextButton(
                      onPressed: () {
                        pos.clearCart();
                        Navigator.pop(context);
                      },
                      child: Text('Hapus',
                        style: TextStyle(color: AppTheme.danger),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),

          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  // Order Type
                  Row(
                    children: [
                      _buildOrderTypeButton(
                        'dine_in',
                        'Dine In',
                        Icons.restaurant,
                      ),
                      const SizedBox(width: 8),
                      _buildOrderTypeButton(
                        'takeaway',
                        'Take Away',
                        Icons.shopping_bag,
                      ),
                      const SizedBox(width: 8),
                      _buildOrderTypeButton(
                        'delivery',
                        'Delivery',
                        Icons.delivery_dining,
                      ),
                    ],
                  ),

                  const SizedBox(height: 16),

                  // Cart Items
                  Text('Pesanan',
                    style: TextStyle(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 8),
                  ...pos.cart.map((item) => _buildCartItem(item, pos)),

                  const SizedBox(height: 20),

                  // Payment Method
                  Text('Metode Pembayaran',
                    style: TextStyle(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      _buildPaymentOption('cash', 'Tunai', Icons.money),
                      const SizedBox(width: 8),
                      _buildPaymentOption('qris', 'QRIS', Icons.qr_code),
                      const SizedBox(width: 8),
                      _buildPaymentOption('card', 'Kartu', Icons.credit_card),
                      const SizedBox(width: 8),
                      _buildPaymentOption(
                        'transfer',
                        'Transfer',
                        Icons.account_balance,
                      ),
                    ],
                  ),

                  // Cash Input - only for cash payment
                  if (_paymentMethod == 'cash') ...[
                    const SizedBox(height: 20),
                    Text('Nominal Pembayaran',
                      style: TextStyle(fontWeight: FontWeight.bold),
                    ),
                    const SizedBox(height: 12),

                    // Quick cash buttons
                    Wrap(
                      spacing: 8,
                      runSpacing: 8,
                      children: _quickCashAmounts.map((amount) {
                        final isSelected = _paidAmount == amount.toDouble();
                        return GestureDetector(
                          onTap: () {
                            _paidAmountController.text = _formatCurrency(
                              amount.toDouble(),
                            );
                            setState(() {});
                          },
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 16,
                              vertical: 10,
                            ),
                            decoration: BoxDecoration(
                              color: isSelected
                                  ? AppTheme.primaryColor
                                  : AppTheme.bgCard,
                              borderRadius: BorderRadius.circular(10),
                              border: Border.all(
                                color: isSelected
                                    ? AppTheme.primaryColor
                                    : AppTheme.bgCardLight,
                              ),
                            ),
                            child: Text(
                              'Rp ${_formatCurrency(amount.toDouble())}',
                              style: TextStyle(
                                color: isSelected
                                    ? Colors.white
                                    : AppTheme.textSecondary,
                                fontWeight: FontWeight.w600,
                                fontSize: 13,
                              ),
                            ),
                          ),
                        );
                      }).toList(),
                    ),

                    const SizedBox(height: 12),

                    // Custom amount input
                    TextField(
                      controller: _paidAmountController,
                      keyboardType: TextInputType.number,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      decoration: InputDecoration(
                        prefixText: 'Rp ',
                        prefixStyle: TextStyle(
                          color: AppTheme.textSecondary,
                          fontWeight: FontWeight.bold,
                        ),
                        hintText: 'Masukkan nominal',
                        filled: true,
                        fillColor: AppTheme.bgCard,
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(12),
                          borderSide: BorderSide.none,
                        ),
                        contentPadding: const EdgeInsets.symmetric(
                          horizontal: 16,
                          vertical: 16,
                        ),
                      ),
                      style: TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                      ),
                      onChanged: (_) => setState(() {}),
                    ),

                    // Change calculation
                    if (_paidAmount > 0) ...[
                      const SizedBox(height: 12),
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: _change >= 0
                              ? AppTheme.success.withOpacity(0.15)
                              : AppTheme.danger.withOpacity(0.15),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              _change >= 0 ? 'Kembalian' : 'Kurang',
                              style: TextStyle(
                                color: _change >= 0
                                    ? AppTheme.success
                                    : AppTheme.danger,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            Text(
                              'Rp ${_formatCurrency(_change.abs())}',
                              style: TextStyle(
                                color: _change >= 0
                                    ? AppTheme.success
                                    : AppTheme.danger,
                                fontWeight: FontWeight.bold,
                                fontSize: 18,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ],

                  const SizedBox(height: 100), // Space for bottom summary
                ],
              ),
            ),
          ),

          // Bottom Summary
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: AppTheme.bgCard,
              borderRadius: const BorderRadius.vertical(
                top: Radius.circular(24),
              ),
              boxShadow: [
                BoxShadow(
                  color: Colors.black.withOpacity(0.2),
                  blurRadius: 10,
                  offset: const Offset(0, -4),
                ),
              ],
            ),
            child: SafeArea(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  _buildSummaryRow('Subtotal', pos.cartSubtotal),
                  const SizedBox(height: 4),
                  _buildSummaryRow('Pajak (10%)', pos.cartTax),
                  Divider(color: AppTheme.bgCardLight, height: 16),
                  _buildSummaryRow('Total', pos.cartTotal, isTotal: true),
                  const SizedBox(height: 16),

                  // Checkout Button
                  SizedBox(
                    width: double.infinity,
                    height: 56,
                    child: ElevatedButton(
                      onPressed:
                          _isProcessing ||
                              (_paymentMethod == 'cash' && _change < 0)
                          ? null
                          : _checkout,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: AppTheme.success,
                        disabledBackgroundColor: AppTheme.bgCardLight,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(16),
                        ),
                      ),
                      child: _isProcessing
                          ? const SizedBox(
                              width: 24,
                              height: 24,
                              child: CircularProgressIndicator(
                                color: Colors.white,
                                strokeWidth: 2,
                              ),
                            )
                          : Row(
                              mainAxisAlignment: MainAxisAlignment.center,
                              children: [
                                Icon(Icons.check_circle, size: 22),
                                const SizedBox(width: 8),
                                Text(
                                  'Bayar Rp ${_formatCurrency(pos.cartTotal)}',
                                  style: TextStyle(
                                    fontSize: 16,
                                    fontWeight: FontWeight.bold,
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
        ],
      ),
    );
  }

  Widget _buildOrderTypeButton(String value, String label, IconData icon) {
    final isSelected = _orderType == value;
    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _orderType = value),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 12),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgCard,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isSelected ? Colors.transparent : AppTheme.bgCardLight,
            ),
          ),
          child: Column(
            children: [
              Icon(
                icon,
                color: isSelected ? Colors.white : AppTheme.textMuted,
                size: 20,
              ),
              const SizedBox(height: 4),
              Text(
                label,
                style: TextStyle(
                  color: isSelected ? Colors.white : AppTheme.textMuted,
                  fontSize: 11,
                  fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildCartItem(dynamic item, PosProvider pos) {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppTheme.bgCard,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.product.name,
                  style: TextStyle(fontWeight: FontWeight.w600),
                ),
                Text(
                  'Rp ${_formatCurrency(item.product.price)} x ${item.quantity}',
                  style: TextStyle(
                    fontSize: 12,
                    color: AppTheme.textMuted,
                  ),
                ),
              ],
            ),
          ),
          Row(
            children: [
              IconButton(
                icon: Icon(Icons.remove_circle_outline, size: 22),
                color: AppTheme.textMuted,
                onPressed: () =>
                    pos.updateQuantity(item.product.id, item.quantity - 1),
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints(minWidth: 36, minHeight: 36),
              ),
              Container(
                width: 32,
                alignment: Alignment.center,
                child: Text(
                  '${item.quantity}',
                  style: TextStyle(fontWeight: FontWeight.bold),
                ),
              ),
              IconButton(
                icon: Icon(Icons.add_circle, size: 22),
                color: AppTheme.primaryColor,
                onPressed: () =>
                    pos.updateQuantity(item.product.id, item.quantity + 1),
                padding: EdgeInsets.zero,
                constraints: const BoxConstraints(minWidth: 36, minHeight: 36),
              ),
            ],
          ),
          const SizedBox(width: 8),
          SizedBox(
            width: 80,
            child: Text(
              'Rp ${_formatCurrency(item.subtotal)}',
              textAlign: TextAlign.right,
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildPaymentOption(String value, String label, IconData icon) {
    final isSelected = _paymentMethod == value;

    return Expanded(
      child: GestureDetector(
        onTap: () => setState(() => _paymentMethod = value),
        child: Container(
          padding: const EdgeInsets.symmetric(vertical: 14),
          decoration: BoxDecoration(
            gradient: isSelected ? AppTheme.primaryGradient : null,
            color: isSelected ? null : AppTheme.bgCard,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: isSelected ? Colors.transparent : AppTheme.bgCardLight,
              width: 1.5,
            ),
          ),
          child: Column(
            children: [
              Icon(icon, color: isSelected ? Colors.white : AppTheme.textMuted),
              const SizedBox(height: 4),
              Text(
                label,
                style: TextStyle(
                  color: isSelected ? Colors.white : AppTheme.textMuted,
                  fontSize: 11,
                  fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildSummaryRow(String label, double amount, {bool isTotal = false}) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          label,
          style: TextStyle(
            color: isTotal ? Colors.white : AppTheme.textMuted,
            fontWeight: isTotal ? FontWeight.bold : FontWeight.normal,
            fontSize: isTotal ? 16 : 14,
          ),
        ),
        Text(
          'Rp ${_formatCurrency(amount)}',
          style: TextStyle(
            fontWeight: FontWeight.bold,
            fontSize: isTotal ? 20 : 14,
            color: isTotal ? AppTheme.success : null,
          ),
        ),
      ],
    );
  }

  Future<void> _checkout() async {
    setState(() => _isProcessing = true);

    final pos = context.read<PosProvider>();
    final amountPaid = _paymentMethod == 'cash' ? _paidAmount : pos.cartTotal;
    final order = await pos.checkout(_paymentMethod, amountPaid: amountPaid);

    setState(() => _isProcessing = false);

    if (order != null && mounted) {
      // Auto-print if enabled
      if (PrintService().autoPrint && PrintService().isPrinterConnected) {
        await PrintService().printReceipt(order);
      }

      Navigator.pop(context);
      _showSuccessDialog(order);
    }
  }

  void _showSuccessDialog(Order order) {
    final change = _paymentMethod == 'cash' ? (_paidAmount - order.total) : 0.0;

    showDialog(
      context: context,
      barrierDismissible: false,
      builder: (context) => AlertDialog(
        backgroundColor: AppTheme.bgCard,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 80,
              height: 80,
              decoration: const BoxDecoration(
                gradient: AppTheme.successGradient,
                shape: BoxShape.circle,
              ),
              child: Icon(Icons.check, color: Colors.white, size: 40),
            ),
            const SizedBox(height: 20),
            Text('Pembayaran Berhasil!',
              style: TextStyle(fontSize: 20, fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 8),
            Text(
              order.orderNumber,
              style: TextStyle(color: AppTheme.textMuted),
            ),
            const SizedBox(height: 16),
            Text(
              'Rp ${_formatCurrency(order.total)}',
              style: TextStyle(
                fontSize: 28,
                fontWeight: FontWeight.bold,
                color: AppTheme.success,
              ),
            ),
            if (_paymentMethod == 'cash' && change > 0) ...[
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.symmetric(
                  horizontal: 16,
                  vertical: 8,
                ),
                decoration: BoxDecoration(
                  color: AppTheme.info.withOpacity(0.2),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.money, size: 18, color: AppTheme.info),
                    const SizedBox(width: 8),
                    Text(
                      'Kembalian: Rp ${_formatCurrency(change)}',
                      style: TextStyle(
                        color: AppTheme.info,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                ),
              ),
            ],
            const SizedBox(height: 12),
            // Status indicator based on actual sync status
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
              decoration: BoxDecoration(
                color: order.isSynced
                    ? AppTheme.success.withOpacity(0.2)
                    : AppTheme.warning.withOpacity(0.2),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    order.isSynced ? Icons.cloud_done : Icons.cloud_off,
                    size: 16,
                    color: order.isSynced ? AppTheme.success : AppTheme.warning,
                  ),
                  const SizedBox(width: 6),
                  Text(
                    order.isSynced
                        ? 'Tersimpan ke server'
                        : 'Offline - akan sync nanti',
                    style: TextStyle(
                      fontSize: 12,
                      color: order.isSynced
                          ? AppTheme.success
                          : AppTheme.warning,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
        actions: [
          TextButton.icon(
            onPressed: () async {
              await PrintService().printReceipt(order);
              if (context.mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(
                    content: Text('Mencetak nota...'),
                    backgroundColor: AppTheme.info,
                  ),
                );
              }
            },
            icon: Icon(Icons.print, size: 18),
            label: Text('Cetak'),
          ),
          ElevatedButton(
            onPressed: () => Navigator.pop(context),
            style: ElevatedButton.styleFrom(
              backgroundColor: AppTheme.primaryColor,
            ),
            child: Text('Selesai'),
          ),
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
}
