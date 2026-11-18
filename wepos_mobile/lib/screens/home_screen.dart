import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../config/theme.dart';
import '../providers/auth_provider.dart';
import 'pos/pos_screen.dart';
import 'owner/owner_home_screen.dart';

class HomeScreen extends StatelessWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final role = auth.user?.role?.toLowerCase() ?? 'cashier';

    // Different screens based on role
    if (role == 'owner' || role == 'manager' || role == 'admin') {
      return const OwnerHomeScreen();
    } else {
      // Cashier - only POS
      return const PosScreen();
    }
  }
}
