import 'package:material_ui/material_ui.dart';

/// Colourful picture icons (IW-148, owner: "හොද අයිකන්… පික්මී වගෙ"): Noto Color Emoji pictures kept as PNG
/// files in assets/icons (Apache-2.0, see LICENSE.txt), so they look the same on every phone and in the pictures.
class AppIcon extends StatelessWidget {
  const AppIcon(this.name, {super.key, this.size = 36});

  final String name;
  final double size;

  /// Category art name (the website and the app share them) → picture icon, where one exists.
  static const Map<String, String> forArt = {
    'services': 'services',
    'hardware': 'materials',
    'rental': 'equipment',
    'labour': 'workers',
    'property': 'warehouses',
    'jobs': 'jobs',
    'providers': 'providers',
    'quotes': 'requests',
  };

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
        child: Image.asset('assets/icons/$name.png', width: size, height: size, filterQuality: FilterQuality.medium,
            errorBuilder: (context, error, stack) => SizedBox(width: size, height: size)),
      );
}
