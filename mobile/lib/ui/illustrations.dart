import 'package:material_ui/material_ui.dart';

import 'brand.dart';

/// Illustrated category icons (our own artwork in tools/design/illustrations.py, rendered to PNG; IW-110a).
/// Every icon matches what it stands for — a gate for gates, a roof for roofing — never a random symbol.
class Illustration extends StatelessWidget {
  const Illustration(this.name, {super.key, this.size = 40});

  final String name;
  final double size;

  static const Set<String> names = {
    'bars', 'bolts', 'buildings', 'canopy', 'cement', 'doors', 'furniture', 'gas', 'gates', 'hardware', 'jobs', 'labour', 'more', 'paint',
    'pipes', 'property', 'providers', 'quotes', 'rental', 'repairs', 'roofing', 'services', 'sheets', 'shutters', 'stairs', 'tanks', 'tools',
    'welding',
  };

  @override
  Widget build(BuildContext context) {
    final file = names.contains(name) ? name : 'more';
    return Image.asset(
      'assets/ill/$file.png',
      width: size,
      height: size,
      excludeFromSemantics: true,
      errorBuilder: (context, error, stack) => Icon(Icons.category_outlined, size: size * 0.7, color: Brand.navy),
    );
  }
}

/// Background colour behind an illustration tile.
Color tileColor(String art) => _tileBg[art] ?? Brand.soft;

const Map<String, Color> _tileBg = {
  'services': Color(0xFFFFEFE5),
  'hardware': Color(0xFFFFF3E2),
  'rental': Color(0xFFFFF7D9),
  'labour': Color(0xFFE9F1FF),
  'property': Color(0xFFE8F6EE),
  'jobs': Color(0xFFF6EDE3),
  'quotes': Color(0xFFEAF6EE),
  'providers': Color(0xFFE9F1FF),
};

/// Picture for a service category code from the catalogue (A, A.13, C.12 …). Unknown codes use their family picture.
String categoryArt(String? code) {
  if (code == null || code.isEmpty) {
    return 'more';
  }
  return _byCode[code] ?? _byFamily[code.substring(0, 1)] ?? 'more';
}

/// Picture for a home section / module key (services, hardware, rentals, labour, property, jobs …).
String moduleArt(String? key) => switch (key) {
      'services' || 'jobs_services' || 'service_request' => 'services',
      'hardware' || 'materials' => 'hardware',
      'rentals' || 'rental' => 'rental',
      'labour' => 'labour',
      'property' => 'property',
      'employment' || 'jobs' => 'jobs',
      'quotes' || 'requests' => 'quotes',
      'providers' => 'providers',
      _ => 'more',
    };

const Map<String, String> _byFamily = {
  'A': 'buildings',
  'B': 'roofing',
  'C': 'gates',
  'D': 'welding',
  'E': 'cement',
  'F': 'quotes',
  'G': 'rental',
  'H': 'labour',
  'I': 'hardware',
  'J': 'property',
  'K': 'repairs',
};

const Map<String, String> _byCode = {
  'A.13': 'stairs',
  'A.14': 'canopy',
  'A.15': 'canopy',
  'B.06': 'sheets',
  'B.11': 'sheets',
  'B.19': 'paint',
  'C.04': 'canopy',
  'C.05': 'canopy',
  'C.06': 'canopy',
  'C.08': 'canopy',
  'C.09': 'canopy',
  'C.10': 'canopy',
  'C.14': 'bars',
  'C.15': 'bars',
  'C.16': 'bars',
  'C.17': 'bars',
  'C.18': 'stairs',
  'C.19': 'stairs',
  'C.21': 'doors',
  'C.22': 'shutters',
  'C.23': 'doors',
  'C.24': 'furniture',
  'C.25': 'bars',
  'D.12': 'tanks',
  'D.14': 'pipes',
  'D.16': 'bolts',
  'D.19': 'paint',
  'D.20': 'paint',
  'E.23': 'paint',
};

/// Square illustrated tile with a label underneath, as on the design boards (Home, Services, Hardware).
class CategoryTile extends StatelessWidget {
  const CategoryTile({super.key, required this.art, required this.label, this.onTap, this.size = 64, this.background});

  final String art;
  final String label;
  final VoidCallback? onTap;
  final double size;
  final Color? background;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Semantics(
      button: onTap != null,
      label: label,
      excludeSemantics: true,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Brand.tileRadius),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 4),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: size,
                height: size,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: dark ? Theme.of(context).colorScheme.surfaceContainerHighest : (background ?? tileColor(art)),
                  borderRadius: BorderRadius.circular(Brand.tileRadius),
                ),
                child: Illustration(art, size: size * 0.66),
              ),
              const SizedBox(height: 7),
              Text(
                label,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w600, height: 1.25),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Section heading with an optional "See all" style action on the right.
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.title, {super.key, this.action, this.onAction, this.padding = const EdgeInsets.fromLTRB(16, 20, 8, 8)});

  final String title;
  final String? action;
  final VoidCallback? onAction;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: padding,
      child: Row(
        children: [
          Expanded(
            child: Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
          ),
          if (action != null) TextButton(onPressed: onAction, child: Text(action!)),
        ],
      ),
    );
  }
}

/// Small "Sponsored" label. Paid placement is always labelled and never looks like a verification badge.
class SponsoredChip extends StatelessWidget {
  const SponsoredChip(this.label, {super.key});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(color: Brand.tint, borderRadius: BorderRadius.circular(6)),
      child: Text(label, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Brand.sponsored)),
    );
  }
}

/// Small green "Verified …" label (only for checks staff really did; IW-018).
class VerifiedChip extends StatelessWidget {
  const VerifiedChip(this.label, {super.key});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(color: Brand.verifiedBg, borderRadius: BorderRadius.circular(6)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        const Icon(Icons.verified, size: 13, color: Brand.verified),
        const SizedBox(width: 3),
        Text(label, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Brand.verified)),
      ]),
    );
  }
}

/// Rounded picture badge for the start of a list row (materials, machines, places, jobs…).
class ArtBadge extends StatelessWidget {
  const ArtBadge(this.art, {super.key, this.size = 48});

  final String art;
  final double size;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: dark ? Theme.of(context).colorScheme.surfaceContainerHighest : tileColor(art),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Illustration(art, size: size * 0.72),
    );
  }
}

/// Coloured square with the first letters of a business or person (no photo needed; design board "Main").
class InitialsAvatar extends StatelessWidget {
  const InitialsAvatar(this.name, {super.key, this.size = 48});

  final String name;
  final double size;

  static const List<Color> _colours = [Brand.action, Color(0xFF2F6FCC), Color(0xFF1C7A4A), Color(0xFF6B4BB8), Brand.navy];

  @override
  Widget build(BuildContext context) {
    final words = name.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty).toList();
    String first(String w, int n) => String.fromCharCodes(w.runes.take(n));
    final letters = words.isEmpty ? '?' : (words.length == 1 ? first(words.first, 2) : first(words[0], 1) + first(words[1], 1));
    final colour = _colours[name.codeUnits.fold<int>(0, (a, b) => a + b) % _colours.length];
    return ExcludeSemantics(
      child: Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        decoration: BoxDecoration(color: colour, borderRadius: BorderRadius.circular(14)),
        child: Text(letters.toUpperCase(), style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: size * 0.34)),
      ),
    );
  }
}

/// A row of the four main pictures for welcome screens.
class WelcomeArt extends StatelessWidget {
  const WelcomeArt({super.key});

  @override
  Widget build(BuildContext context) {
    const arts = ['services', 'hardware', 'rental', 'labour'];
    return ExcludeSemantics(
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          for (final a in arts)
            Padding(padding: const EdgeInsets.symmetric(horizontal: 5), child: ArtBadge(a, size: 58)),
        ],
      ),
    );
  }
}
