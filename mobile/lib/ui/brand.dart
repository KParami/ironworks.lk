import 'package:material_ui/material_ui.dart';

/// Brand tokens from the approved app design canvas (IW-110a, design boards 2026-12-14).
/// Navy carries text and structure; bright orange is for icons and decoration only. Text on an orange
/// background uses [action] (white on it is 5.2:1, WCAG AA) — white on bright orange would be too faint.
class Brand {
  const Brand._();

  // Near-black like the logo and the website (IW-110f); the name stays for the screens that use it.
  static const Color navy = Color(0xFF111111);
  static const Color orange = Color(0xFFFF5A00);
  static const Color action = Color(0xFFC2410C);
  static const Color muted = Color(0xFF5B6478);
  static const Color line = Color(0xFFE4E7EE);
  static const Color soft = Color(0xFFF3F5F9);
  static const Color tint = Color(0xFFFFF1E8);
  static const Color verified = Color(0xFF1C6B3A);
  static const Color verifiedBg = Color(0xFFE7F5EC);

  /// Sponsored label colour: dark orange on the tint (6.4:1). Sponsored is never shown as verified.
  static const Color sponsored = Color(0xFFA63A00);

  /// The black of the header bars (IW-110f), same as the website hero.
  static const Color ink = Color(0xFF0B0B0C);

  static const double radius = 18;
  static const double tileRadius = 20;
}

/// Text wordmark "IRONWORKS.LK" in brand colours (the final logo, OD-04, can replace it later).
class BrandWordmark extends StatelessWidget {
  const BrandWordmark({super.key, this.size = 28, this.onDark = false, this.align = TextAlign.center});

  final double size;

  /// White letters, for the black header bar (IW-110f).
  final bool onDark;
  final TextAlign align;

  @override
  Widget build(BuildContext context) {
    final dark = onDark || Theme.of(context).brightness == Brightness.dark;
    if (!dark) {
      // The owner's logo (IW-154): "Ironworks.lk" in navy and orange, on light backgrounds.
      return Semantics(
        label: 'IRONWORKS.LK',
        image: true,
        excludeSemantics: true,
        child: Align(
          widthFactor: 1,
          heightFactor: 1,
          alignment: align == TextAlign.start ? AlignmentDirectional.centerStart : Alignment.center,
          child: Image.asset('assets/brand/wordmark.png', height: size * 0.95, fit: BoxFit.contain, filterQuality: FilterQuality.medium,
              errorBuilder: (context, error, stack) => Text('IRONWORKS.LK', style: TextStyle(fontSize: size, fontWeight: FontWeight.w900))),
        ),
      );
    }
    return Semantics(
      label: 'IRONWORKS.LK',
      excludeSemantics: true,
      // Shrinks a little on narrow headers instead of being cut to "IRONWOR…" (IW-140).
      child: FittedBox(
        fit: BoxFit.scaleDown,
        alignment: align == TextAlign.start ? AlignmentDirectional.centerStart : Alignment.center,
        child: Text.rich(
        TextSpan(children: [
          TextSpan(text: 'IRONWORKS', style: TextStyle(color: dark ? Colors.white : Brand.navy)),
          const TextSpan(text: '.LK', style: TextStyle(color: Brand.orange)),
        ]),
        textAlign: align,
        style: TextStyle(fontSize: size, fontWeight: FontWeight.w900, letterSpacing: -0.5),
        maxLines: 1,
      ),
      ),
    );
  }
}
