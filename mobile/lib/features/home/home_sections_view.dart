import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/home_sections.dart';
import '../../core/remote_config.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/app_icon.dart';

/// Renders the Home sections published from the admin console for the current mode (MOB-C02).
/// Unknown or not-yet-supported section types are skipped; actions are fixed in-app destinations.
class HomeSectionsView extends StatelessWidget {
  const HomeSectionsView({super.key, required this.sections, required this.onAction});

  final List<HomeSection> sections;
  final void Function(String action) onAction;

  static String actionLabel(AppLocalizations t, String action) => switch (action) {
        'post_job' => t.actionPostJob,
        'find_providers' => t.actionFindProviders,
        'find_jobs' => t.actionFindJobs,
        'become_provider' => t.actionBecomeProvider,
        'my_requests' => t.actionMyRequests,
        'my_quotes' => t.actionMyQuotes,
        'my_projects' => t.actionMyProjects,
        'verification' => t.actionVerification,
        'support' => t.actionSupport,
        'create_business' => t.actionCreateBusiness,
        'switch_mode' => t.actionSwitchMode,
        _ => action,
      };

  /// Picture icon for an action card (IW-148).
  static String actionPicture(String action) => switch (action) {
        'post_job' => 'post',
        'find_providers' => 'providers',
        'find_jobs' => 'jobs',
        'become_provider' => 'handshake',
        'my_requests' => 'requests',
        'my_quotes' => 'quotes',
        'my_projects' => 'equipment',
        'verification' => 'verified',
        'support' => 'support',
        'create_business' => 'business',
        'switch_mode' => 'switch',
        _ => 'requests',
      };

  @override
  Widget build(BuildContext context) {
    final state = AppScope.of(context);
    final locale = state.locale?.languageCode ?? 'en';
    final now = DateTime.now();
    final visible = sections.where((s) => s.visibleAt(now)).toList();
    if (visible.isEmpty) {
      return const SizedBox.shrink();
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [for (final s in visible) _section(context, s, locale)],
    );
  }

  Widget _section(BuildContext context, HomeSection s, String locale) {
    final t = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final title = RemoteConfig.pick(s.title, locale);
    final body = RemoteConfig.pick(s.body, locale);
    switch (s.type) {
      case 'quick_actions':
        return Padding(
          key: Key('section-${s.id}'),
          padding: const EdgeInsets.symmetric(vertical: 8),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (title.isNotEmpty) Text(title, style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              // Same-size action cards in a row (IW-143), not loose buttons of different widths.
              LayoutBuilder(builder: (context, box) {
                final perRow = s.actions.length <= 4 ? s.actions.length.clamp(1, 4) : 4;
                const gap = 10.0;
                final w = (box.maxWidth - gap * (perRow - 1)) / perRow;
                return Wrap(spacing: gap, runSpacing: gap, children: [
                  for (final a in s.actions)
                    SizedBox(width: w, child: _ActionCard(key: Key('action-$a'), picture: actionPicture(a), label: actionLabel(t, a), onTap: () => onAction(a))),
                ]);
              }),
            ],
          ),
        );
      case 'banner':
        return Card(
          key: Key('section-${s.id}'),
          color: scheme.primaryContainer,
          child: ListTile(
            title: Text(title),
            subtitle: body.isEmpty ? null : Text(body),
            trailing: s.action == null ? null : const Icon(Icons.chevron_right),
            onTap: s.action == null ? null : () => onAction(s.action!),
          ),
        );
      case 'announcement':
        // Fixed semantic colours: meaning does not depend on the theme (BRAND-02, no colour-only status).
        final (Color bg, IconData icon) = switch (s.style) {
          'success' => (const Color(0xFFDCF2E3), Icons.check_circle_outline),
          'warning' => (const Color(0xFFFFF1CC), Icons.warning_amber_outlined),
          _ => (scheme.secondaryContainer, Icons.campaign_outlined),
        };
        return Card(
          key: Key('section-${s.id}'),
          color: bg,
          child: ListTile(
            leading: Icon(icon, color: Colors.black87),
            title: Text(title, style: const TextStyle(color: Colors.black87)),
            subtitle: body.isEmpty ? null : Text(body, style: const TextStyle(color: Colors.black87)),
          ),
        );
      default: // text
        return Card(
          key: Key('section-${s.id}'),
          child: ListTile(title: Text(title), subtitle: body.isEmpty ? null : Text(body)),
        );
    }
  }
}

/// One quick action: icon in a soft circle, short label under it, all cards the same size (IW-143).
class _ActionCard extends StatelessWidget {
  const _ActionCard({super.key, required this.picture, required this.label, required this.onTap});

  final String picture;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    return Semantics(
      button: true,
      label: label,
      excludeSemantics: true,
      child: Material(
        color: dark ? theme.colorScheme.surfaceContainerHigh : Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: BorderSide(color: theme.colorScheme.outlineVariant)),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(16),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(6, 14, 6, 12),
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Container(
                width: 48,
                height: 48,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: dark ? theme.colorScheme.surface : const Color(0xFFF4F4F6), shape: BoxShape.circle),
                child: AppIcon(picture, size: 30),
              ),
              const SizedBox(height: 8),
              SizedBox(
                height: 34,
                child: Center(
                  child: Text(label, maxLines: 2, overflow: TextOverflow.ellipsis, textAlign: TextAlign.center,
                      style: theme.textTheme.labelMedium?.copyWith(fontWeight: FontWeight.w600, height: 1.2)),
                ),
              ),
            ]),
          ),
        ),
      ),
    );
  }
}

