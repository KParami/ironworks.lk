import 'package:material_ui/material_ui.dart';

import 'brand.dart';
import 'illustrations.dart';

/// Rows of illustrated tiles (no nested scrolling list).
class TileGrid extends StatelessWidget {
  const TileGrid({super.key, required this.children, this.perRow = 4});

  final List<Widget> children;

  /// Tiles per row: 4 by default, 3 for the home grid so six tiles fill two rows (IW-110g).
  final int perRow;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < children.length; i += perRow) {
      final cells = <Widget>[];
      for (var j = i; j < i + perRow; j++) {
        cells.add(Expanded(child: j < children.length ? children[j] : const SizedBox.shrink()));
      }
      rows.add(Padding(padding: const EdgeInsets.only(bottom: 8), child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: cells)));
    }
    return Column(children: rows);
  }
}

/// A titled card holding a list of menu rows.
class MenuGroup extends StatelessWidget {
  const MenuGroup({super.key, required this.title, required this.children});

  final String title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    if (children.isEmpty) {
      return const SizedBox.shrink();
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SectionTitle(title, padding: const EdgeInsets.fromLTRB(4, 20, 4, 8)),
        Card(
          margin: EdgeInsets.zero,
          clipBehavior: Clip.antiAlias,
          child: Column(children: ListTile.divideTiles(context: context, tiles: children).toList()),
        ),
      ],
    );
  }
}

/// Menu row with a soft rounded icon badge.
class MenuTile extends StatelessWidget {
  const MenuTile({super.key, required this.icon, required this.title, required this.onTap, this.danger = false});

  final IconData icon;
  final String title;
  final VoidCallback onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final error = Theme.of(context).colorScheme.error;
    return ListTile(
      leading: IconBadge(icon, color: danger ? error : null),
      title: Text(title, style: danger ? TextStyle(color: error) : null),
      trailing: const Icon(Icons.chevron_right),
      onTap: onTap,
    );
  }
}

class IconBadge extends StatelessWidget {
  const IconBadge(this.icon, {super.key, this.color});

  final IconData icon;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      width: 38,
      height: 38,
      decoration: BoxDecoration(color: dark ? Theme.of(context).colorScheme.surfaceContainerHighest : Brand.soft, borderRadius: BorderRadius.circular(12)),
      child: Icon(icon, size: 21, color: color ?? Theme.of(context).colorScheme.primary),
    );
  }
}
