import 'package:flutter/material.dart';
import '../config/theme.dart';

/// A helper class that provides theme-aware colors based on current brightness.
/// Use this inside build methods where you have access to context.
class ThemeHelper {
  final BuildContext context;

  ThemeHelper(this.context);

  bool get isDark => Theme.of(context).brightness == Brightness.dark;

  // Background colors
  Color get background => isDark ? AppTheme.bgDark : AppTheme.bgDarkLight;
  Color get card => isDark ? AppTheme.bgCard : AppTheme.bgCardLightMode;
  Color get cardAlt =>
      isDark ? AppTheme.bgCardLight : AppTheme.bgCardLightModeAlt;

  // Text colors
  Color get textPrimary =>
      isDark ? AppTheme.textPrimary : AppTheme.textPrimaryLight;
  Color get textSecondary =>
      isDark ? AppTheme.textSecondary : AppTheme.textSecondaryLight;
  Color get textMuted => isDark ? AppTheme.textMuted : AppTheme.textMutedLight;

  // Divider color
  Color get divider => isDark ? AppTheme.bgCardLight : Colors.grey.shade300;

  // Input fill color
  Color get inputFill =>
      isDark ? AppTheme.bgCardLight : AppTheme.bgCardLightModeAlt;
}

/// Extension on BuildContext for easy theme helper access
extension ThemeHelperExtension on BuildContext {
  ThemeHelper get theme => ThemeHelper(this);
}
