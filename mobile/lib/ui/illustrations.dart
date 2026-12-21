import 'package:material_ui/material_ui.dart';

import 'brand.dart';
import 'app_icon.dart';

/// Category icon (IW-110f): one clean line icon per kind of work, in the colour of its tile — no cartoons.
/// Every icon matches what it stands for (a fence for gates, a roof for roofing), never a random symbol.
class Illustration extends StatelessWidget {
  const Illustration(this.name, {super.key, this.size = 40, this.color, this.filled = false});

  final String name;
  final double size;
  final Color? color;

  /// Filled, rounded icon for the app-icon tiles (IW-110g).
  final bool filled;

  static const Set<String> names = {
    'bars', 'bolts', 'buildings', 'canopy', 'cement', 'doors', 'furniture', 'gas', 'gates', 'hardware', 'jobs', 'labour', 'more', 'paint',
    'pipes', 'property', 'providers', 'quotes', 'rental', 'repairs', 'roofing', 'services', 'sheets', 'shutters', 'stairs', 'tanks', 'tools',
    'welding',
  };

  static const Map<String, IconData> icons = {
    'bars': Icons.view_week_outlined,
    'bolts': Icons.hardware_outlined,
    'buildings': Icons.apartment_outlined,
    'canopy': Icons.roofing_outlined,
    'cement': Icons.foundation_outlined,
    'doors': Icons.door_front_door_outlined,
    'furniture': Icons.chair_outlined,
    'gas': Icons.propane_tank_outlined,
    'gates': Icons.fence_outlined,
    'hardware': Icons.layers_outlined,
    'jobs': Icons.work_outline,
    'labour': Icons.engineering_outlined,
    'more': Icons.grid_view_rounded,
    'paint': Icons.format_paint_outlined,
    'pipes': Icons.plumbing_outlined,
    'property': Icons.warehouse_outlined,
    'providers': Icons.groups_outlined,
    'quotes': Icons.request_quote_outlined,
    'rental': Icons.construction_outlined,
    'repairs': Icons.build_outlined,
    'roofing': Icons.roofing_outlined,
    'services': Icons.handyman_outlined,
    'sheets': Icons.layers_outlined,
    'shutters': Icons.garage_outlined,
    'stairs': Icons.stairs_outlined,
    'tanks': Icons.water_drop_outlined,
    'tools': Icons.hardware_outlined,
    'welding': Icons.local_fire_department_outlined,
  };

  @override
  Widget build(BuildContext context) {
    final key = names.contains(name) ? name : 'more';
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Icon(filled ? appIcons[key] : icons[key], size: size * 0.78, color: color ?? (dark ? Colors.white : iconColor(key)));
  }
}

/// Filled, rounded versions for the app-icon tiles (IW-110g): bolder and easier to recognise at a glance.
const Map<String, IconData> appIcons = {
  'bars': Icons.view_week_rounded,
  'bolts': Icons.hardware_rounded,
  'buildings': Icons.apartment_rounded,
  'canopy': Icons.roofing_rounded,
  'cement': Icons.foundation_rounded,
  'doors': Icons.door_front_door_rounded,
  'furniture': Icons.chair_rounded,
  'gas': Icons.propane_tank_rounded,
  'gates': Icons.fence_rounded,
  'hardware': Icons.inventory_2_rounded,
  'jobs': Icons.work_rounded,
  'labour': Icons.engineering_rounded,
  'more': Icons.apps_rounded,
  'paint': Icons.format_paint_rounded,
  'pipes': Icons.plumbing_rounded,
  'property': Icons.warehouse_rounded,
  'providers': Icons.groups_rounded,
  'quotes': Icons.request_quote_rounded,
  'rental': Icons.construction_rounded,
  'repairs': Icons.build_rounded,
  'roofing': Icons.roofing_rounded,
  'services': Icons.handyman_rounded,
  'sheets': Icons.layers_rounded,
  'shutters': Icons.garage_rounded,
  'stairs': Icons.stairs_rounded,
  'tanks': Icons.water_drop_rounded,
  'tools': Icons.hardware_rounded,
  'welding': Icons.local_fire_department_rounded,
};

/// Two-colour gradient for an app-icon tile; the darker end keeps white icons readable.
List<Color> appGradient(String art) {
  final base = iconColor(art);
  return [Color.lerp(base, Colors.white, 0.28)!, base];
}

/// Icon colour that goes with [tileColor] (dark enough on its tint: 4.5:1 or better).
Color iconColor(String art) => _iconFg[art] ?? Brand.navy;

const Map<String, Color> _iconFg = {
  'services': Color(0xFFC2410C),
  'welding': Color(0xFFC2410C),
  'rental': Color(0xFFC2410C),
  'tools': Color(0xFFC2410C),
  'gates': Color(0xFF3730A3),
  'bars': Color(0xFF3730A3),
  'doors': Color(0xFF3730A3),
  'shutters': Color(0xFF3730A3),
  'providers': Color(0xFF3730A3),
  'labour': Color(0xFF92400E),
  'property': Color(0xFF92400E),
  'furniture': Color(0xFF92400E),
  'hardware': Color(0xFF15803D),
  'sheets': Color(0xFF15803D),
  'quotes': Color(0xFF15803D),
  'cement': Color(0xFF15803D),
  'roofing': Color(0xFF1D4ED8),
  'canopy': Color(0xFF1D4ED8),
  'tanks': Color(0xFF1D4ED8),
  'pipes': Color(0xFF1D4ED8),
  'jobs': Color(0xFFBE123C),
  'paint': Color(0xFFBE123C),
  'buildings': Color(0xFFBE123C),
};

/// Background colour behind an illustration tile.
Color tileColor(String art) => _tileBg[art] ?? Brand.soft;

const Map<String, Color> _tileBg = {
  'services': Color(0xFFFFF1E8),
  'welding': Color(0xFFFFF1E8),
  'rental': Color(0xFFFFF1E8),
  'tools': Color(0xFFFFF1E8),
  'gates': Color(0xFFEEF2FF),
  'bars': Color(0xFFEEF2FF),
  'doors': Color(0xFFEEF2FF),
  'shutters': Color(0xFFEEF2FF),
  'providers': Color(0xFFEEF2FF),
  'labour': Color(0xFFFEF7E0),
  'property': Color(0xFFFEF7E0),
  'furniture': Color(0xFFFEF7E0),
  'hardware': Color(0xFFE8F7EF),
  'sheets': Color(0xFFE8F7EF),
  'quotes': Color(0xFFE8F7EF),
  'cement': Color(0xFFE8F7EF),
  'roofing': Color(0xFFEAF2FF),
  'canopy': Color(0xFFEAF2FF),
  'tanks': Color(0xFFEAF2FF),
  'pipes': Color(0xFFEAF2FF),
  'jobs': Color(0xFFFDECEF),
  'paint': Color(0xFFFDECEF),
  'buildings': Color(0xFFFDECEF),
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
              // Calm, uniform tiles (IW-143, owner: "PickMe වගේ සරල"): every tile the same soft square, the icon
              // in its own colour. No more rainbow of coloured squares.
              Container(
                width: size,
                height: size,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: background ?? (dark ? Theme.of(context).colorScheme.surfaceContainerHigh : Brand.soft),
                  borderRadius: BorderRadius.circular(size * 0.28),
                ),
                child: AppIcon.forArt[art] != null
                    ? AppIcon(AppIcon.forArt[art]!, size: size * 0.62)
                    : Illustration(art, size: size * 0.56, color: dark ? Colors.white : iconColor(art), filled: true),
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
      child: Illustration(art, size: size * 0.6),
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
