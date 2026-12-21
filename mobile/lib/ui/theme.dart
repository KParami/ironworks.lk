import 'package:material_ui/material_ui.dart';

import 'brand.dart';

/// App theme from the approved design canvas (IW-110a): navy text and structure, orange actions, white cards with
/// soft grey lines, rounded 14–20 px corners. The published theme from /config still overrides the brand tokens (IW-027).
/// Large text and touch targets for outdoor use and low-end phones (UX-01, UX5-04).
class AppTheme {
  const AppTheme._();

  // Kept for screens that already use them.
  static const Color charcoal = Brand.navy;
  static const Color orange = Brand.action; // 5.2:1 with white text (WCAG AA)
  static const Color lightGrey = Brand.soft;

  /// Light theme; [tokens] are the published colours (validated for contrast on the server, BRAND-02).
  static ThemeData light([Map<String, String> tokens = const {}]) => _build(
        _apply(
          ColorScheme.fromSeed(
            seedColor: Brand.orange,
            primary: Brand.navy,
            onPrimary: Colors.white,
            secondary: Brand.action,
            onSecondary: Colors.white,
            surface: Colors.white,
            onSurface: Brand.navy,
            onSurfaceVariant: Brand.muted,
            outline: const Color(0xFFB9C0CE),
            outlineVariant: Brand.line,
          ),
          tokens,
        ),
        _hex(tokens['background']) ?? Colors.white,
      );

  static ThemeData dark([Map<String, String> tokens = const {}]) => _build(
        _apply(
          ColorScheme.fromSeed(
            seedColor: Brand.orange,
            brightness: Brightness.dark,
            primary: const Color(0xFFFB923C),
            secondary: const Color(0xFFFB923C),
            onSecondary: const Color(0xFF111111),
          ),
          tokens,
        ),
        _hex(tokens['background']),
      );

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
    final dark = scheme.brightness == Brightness.dark;
    final line = dark ? scheme.outlineVariant : Brand.line;
    final field = dark ? scheme.surfaceContainerHighest : Brand.soft;
    final rounded14 = RoundedRectangleBorder(borderRadius: BorderRadius.circular(14));
    BoxFieldBorder box(Color c, [double w = 1]) => BoxFieldBorder(borderRadius: BorderRadius.circular(14), borderSide: BorderSide(color: c, width: w));
    // Inter, the website's font (IW-143): same look on the app and the website.
    final base = ThemeData(colorScheme: scheme, useMaterial3: true, brightness: scheme.brightness, fontFamily: 'Inter');
    final text = base.textTheme.copyWith(
      headlineSmall: base.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800, letterSpacing: -0.2),
      titleLarge: base.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800),
      titleMedium: base.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700),
      labelLarge: base.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w700),
    );
    return base.copyWith(
      scaffoldBackgroundColor: background,
      visualDensity: VisualDensity.standard,
      textTheme: text,
      appBarTheme: AppBarTheme(
        backgroundColor: dark ? null : Colors.white,
        foregroundColor: scheme.onSurface,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        centerTitle: false,
        titleTextStyle: text.titleLarge?.copyWith(color: scheme.onSurface, fontSize: 20),
      ),
      cardTheme: CardThemeData(
        elevation: 0,
        color: scheme.surface,
        surfaceTintColor: Colors.transparent,
        margin: const EdgeInsets.symmetric(vertical: 6),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Brand.radius), side: BorderSide(color: line)),
      ),
      dividerTheme: DividerThemeData(color: line, space: 1),
      listTileTheme: ListTileThemeData(iconColor: scheme.primary, shape: rounded14),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: field,
        contentPadding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
        border: box(line),
        enabledBorder: box(line),
        focusedBorder: box(scheme.primary, 2),
        errorBorder: box(scheme.error),
        focusedErrorBorder: box(scheme.error, 2),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: scheme.secondary,
          foregroundColor: scheme.onSecondary,
          minimumSize: const Size(64, 52),
          shape: rounded14,
          textStyle: text.labelLarge?.copyWith(fontSize: 17, fontWeight: FontWeight.w700),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: scheme.primary,
          minimumSize: const Size(64, 52),
          shape: rounded14,
          side: BorderSide(color: line, width: 1.5),
          textStyle: text.labelLarge?.copyWith(fontSize: 17, fontWeight: FontWeight.w700),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(foregroundColor: dark ? scheme.secondary : Brand.action, textStyle: text.labelLarge?.copyWith(fontWeight: FontWeight.w700)),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        extendedTextStyle: text.labelLarge?.copyWith(fontSize: 16, fontWeight: FontWeight.w700),
        backgroundColor: scheme.secondary,
        foregroundColor: scheme.onSecondary,
        shape: rounded14,
      ),
      chipTheme: ChipThemeData(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
        side: BorderSide(color: line),
        labelStyle: text.labelLarge?.copyWith(fontWeight: FontWeight.w600),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: dark ? null : Colors.white,
        surfaceTintColor: Colors.transparent,
        indicatorColor: dark ? scheme.secondaryContainer : Brand.tint,
        elevation: 0,
        height: 68,
        iconTheme: WidgetStateProperty.resolveWith(
          (states) => IconThemeData(color: states.contains(WidgetState.selected) ? (dark ? scheme.secondary : Brand.action) : scheme.onSurfaceVariant),
        ),
        labelTextStyle: WidgetStateProperty.resolveWith(
          (states) => text.labelMedium?.copyWith(
            fontSize: 12,
            fontWeight: states.contains(WidgetState.selected) ? FontWeight.w800 : FontWeight.w600,
            color: states.contains(WidgetState.selected) ? (dark ? scheme.onSurface : Brand.action) : scheme.onSurfaceVariant,
          ),
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: dark ? null : Brand.navy,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        showDragHandle: true,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      ),
    );
  }
}

/// Rounded filled field whose label sits inside the box (not on the top line). With the outlined style the label
/// floated above the box and ran into the field or text above it (IW-140, app picture review).
class BoxFieldBorder extends OutlineInputBorder {
  const BoxFieldBorder({super.borderSide, super.borderRadius});

  @override
  bool get isOutline => false;

  @override
  BoxFieldBorder copyWith({BorderSide? borderSide, BorderRadius? borderRadius, double? gapPadding}) =>
      BoxFieldBorder(borderSide: borderSide ?? this.borderSide, borderRadius: borderRadius ?? this.borderRadius);

  @override
  BoxFieldBorder scale(double t) => BoxFieldBorder(borderSide: borderSide.scale(t), borderRadius: borderRadius * t);

  @override
  ShapeBorder? lerpFrom(ShapeBorder? a, double t) {
    if (a is BoxFieldBorder) {
      return BoxFieldBorder(borderSide: BorderSide.lerp(a.borderSide, borderSide, t), borderRadius: BorderRadius.lerp(a.borderRadius, borderRadius, t)!);
    }
    return super.lerpFrom(a, t);
  }

  @override
  ShapeBorder? lerpTo(ShapeBorder? b, double t) {
    if (b is BoxFieldBorder) {
      return BoxFieldBorder(borderSide: BorderSide.lerp(borderSide, b.borderSide, t), borderRadius: BorderRadius.lerp(borderRadius, b.borderRadius, t)!);
    }
    return super.lerpTo(b, t);
  }
}
