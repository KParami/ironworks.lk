import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'labour_common.dart';
import 'labour_provider_request_screen.dart';
import 'labour_workers_screen.dart';

/// Provider: labour requests that need a skill one of my workers has, and the offers I sent.
class LabourFeedScreen extends StatefulWidget {
  const LabourFeedScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<LabourFeedScreen> createState() => _LabourFeedScreenState();
}

class _LabourFeedScreenState extends State<LabourFeedScreen> {
  List<Map<String, dynamic>>? _feed;
  List<Map<String, dynamic>>? _offers;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).labour;
    try {
      final f = await repo.feed(widget.actorId);
      final o = await repo.myOffers(widget.actorId);
      if (mounted) {
        setState(() {
          _feed = f;
          _offers = o;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _open(String id) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourProviderRequestScreen(actorId: widget.actorId, requestId: id)));
    await _load();
  }

  Widget _list(BuildContext context, List<Map<String, dynamic>>? items, Widget Function(Map<String, dynamic>) tile, String empty, Key key) {
    final t = AppLocalizations.of(context);
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(key: key, padding: const EdgeInsets.all(16), children: [
        if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
        if (items == null && _error == null) const Center(child: CircularProgressIndicator()),
        if (items != null && items.isEmpty) Text(empty),
        for (final i in items ?? const <Map<String, dynamic>>[]) tile(i),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: Text(t.labSupply),
          actions: [
            IconButton(
              key: const Key('lab-workers-link'),
              tooltip: t.labMyWorkers,
              icon: const Icon(Icons.groups_outlined),
              onPressed: () async {
                await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourWorkersScreen(actorId: widget.actorId)));
                await _load();
              },
            ),
          ],
          bottom: TabBar(tabs: [Tab(key: const Key('lab-tab-feed'), text: t.labRequestsForMe), Tab(key: const Key('lab-tab-offers'), text: t.labMyOffers)]),
        ),
        body: TabBarView(children: [
          _list(
            context,
            _feed,
            (r) => Card(
              child: ListTile(
                key: Key('lab-f-${r['id']}'),
                title: Text(r['title'] as String? ?? ''),
                subtitle: Text('${r['urgent'] == true ? '${t.labUrgent} · ' : ''}${positionsLine(r)}\n${datesLine(r)} · ${(r['district'] as Map?)?['name'] ?? ''}'),
                isThreeLine: true,
                onTap: () => _open(r['id'] as String),
              ),
            ),
            t.labNoFeed,
            const Key('lab-feed'),
          ),
          _list(
            context,
            _offers,
            (o) => Card(
              child: ListTile(
                key: Key('lab-o-${o['id']}'),
                title: Text((o['request'] as Map?)?['title'] as String? ?? ''),
                subtitle: Text('${(o['request'] as Map?)?['number'] ?? ''} · LKR ${formatLkr(o['total'] as String?)}'),
                trailing: Text(labourOfferStatus(t, o['status'] as String?)),
                onTap: () => _open(o['request_id'] as String),
              ),
            ),
            t.labNoOffersSent,
            const Key('lab-myoffers'),
          ),
        ]),
      ),
    );
  }
}
