import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../config/theme.dart';
import '../../providers/auth_provider.dart';
import 'dashboard_screen.dart';
import 'sales_report_screen.dart';
import 'attendance_report_screen.dart';
import 'shift_management_screen.dart';
import 'employee_management_screen.dart';
import 'expense_management_screen.dart';
import 'product_management_screen.dart';

class OwnerHomeScreen extends StatefulWidget {
  const OwnerHomeScreen({super.key});

  @override
  State<OwnerHomeScreen> createState() => _OwnerHomeScreenState();
}

class _OwnerHomeScreenState extends State<OwnerHomeScreen> {
  int _selectedIndex = 0;

  final List<_NavItem> _navItems = [
    _NavItem(
      icon: Icons.dashboard,
      label: 'Dashboard',
      screen: const OwnerDashboardScreen(),
    ),
    _NavItem(
      icon: Icons.bar_chart,
      label: 'Penjualan',
      screen: const SalesReportScreen(),
    ),
    _NavItem(
      icon: Icons.inventory_2,
      label: 'Produk',
      screen: const ProductManagementScreen(),
    ),
    _NavItem(
      icon: Icons.money_off,
      label: 'Pengeluaran',
      screen: const ExpenseManagementScreen(),
    ),
    _NavItem(
      icon: Icons.people,
      label: 'Kehadiran',
      screen: const AttendanceReportScreen(),
    ),
    _NavItem(
      icon: Icons.badge,
      label: 'Karyawan',
      screen: const EmployeeManagementScreen(),
    ),
    _NavItem(
      icon: Icons.schedule,
      label: 'Shift',
      screen: const ShiftManagementScreen(),
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final isLandscape =
        MediaQuery.of(context).orientation == Orientation.landscape;

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            Container(
              width: 36,
              height: 36,
              decoration: BoxDecoration(
                gradient: AppTheme.primaryGradient,
                borderRadius: BorderRadius.circular(8),
              ),
              child: const Center(
                child: Text(
                  'W',
                  style: TextStyle(
                    color: Colors.white,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('WePOS Manager', style: TextStyle(fontSize: 16)),
                  Text(
                    auth.user?.name ?? 'User',
                    style: TextStyle(
                      fontSize: 11,
                      color: AppTheme.textMuted,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
              ),
            ),
          ],
        ),
        actions: [
          IconButton(
            icon: Icon(Icons.logout),
            onPressed: () => _confirmLogout(context, auth),
          ),
        ],
      ),
      drawer: isLandscape ? null : _buildDrawer(auth),
      body: isLandscape ? _buildLandscapeLayout() : _buildPortraitLayout(),
      bottomNavigationBar: isLandscape ? null : _buildBottomNav(),
    );
  }

  Widget _buildPortraitLayout() {
    return _navItems[_selectedIndex].screen;
  }

  Widget _buildLandscapeLayout() {
    return Row(
      children: [
        // Side navigation rail
        NavigationRail(
          backgroundColor: AppTheme.bgCard,
          selectedIndex: _selectedIndex,
          onDestinationSelected: (index) =>
              setState(() => _selectedIndex = index),
          labelType: NavigationRailLabelType.all,
          destinations: _navItems
              .map(
                (item) => NavigationRailDestination(
                  icon: Icon(item.icon),
                  label: Text(item.label),
                ),
              )
              .toList(),
        ),
        VerticalDivider(width: 1, color: AppTheme.bgCardLight),
        // Content
        Expanded(child: _navItems[_selectedIndex].screen),
      ],
    );
  }

  Widget _buildBottomNav() {
    return Container(
      decoration: BoxDecoration(
        color: AppTheme.bgCard,
        boxShadow: [
          BoxShadow(
            color: Colors.black.withOpacity(0.2),
            blurRadius: 10,
            offset: const Offset(0, -2),
          ),
        ],
      ),
      child: SafeArea(
        child: BottomNavigationBar(
          currentIndex: _selectedIndex,
          onTap: (index) => setState(() => _selectedIndex = index),
          type: BottomNavigationBarType.fixed,
          backgroundColor: Colors.transparent,
          elevation: 0,
          selectedItemColor: AppTheme.primaryColor,
          unselectedItemColor: AppTheme.textMuted,
          items: _navItems
              .map(
                (item) => BottomNavigationBarItem(
                  icon: Icon(item.icon),
                  label: item.label,
                ),
              )
              .toList(),
        ),
      ),
    );
  }

  Widget _buildDrawer(AuthProvider auth) {
    return Drawer(
      backgroundColor: AppTheme.bgDark,
      child: SafeArea(
        child: Column(
          children: [
            // Header
            Container(
              padding: const EdgeInsets.all(20),
              decoration: const BoxDecoration(
                gradient: AppTheme.primaryGradient,
              ),
              child: Row(
                children: [
                  CircleAvatar(
                    radius: 30,
                    backgroundColor: Colors.white,
                    child: Text(
                      (auth.user?.name ?? 'U')[0].toUpperCase(),
                      style: TextStyle(
                        fontSize: 24,
                        fontWeight: FontWeight.bold,
                        color: AppTheme.primaryColor,
                      ),
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          auth.user?.name ?? 'User',
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 18,
                            fontWeight: FontWeight.bold,
                          ),
                        ),
                        Text(
                          auth.user?.role?.toUpperCase() ?? 'OWNER',
                          style: TextStyle(
                            color: Colors.white.withOpacity(0.8),
                            fontSize: 12,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),

            // Menu items
            Expanded(
              child: ListView(
                padding: const EdgeInsets.all(8),
                children: [
                  ..._navItems.asMap().entries.map(
                    (entry) => _buildDrawerItem(
                      icon: entry.value.icon,
                      label: entry.value.label,
                      isSelected: _selectedIndex == entry.key,
                      onTap: () {
                        setState(() => _selectedIndex = entry.key);
                        Navigator.pop(context);
                      },
                    ),
                  ),
                  Divider(color: AppTheme.bgCardLight),
                  _buildDrawerItem(
                    icon: Icons.logout,
                    label: 'Logout',
                    isSelected: false,
                    onTap: () {
                      Navigator.pop(context);
                      _confirmLogout(context, auth);
                    },
                    isDestructive: true,
                  ),
                ],
              ),
            ),

            // Version
            Padding(
              padding: const EdgeInsets.all(16),
              child: Text(
                'WePOS Mobile v1.0.0',
                style: TextStyle(color: AppTheme.textMuted, fontSize: 12),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildDrawerItem({
    required IconData icon,
    required String label,
    required bool isSelected,
    required VoidCallback onTap,
    bool isDestructive = false,
  }) {
    return ListTile(
      leading: Icon(
        icon,
        color: isDestructive
            ? AppTheme.danger
            : isSelected
            ? AppTheme.primaryColor
            : AppTheme.textMuted,
      ),
      title: Text(
        label,
        style: TextStyle(
          color: isDestructive
              ? AppTheme.danger
              : isSelected
              ? AppTheme.primaryColor
              : AppTheme.textPrimary,
          fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal,
        ),
      ),
      selected: isSelected,
      selectedTileColor: AppTheme.primaryColor.withOpacity(0.1),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
      onTap: onTap,
    );
  }

  void _confirmLogout(BuildContext context, AuthProvider auth) async {
    final confirm = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: AppTheme.bgCard,
        title: Text('Logout?'),
        content: Text('Apakah Anda yakin ingin keluar?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text('Batal'),
          ),
          ElevatedButton(
            onPressed: () => Navigator.pop(context, true),
            style: ElevatedButton.styleFrom(backgroundColor: AppTheme.danger),
            child: Text('Ya, Logout'),
          ),
        ],
      ),
    );
    if (confirm == true) await auth.logout();
  }
}

class _NavItem {
  final IconData icon;
  final String label;
  final Widget screen;

  _NavItem({required this.icon, required this.label, required this.screen});
}
