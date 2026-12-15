import 'package:material_ui/material_ui.dart';

import '../l10n/app_localizations.dart';
import 'brand.dart';

/// Sample pictures (IW-110g) until sellers can upload real photos (uploads stay off until the file scanner, OD-12).
/// Always labelled "Sample" so nobody takes one for the real item. Same choice of picture as the website (IW-050x).
String samplePhotoFor(String kind, int i, [String? code]) {
  const exact = {'I.13': 'welding', 'I.09': 'roofing', 'I.04': 'steel', 'I.07': 'steel_tall', 'G.12': 'welding_machine', 'G.14': 'steel_tall'};
  final hit = exact[code];
  if (hit != null) {
    return hit;
  }
  if (kind == 'provider' && code != null && code.isNotEmpty) {
    const family = {'A': 'steel_tall', 'B': 'roofing', 'C': 'gates', 'D': 'welding', 'G': 'welding_machine', 'H': 'welder', 'I': 'steel'};
    final f = family[code.substring(0, 1)];
    if (f != null) {
      return f;
    }
  }
  const sets = {
    'material': ['steel', 'steel_tall', 'drill', 'welding'],
    'rental': ['welding_machine', 'drill', 'welding', 'steel_tall'],
    'property': ['roofing', 'gates', 'steel_tall'],
    'job': ['welder', 'welding', 'roofing', 'steel'],
    'provider': ['welding', 'gates', 'roofing', 'steel'],
  };
  final set = sets[kind] ?? sets['provider']!;
  return set[i % set.length];
}

/// Square photo thumbnail for list rows.
class SamplePhoto extends StatelessWidget {
  const SamplePhoto(this.photo, {super.key, this.size = 56});

  final String photo;
  final double size;

  @override
  Widget build(BuildContext context) {
    return ExcludeSemantics(
      child: ClipRRect(
        borderRadius: BorderRadius.circular(14),
        child: SizedBox(
          width: size,
          height: size,
          child: Image.asset('assets/photos/$photo.jpg', fit: BoxFit.cover, errorBuilder: (context, error, stack) => const ColoredBox(color: Brand.ink)),
        ),
      ),
    );
  }
}

/// Wide picture at the top of a detail screen, with the "Sample" label.
class SamplePhotoHeader extends StatelessWidget {
  const SamplePhotoHeader(this.photo, {super.key});

  final String photo;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(20),
        child: SizedBox(
          height: 160,
          child: Stack(fit: StackFit.expand, children: [
            ExcludeSemantics(
              child: Image.asset('assets/photos/$photo.jpg', fit: BoxFit.cover, errorBuilder: (context, error, stack) => const ColoredBox(color: Brand.ink)),
            ),
            Positioned(
              left: 10,
              bottom: 10,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(color: const Color(0x99000000), borderRadius: BorderRadius.circular(6)),
                child: Text(t.samplePicture, style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600)),
              ),
            ),
          ]),
        ),
      ),
    );
  }
}
