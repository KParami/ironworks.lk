import 'package:material_ui/material_ui.dart';

import 'brand.dart';

/// Friendly "nothing here yet" box: a soft icon and the message, centred (IW-140). Used wherever a list can be empty,
/// so an empty screen never looks broken. The message stays a plain [Text], so screen readers and tests find it.
class EmptyNote extends StatelessWidget {
  const EmptyNote(this.message, {super.key, this.icon = Icons.inbox_outlined});

  final String message;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    return Container(
      width: double.infinity,
      margin: const EdgeInsets.symmetric(vertical: 12),
      padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 28),
      decoration: BoxDecoration(
        color: dark ? theme.colorScheme.surfaceContainerHigh : Brand.soft,
        borderRadius: BorderRadius.circular(Brand.radius),
      ),
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        ExcludeSemantics(
          child: Container(
            width: 56,
            height: 56,
            decoration: BoxDecoration(color: dark ? theme.colorScheme.surface : Colors.white, shape: BoxShape.circle),
            child: Icon(icon, size: 28, color: dark ? theme.colorScheme.secondary : Brand.action),
          ),
        ),
        const SizedBox(height: 12),
        Text(message, textAlign: TextAlign.center, style: theme.textTheme.bodyLarge?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
      ]),
    );
  }
}
