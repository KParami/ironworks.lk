import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../onboarding/language_screen.dart';

/// Signed-in shell with the one bottom bar used in every mode (ADD-05, UX5-02):
/// Home · Search · Post · Activity · Messages. Unbuilt tabs say so plainly.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final pages = <Widget>[const _HomeTab(), const _ComingSoon(), const _ComingSoon(), const _ComingSoon(), const _ComingSoon()];
    return Scaffold(
      appBar: AppBar(title: Text(t.appTitle)),
      body: SafeArea(child: pages[_index]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: [
          NavigationDestination(icon: const Icon(Icons.home_outlined), selectedIcon: const Icon(Icons.home), label: t.navHome),
          NavigationDestination(icon: const Icon(Icons.search), label: t.navSearch),
          NavigationDestination(icon: const Icon(Icons.add_circle_outline), label: t.navPost),
          NavigationDestination(icon: const Icon(Icons.list_alt), label: t.navActivity),
          NavigationDestination(icon: const Icon(Icons.chat_bubble_outline), label: t.navMessages),
        ],
      ),
    );
  }
}

class _HomeTab extends StatelessWidget {
  const _HomeTab();

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final me = state.me ?? const <String, dynamic>{};
    final name = me['display_name'] as String?;
    final suspended = me['status'] == 'suspended';
    final actors = (me['actors'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text(name == null || name.isEmpty ? t.welcome : t.welcomeName(name), style: Theme.of(context).textTheme.headlineSmall),
        const SizedBox(height: 12),
        if (suspended)
          Card(
            color: Theme.of(context).colorScheme.errorContainer,
            child: Padding(padding: const EdgeInsets.all(12), child: Text(t.accountSuspendedBanner)),
          ),
        _JourneyCard(icon: Icons.handyman, title: t.journeyFindWork, hint: t.journeyFindWorkHint),
        _JourneyCard(icon: Icons.person_search, title: t.journeyFindSomeone, hint: t.journeyFindSomeoneHint),
        const SizedBox(height: 16),
        Text(t.yourAccount, style: Theme.of(context).textTheme.titleMedium),
        ListTile(leading: const Icon(Icons.phone_android), title: Text((me['phone_masked'] as String?) ?? '')),
        Text(t.yourProfiles, style: Theme.of(context).textTheme.titleMedium),
        for (final actor in actors)
          for (final role in (actor['roles'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>())
            ListTile(
              leading: const Icon(Icons.badge_outlined),
              title: Text(role['role'] as String? ?? ''),
              subtitle: Text(role['status'] == 'active' ? t.roleActive : t.rolePending),
            ),
        const Divider(),
        ListTile(
          leading: const Icon(Icons.language),
          title: Text(t.language),
          onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const LanguageScreen(popOnSelect: true))),
        ),
        ListTile(
          key: const Key('sign-out'),
          leading: const Icon(Icons.logout),
          title: Text(t.signOut),
          onTap: state.signOut,
        ),
      ],
    );
  }
}

class _JourneyCard extends StatelessWidget {
  const _JourneyCard({required this.icon, required this.title, required this.hint});

  final IconData icon;
  final String title;
  final String hint;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Card(
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        leading: Icon(icon, size: 36),
        title: Text(title, style: Theme.of(context).textTheme.titleMedium),
        subtitle: Text('$hint\n${t.comingSoon}'),
        isThreeLine: true,
        enabled: false,
      ),
    );
  }
}

class _ComingSoon extends StatelessWidget {
  const _ComingSoon();

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.construction, size: 48),
            const SizedBox(height: 12),
            Text(t.comingSoon, style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 8),
            Text(t.comingSoonBody, textAlign: TextAlign.center),
          ],
        ),
      ),
    );
  }
}
