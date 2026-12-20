import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/illustrations.dart';
import '../../ui/messages.dart';
import 'labour_common.dart';
import 'labour_request_form_screen.dart';
import 'labour_request_screen.dart';
import '../../ui/empty_note.dart';

/// My labour requests as a customer (FR-LAB-03).
class LabourRequestsScreen extends StatefulWidget {
  const LabourRequestsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<LabourRequestsScreen> createState() => _LabourRequestsScreenState();
}

class _LabourRequestsScreenState extends State<LabourRequestsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).labour.myRequests(widget.actorId);
      if (mounted) {
        setState(() {
          _list = l;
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
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourRequestScreen(actorId: widget.actorId, requestId: id)));
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(t.labMyRequests)),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('lab-new'),
        icon: const Icon(Icons.add),
        label: Text(t.labNewRequest),
        onPressed: () async {
          final id = await Navigator.of(context).push<String>(MaterialPageRoute(builder: (_) => LabourRequestFormScreen(actorId: widget.actorId)));
          if (id != null) {
            await _open(id);
          } else {
            await _load();
          }
        },
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('lab-requests'),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            Text(t.labIntro),
            const SizedBox(height: 8),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.labNoRequests, icon: Icons.groups_outlined),
            for (final r in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('lab-r-${r['id']}'),
                  leading: const ArtBadge('labour'),
                  title: Text(r['title'] as String? ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('${r['number']} · ${positionsLine(r)}\n${datesLine(r)} · ${t.labOfferCount(r['offer_count'] as int? ?? 0)}'),
                  isThreeLine: true,
                  trailing: Text(labourRequestStatus(t, r['status'] as String?)),
                  onTap: () => _open(r['id'] as String),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
