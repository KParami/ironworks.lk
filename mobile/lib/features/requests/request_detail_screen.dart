import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'quote_thread_screen.dart';
import 'request_common.dart';

/// The customer's own request with all quotes (cheapest first): compare, talk privately, accept one (IW-032/037).
class RequestDetailScreen extends StatefulWidget {
  const RequestDetailScreen({super.key, required this.actorId, required this.requestId});

  final String actorId;
  final String requestId;

  @override
  State<RequestDetailScreen> createState() => _RequestDetailScreenState();
}

class _RequestDetailScreenState extends State<RequestDetailScreen> {
  Map<String, dynamic>? _r;
  String? _error;
  bool _busy = false;
  final Map<String, IdempotencyKey> _acceptKeys = {};

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final r = await AppScope.of(context).requests.show(widget.actorId, widget.requestId);
      if (mounted) {
        setState(() {
          _r = r;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _act(Future<Object?> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _accept(Map<String, dynamic> q) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final ok = await showDialog<bool>(
      context: context,
      builder: (d) => AlertDialog(
        title: Text(t.acceptQuoteTitle),
        content: Text(t.acceptQuoteBody((q['provider'] as Map)['name'] as String? ?? '', quotePrice(t, q))),
        actions: [
          TextButton(onPressed: () => Navigator.of(d).pop(false), child: Text(t.cancel)),
          FilledButton(key: const Key('accept-yes'), onPressed: () => Navigator.of(d).pop(true), child: Text(t.acceptQuote)),
        ],
      ),
    );
    if (ok == true && mounted) {
      final id = q['id'] as String;
      final key = _acceptKeys.putIfAbsent(id, IdempotencyKey.new);
      await _act(() => state.requests.accept(widget.actorId, id, key));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final r = _r;
    if (r == null) {
      return Scaffold(
        appBar: AppBar(title: Text(t.myRequests)),
        body: _error == null
            ? const Center(child: CircularProgressIndicator())
            : ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), OutlinedButton(onPressed: _load, child: Text(t.retry))]),
      );
    }
    final status = r['status'] as String? ?? '';
    final canDecide = status == 'open' || status == 'closed';
    final quotes = (r['quotes'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text(r['title'] as String? ?? '')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('request-detail'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            Text(requestStatusName(t, status), key: const Key('request-status'), style: Theme.of(context).textTheme.titleLarge),
            Text('${r['number']} · ${r['category_title']} · ${(r['district'] as Map?)?['name'] ?? ''}${r['area'] == null ? '' : ' · ${r['area']}'}'),
            Text('${timingName(t, r['timing'] as String?)} · ${budgetText(t, r)}'),
            if (r['hidden_reason'] != null)
              Card(color: Theme.of(context).colorScheme.errorContainer, child: ListTile(title: Text(t.requestHidden), subtitle: Text(r['hidden_reason'] as String))),
            Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: Text(r['description'] as String? ?? '')),
            const Divider(),
            Text(t.quotesTitle, style: Theme.of(context).textTheme.titleMedium),
            if (quotes.isEmpty) Padding(padding: const EdgeInsets.symmetric(vertical: 8), child: Text(t.noQuotesYet, key: const Key('no-quotes'))),
            for (final q in quotes)
              Card(
                key: Key('quote-${q['id']}'),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text((q['provider'] as Map)['name'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium),
                    Text(quotePrice(t, q), style: Theme.of(context).textTheme.titleSmall),
                    Text(quoteStatusName(t, q['status'] as String?)),
                    if ((q['version'] as int? ?? 1) > 1) Text(t.quoteRevised(q['version'] as int)),
                    Padding(padding: const EdgeInsets.symmetric(vertical: 6), child: Text(q['message'] as String? ?? '')),
                    Text(t.quoteValidUntil(q['valid_until'] as String? ?? ''), style: Theme.of(context).textTheme.bodySmall),
                    Wrap(spacing: 8, children: [
                      OutlinedButton.icon(
                        key: Key('quote-messages-${q['id']}'),
                        icon: const Icon(Icons.chat_bubble_outline),
                        label: Text((q['unread'] as int? ?? 0) > 0 ? t.messagesUnread(q['unread'] as int) : t.messagesTitle),
                        onPressed: () async {
                          await Navigator.of(context).push(MaterialPageRoute<void>(
                              builder: (_) => QuoteThreadScreen(actorId: widget.actorId, quoteId: q['id'] as String, title: (q['provider'] as Map)['name'] as String? ?? '')));
                          await _load();
                        },
                      ),
                      if (canDecide && q['status'] == 'active')
                        FilledButton(key: Key('quote-accept-${q['id']}'), onPressed: _busy ? null : () => _accept(q), child: Text(t.acceptQuote)),
                    ]),
                  ]),
                ),
              ),
            if (canDecide)
              TextButton(
                key: const Key('request-cancel'),
                onPressed: _busy ? null : () => _act(() => state.requests.cancel(widget.actorId, widget.requestId)),
                child: Text(t.cancelRequest),
              ),
          ],
        ),
      ),
    );
  }
}
