import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'price_text.dart';
import '../safety/safety_menu.dart';

/// One provider's public profile (IW-031). No phone number: contact goes through IRONWORKS.LK requests.
class ProviderScreen extends StatefulWidget {
  const ProviderScreen({super.key, required this.providerId});

  final String providerId;

  @override
  State<ProviderScreen> createState() => _ProviderScreenState();
}

class _ProviderScreenState extends State<ProviderScreen> {
  /// The signed-in profile, if any (for report/block).
  String? _me(BuildContext context) {
    final state = AppScope.of(context);
    return (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
  }

  Map<String, dynamic>? _p;
  String? _error;
  String? _locale;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final locale = Localizations.localeOf(context).languageCode;
    if (locale != _locale) {
      _locale = locale;
      _load();
    }
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).providers;
    final locale = _locale!;
    try {
      final p = await repo.provider(widget.providerId, locale);
      if (mounted) {
        setState(() {
          _p = p;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final p = _p;
    if (p == null) {
      return Scaffold(
        appBar: AppBar(),
        body: _error == null ? const Center(child: CircularProgressIndicator()) : ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!)]),
      );
    }
    final v = p['verification'] as Map<String, dynamic>?;
    final facts = [
      if (p['years_experience'] != null) t.yearsExperience(p['years_experience'] as int),
      if (p['team_size'] != null) t.teamSize(p['team_size'] as int),
      if (p['base_district'] != null) t.basedIn((p['base_district'] as Map)['name'] as String? ?? ''),
    ];
    return Scaffold(
      appBar: AppBar(title: Text(p['name'] as String? ?? ''), actions: [
        if (_me(context) case final me?) SafetyMenu(actorId: me, targetType: 'provider_profile', targetId: widget.providerId, ownerName: p['name'] as String?),
      ]),
      body: ListView(
        key: const Key('provider-profile'),
        padding: const EdgeInsets.all(16),
        children: [
          Text(p['name'] as String? ?? '', style: Theme.of(context).textTheme.headlineSmall),
          const SizedBox(height: 8),
          Text(v == null ? t.notCheckedYet : '✓ ${t.checkedByTeam}', key: const Key('provider-check')),
          if (v != null) Text(t.checkMeaning, style: Theme.of(context).textTheme.bodySmall),
          if (((p['rating'] as Map?)?['count'] as int? ?? 0) > 0)
            Text('★ ${(p['rating'] as Map)['average']} · ${t.reviewsCount((p['rating'] as Map)['count'] as int)}', key: const Key('provider-rating')),
          if (facts.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 8), child: Text(facts.join(' · '))),
          if ((p['bio'] as String?)?.isNotEmpty == true) Padding(padding: const EdgeInsets.only(top: 12), child: Text(p['bio'] as String)),
          const Divider(height: 32),
          Text(t.servicesOffered, style: Theme.of(context).textTheme.titleMedium),
          for (final s in (p['services'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>())
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(s['title'] as String? ?? ''),
              subtitle: Text([priceText(t, s), if ((s['note'] as String?)?.isNotEmpty == true) s['note'] as String].join('\n')),
            ),
          const Divider(height: 32),
          Text(t.districtsServed, style: Theme.of(context).textTheme.titleMedium),
          Text((p['districts'] as List<dynamic>? ?? const []).map((d) => (d as Map)['name']).join(', ')),
          if ((p['reviews'] as List<dynamic>? ?? const []).isNotEmpty) ...[
            const Divider(height: 32),
            Text(t.reviewsTitle, style: Theme.of(context).textTheme.titleMedium),
            Text(t.reviewsOnlyReal, style: Theme.of(context).textTheme.bodySmall),
            for (final rv in (p['reviews'] as List<dynamic>).cast<Map<String, dynamic>>())
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: Text('★' * (rv['rating'] as int? ?? 0)),
                subtitle: Text([rv['body'] as String? ?? '', if (rv['reply'] != null) '${t.providerReply}: ${rv['reply']}'].join('\n')),
              ),
          ],
          const SizedBox(height: 16),
          Card(child: ListTile(leading: const Icon(Icons.lock_outline), title: Text(t.contactThroughApp))),
        ],
      ),
    );
  }
}
