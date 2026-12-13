import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'property_common.dart';
import 'property_inquiry_screen.dart';

/// Inquiries I sent (seeker) or received about my listings (owner).
class PropertyInquiriesScreen extends StatefulWidget {
  const PropertyInquiriesScreen({super.key, required this.actorId, required this.owner, this.listingId});

  final String actorId;
  final bool owner;
  final String? listingId;

  @override
  State<PropertyInquiriesScreen> createState() => _PropertyInquiriesScreenState();
}

class _PropertyInquiriesScreenState extends State<PropertyInquiriesScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).property;
    try {
      final l = widget.owner ? await repo.received(widget.actorId, listingId: widget.listingId) : await repo.myInquiries(widget.actorId);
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

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(widget.owner ? t.prReceived : t.prMyInquiries)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('pq-list'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) Text(t.prNoInquiries),
            for (final i in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('pq-${i['id']}'),
                  title: Text((i['listing'] as Map?)?['title'] as String? ?? ''),
                  subtitle: Text('${i['number']} · ${i['purpose'] == 'rent' ? t.prRent : t.prLease} · ${i['intended_use']}'
                      '${widget.owner ? '\n${t.prFrom(i['seeker'] as String? ?? '')}' : ''}'),
                  isThreeLine: widget.owner,
                  trailing: Text(inquiryStatus(t, i['status'] as String?)),
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => PropertyInquiryScreen(actorId: widget.actorId, inquiryId: i['id'] as String)));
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
