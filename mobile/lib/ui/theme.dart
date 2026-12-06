import 'package:material_ui/material_ui.dart';

/// Working palette "Midnight Steel / Forged Copper" (brand approval pending, OD-04).
/// Large text and touch targets for outdoor use and low-end phones (UX-01, UX5-04).
class AppTheme {
  const AppTheme._();

  static const Color steel = Color(0xFF1F2A37);
  static const Color copper = Color(0xFFB4652E);

  /// Light theme; [tokens] are the published colours (validated for contrast on the server, BRAND-02).
  static ThemeData light([Map<String, String> tokens = const {}]) =>
      _build(_apply(ColorScheme.fromSeed(seedColor: copper, primary: steel, secondary: copper), tokens), _hex(tokens['background']));

  static ThemeData dark([Map<String, String> tokens = const {}]) => _build(_apply(
      ColorScheme.fromSeed(seedColor: copper, brightness: Brightness.dark, primary: const Color(0xFF8FB3D9), secondary: const Color(0xFFE0A274)),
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
