import 'package:material_ui/material_ui.dart';

import 'tm_colors.dart';

/// Thème Material 3 : surfaces blanches sur fond gris clair, coins de 8 à 10 px, vert dominant.
abstract final class TmTheme {
  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(
      seedColor: TmColors.primary,
      primary: TmColors.primary,
      onPrimary: Colors.white,
      primaryContainer: TmColors.primaryDark,
      onPrimaryContainer: Colors.white,
      secondary: TmColors.primaryDark,
      secondaryContainer: TmColors.tint,
      onSecondaryContainer: TmColors.primaryDark,
      error: TmColors.error,
      errorContainer: TmColors.errorContainer,
      onErrorContainer: TmColors.onErrorContainer,
      surface: TmColors.surface,
      onSurface: TmColors.text,
      onSurfaceVariant: TmColors.textMuted,
      outline: const Color(0xFF64748B),
      outlineVariant: TmColors.outline,
    );
    final base = ThemeData(useMaterial3: true, colorScheme: scheme);
    final text = base.textTheme.apply(bodyColor: TmColors.text, displayColor: TmColors.text);
    final radius = BorderRadius.circular(8);

    return base.copyWith(
      scaffoldBackgroundColor: TmColors.background,
      textTheme: text.copyWith(
        headlineSmall: text.headlineSmall?.copyWith(fontWeight: FontWeight.w700, fontSize: 24, letterSpacing: -0.25),
        titleLarge: text.titleLarge?.copyWith(fontWeight: FontWeight.w600, fontSize: 18),
        titleMedium: text.titleMedium?.copyWith(fontWeight: FontWeight.w600, fontSize: 16),
        bodyLarge: text.bodyLarge?.copyWith(fontSize: 15),
        bodyMedium: text.bodyMedium?.copyWith(fontSize: 14),
        bodySmall: text.bodySmall?.copyWith(fontSize: 13, color: TmColors.textMuted),
        labelLarge: text.labelLarge?.copyWith(fontWeight: FontWeight.w600, fontSize: 14),
        labelMedium: text.labelMedium?.copyWith(fontWeight: FontWeight.w600, fontSize: 12),
        labelSmall: text.labelSmall?.copyWith(fontWeight: FontWeight.w600, fontSize: 12, letterSpacing: 0.1),
      ),
      appBarTheme: const AppBarTheme(
        backgroundColor: TmColors.surface,
        foregroundColor: TmColors.text,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(color: TmColors.text, fontSize: 17, fontWeight: FontWeight.w600),
        shape: Border(bottom: BorderSide(color: TmColors.outline)),
      ),
      cardTheme: CardThemeData(
        color: TmColors.surface,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(10),
          side: const BorderSide(color: TmColors.outline),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: TmColors.primary,
          foregroundColor: Colors.white,
          minimumSize: const Size(64, 48),
          shape: RoundedRectangleBorder(borderRadius: radius),
          textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: TmColors.primary,
          minimumSize: const Size(64, 48),
          side: const BorderSide(color: TmColors.outline),
          shape: RoundedRectangleBorder(borderRadius: radius),
          textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        ),
      ),
      textButtonTheme: TextButtonThemeData(style: TextButton.styleFrom(foregroundColor: TmColors.primary)),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: TmColors.surface,
        isDense: true,
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: radius,
          borderSide: const BorderSide(color: TmColors.outline),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: radius,
          borderSide: const BorderSide(color: TmColors.outline),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: radius,
          borderSide: const BorderSide(color: TmColors.primary, width: 1.5),
        ),
      ),
      chipTheme: base.chipTheme.copyWith(
        selectedColor: TmColors.primary,
        backgroundColor: TmColors.surface,
        side: const BorderSide(color: TmColors.outline),
        labelStyle: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
        secondaryLabelStyle: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600, fontSize: 13),
        checkmarkColor: Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(999)),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: TmColors.surface,
        indicatorColor: TmColors.tint,
        surfaceTintColor: Colors.transparent,
        height: 66,
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w600,
            color: states.contains(WidgetState.selected) ? TmColors.primary : TmColors.textMuted,
          ),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (states) =>
              IconThemeData(color: states.contains(WidgetState.selected) ? TmColors.primary : TmColors.textMuted),
        ),
      ),
      tabBarTheme: const TabBarThemeData(
        labelColor: TmColors.primary,
        unselectedLabelColor: TmColors.textMuted,
        indicatorColor: TmColors.primary,
        dividerColor: TmColors.outline,
        labelStyle: TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
      ),
      dividerTheme: const DividerThemeData(color: TmColors.outline, space: 1),
      snackBarTheme: const SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: TmColors.primaryDark,
      ),
    );
  }
}
