import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'ad_campaign_screen.dart';
import 'ad_edit_screen.dart';
import 'ads_common.dart';
import '../../ui/empty_note.dart';

/// Adverts of the selected profile (IW-071m). Business profiles: owners only (the server checks billing rights).
class MyAdsScreen extends StatefulWidget {
  const MyAdsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyAdsScreen> createState() => _MyAdsScreenState();
}

class _MyAdsScreenState extends State<MyAdsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final list = await AppScope.of(context).ads.campaigns(widget.actorId);
      if (mounted) {
        setState(() => _list = list);
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _push(Widget screen) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen));
    if (mounted) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final canCreate = state.config.moduleOn('advertising', state.mode, fallback: false);
    final Widget body;
    if (_error != null) {
      body = ListView(padding: const EdgeInsets.all(16), children: [
        ErrorBanner(message: _error!),
        OutlinedButton(key: const Key('ads-retry'), onPressed: _load, child: Text(t.retry)),
      ]);
    } else if (_list == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('my-ads-screen'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.adsIntro),
            const SizedBox(height: 8),
            if (canCreate)
              FilledButton.icon(
                key: const Key('ad-new'),
                icon: const Icon(Icons.add),
                label: Text(t.adNew),
                onPressed: () => _push(AdEditScreen(actorId: widget.actorId)),
              )
            else
              Text(t.adsOff, key: const Key('ads-off')),
            const Divider(),
            if (_list!.isEmpty) EmptyNote(t.adsNone, key: const Key('ads-empty'), icon: Icons.campaign_outlined),
            for (final c in _list!)
              Card(
                child: ListTile(
                  key: Key('ad-campaign-${c['id']}'),
                  title: Text(c['title'] as String? ?? ''),
                  subtitle: Text('${adStatusName(t, c['status'] as String?)} · ${c['start_on']} – ${c['end_on']}'),
                  trailing: c['price'] == null ? null : Text('LKR ${formatLkr(c['price'] as String?)}'),
                  onTap: () => _push(AdCampaignScreen(actorId: widget.actorId, campaignId: c['id'] as String)),
                ),
              ),
          ],
        ),
      );
    }
    return Scaffold(appBar: AppBar(title: Text(t.adsTitle)), body: body);
  }
}
