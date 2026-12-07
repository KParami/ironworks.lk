import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'provider_request_screen.dart';
import 'request_common.dart';

/// Requests for this provider (IW-032): open, in their services and districts. Who the customer is stays private.
class RequestFeedScreen extends StatefulWidget {
  const RequestFeedScreen({super.key, required this.actorId, this.quotesOnly = false});

  final String actorId;

  /// true = "My quotes" (requests this provider already quoted on).
  final bool quotesOnly;

  @override
  State<RequestFeedScreen> createState() => _RequestFeedScreenState();
}

class _RequestFeedScreenState extends State<RequestFeedScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).requests;
    try {
      final items = widget.quotesOnly ? await repo.myQuotes(widget.actorId) : await repo.feed(widget.actorId);
      if (mounted) {
        setState(() {
          _items = items;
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
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: Text(widget.quotesOnly ? t.myQuotes : t.requestsForYou)),
      body: _error != null
          ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!, key: const Key('feed-error')), OutlinedButton(onPressed: _load, child: Text(t.retry))])
          : items == null
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    key: const Key('request-feed'),
                    padding: const EdgeInsets.all(16),
                    children: [
                      if (items.isEmpty) Text(widget.quotesOnly ? t.noQuotesSent : t.noRequestsForYou, key: const Key('feed-empty')),
                      for (final x in items)
                        Card(
                          child: ListTile(
                            key: Key('feed-${x['id']}'),
                            title: Text(widget.quotesOnly ? ((x['request'] as Map?)?['title'] as String? ?? '') : x['title'] as String? ?? ''),
                            subtitle: Text(widget.quotesOnly
                                ? '${quotePrice(t, x)} · ${quoteStatusName(t, x['status'] as String?)}'
                                : '${x['category_title']} · ${(x['district'] as Map?)?['name'] ?? ''}${x['area'] == null ? '' : ' · ${x['area']}'}\n'
                                    '${timingName(t, x['timing'] as String?)} · ${budgetText(t, x)}'
                                    '${x['my_quote_status'] == null ? '' : '\n${t.yourQuote}: ${quoteStatusName(t, x['my_quote_status'] as String?)}'}'),
                            isThreeLine: true,
                            onTap: () async {
                              await Navigator.of(context).push(MaterialPageRoute<void>(
                                  builder: (_) => ProviderRequestScreen(actorId: widget.actorId, requestId: (widget.quotesOnly ? x['request_id'] : x['id']) as String)));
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
