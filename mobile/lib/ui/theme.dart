import 'package:material_ui/material_ui.dart';

/// Working palette "Midnight Steel / Forged Copper" (brand approval pending, OD-04).
/// Large text and touch targets for outdoor use and low-end phones (UX-01, UX5-04).
class AppTheme {
  const AppTheme._();

  static const Color steel = Color(0xFF1F2A37);
  static const Color copper = Color(0xFFB4652E);

  static ThemeData light() {
    final scheme = ColorScheme.fromSeed(seedColor: copper, primary: steel, secondary: copper);
    return ThemeData(
      colorScheme: scheme,
      useMaterial3: true,
      visualDensity: VisualDensity.standard,
      inputDecorationTheme: const InputDecorationTheme(border: OutlineInputBorder()),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52), textStyle: const TextStyle(fontSize: 17)),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(52), textStyle: const TextStyle(fontSize: 17)),
      ),
    );
  }
}
