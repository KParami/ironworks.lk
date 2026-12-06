import 'package:material_ui/material_ui.dart';

/// Built-in palette = OD-04 direction (proposed 2026-12-07): industrial orange, charcoal, light grey, white.
/// The published theme from /config overrides these tokens (IW-027).
/// Large text and touch targets for outdoor use and low-end phones (UX-01, UX5-04).
class AppTheme {
  const AppTheme._();

  static const Color charcoal = Color(0xFF2B2D31);
  static const Color orange = Color(0xFFC2410C); // 5.2:1 with white text (WCAG AA)
  static const Color lightGrey = Color(0xFFF3F4F6);

  /// Light theme; [tokens] are the published colours (validated for contrast on the server, BRAND-02).
  static ThemeData light([Map<String, String> tokens = const {}]) =>
      _build(_apply(ColorScheme.fromSeed(seedColor: orange, primary: charcoal, secondary: orange), tokens), _hex(tokens['background']) ?? lightGrey);

  static ThemeData dark([Map<String, String> tokens = const {}]) => _build(_apply(
      ColorScheme.fromSeed(seedColor: orange, brightness: Brightness.dark, primary: const Color(0xFFFB923C), secondary: const Color(0xFFD1D5DB)),
      tokens), _hex(tokens['background']));

  static Color? _hex(String? v) => v == null ? null : Color(int.parse('FF${v.substring(1)}', radix: 16));

  /// Only the brand tokens change; error/status colours stay Material defaults so their meaning never shifts.
  static ColorScheme _apply(ColorScheme base, Map<String, String> t) => base.copyWith(
        primary: _hex(t['primary']),
        onPrimary: _hex(t['on_primary']),
        secondary: _hex(t['secondary']),
        onSecondary: _hex(t['on_secondary']),
        surface: _hex(t['surface']),
        onSurface: _hex(t['on_surface']),
      );

  static ThemeData _build(ColorScheme scheme, [Color? background]) {
    return ThemeData(
      colorScheme: scheme,
      scaffoldBackgroundColor: background,
      useMaterial3: true,
      visualDensity: VisualDensity.standard,
      inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder()),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(minimumSize: const Size(64, 52), textStyle: const TextStyle(fontSize: 17)),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(minimumSize: const Size(64, 52), textStyle: const TextStyle(fontSize: 17)),
      ),
    );
  }
}
