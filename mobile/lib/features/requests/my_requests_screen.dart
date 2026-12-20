import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../catalog/services_screen.dart';
import 'request_common.dart';
import 'request_detail_screen.dart';
import '../../ui/empty_note.dart';

/// The customer's requests (IW-032). New requests start from a service: Browse services → service → Post a request.
class MyRequestsScreen extends StatefulWidget {
  const MyRequestsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyRequestsScreen> createState() => _MyRequestsScreenState();
}

class _MyRequestsScreenState extends State<MyRequestsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final list = await AppScope.of(context).requests.mine(widget.actorId);
      if (mounted) {
        setState(() {
          _list = list;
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
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(t.myRequests)),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('requests-new'),
        icon: const Icon(Icons.add),
        label: Text(t.newRequest),
        onPressed: () async {
          await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const ServicesScreen()));
          await _load();
        },
      ),
      body: _error != null
          ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), OutlinedButton(onPressed: _load, child: Text(t.retry))])
          : list == null
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    key: const Key('my-requests'),
                    padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
                    children: [
                      if (list.isEmpty) EmptyNote(t.noRequestsYet, key: const Key('requests-empty'), icon: Icons.assignment_outlined),
                      for (final r in list)
                        Card(
                          child: ListTile(
                            key: Key('request-${r['id']}'),
                            title: Text(r['title'] as String? ?? ''),
                            subtitle: Text('${r['category_title']} · ${requestStatusName(t, r['status'] as String?)} · ${t.quotesCount(r['quote_count'] as int? ?? 0)}'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () async {
                              await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RequestDetailScreen(actorId: widget.actorId, requestId: r['id'] as String)));
                              await _load();
                            },
                          ),
                        ),
                    ],
                  ),
                ),
    );
  }
}
