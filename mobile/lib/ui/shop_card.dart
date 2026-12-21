import 'package:material_ui/material_ui.dart';

import 'photos.dart';

/// One result in a list (IW-145): photo, name on up to two lines, the price on its own bold line, then who and where
/// in small grey text. The same card on materials, machines, warehouses, jobs and providers, so every list reads the
/// same way. [leading] is for a compare box; [badge] for the verified tick.
class ShopCard extends StatelessWidget {
  const ShopCard({
    super.key,
    required this.photo,
    required this.title,
    this.price,
    this.meta = const [],
    this.verified = false,
    this.verifiedLabel,
    this.leading,
    this.onTap,
  });

  final String photo;
  final String title;
  final String? price;
  final List<String> meta;
  final bool verified;
  final String? verifiedLabel;
  final Widget? leading;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final grey = theme.colorScheme.onSurfaceVariant;
    final lines = meta.where((m) => m.trim().isNotEmpty).toList();
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: EdgeInsetsDirectional.fromSTEB(leading == null ? 12 : 4, 12, 12, 12),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (leading != null) leading!,
            SamplePhoto(photo, size: 72),
            const SizedBox(width: 12),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Expanded(
                    child: Text(title, maxLines: 2, overflow: TextOverflow.ellipsis, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700, height: 1.2)),
                  ),
                  if (verified)
                    Padding(
                      padding: const EdgeInsetsDirectional.only(start: 6, top: 1),
                      child: Icon(Icons.verified, size: 18, color: theme.colorScheme.primary, semanticLabel: verifiedLabel),
                    ),
                ]),
                if (price != null && price!.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text(price!, maxLines: 1, overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800, color: theme.colorScheme.primary)),
                ],
                if (lines.isNotEmpty) ...[
                  const SizedBox(height: 4),
                  Text(lines.join(' · '), maxLines: 2, overflow: TextOverflow.ellipsis, style: theme.textTheme.bodySmall?.copyWith(color: grey, height: 1.35)),
                ],
              ]),
            ),
          ]),
        ),
      ),
    );
  }
}

/// Two filters side by side, so the results start higher on the screen (IW-145).
class FilterPair extends StatelessWidget {
  const FilterPair({super.key, required this.first, required this.second});

  final Widget first;
  final Widget second;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(top: 10),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(child: first),
          const SizedBox(width: 10),
          Expanded(child: second),
        ]),
      );
}
