import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../core/materials_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/thread_screen.dart';
import '../rentals/rental_common.dart';
import '../safety/safety_menu.dart';
import 'material_common.dart';
import 'material_order_screen.dart';
import '../../ui/empty_note.dart';

String rfqStatusName(AppLocalizations t, String? s) => switch (s) {
      'open' => t.rfqOpen,
      'closed' => t.rfqClosed,
      'awarded' => t.rfqAwarded,
      'cancelled' => t.rfqCancelled,
      _ => s ?? '',
    };

String quoteStatusName(AppLocalizations t, String? s) => switch (s) {
      'active' => t.mqActive,
      'accepted' => t.mqAccepted,
      'declined' => t.mqDeclined,
      'withdrawn' => t.mqWithdrawn,
      _ => s ?? '',
    };

String fulfilmentName(AppLocalizations t, String? s) => switch (s) {
      'delivery' => t.rfqDelivery,
      'collection' => t.rfqCollection,
      _ => t.rfqEither,
    };

String _lkr(Object? v) => v == null ? '—' : 'LKR ${formatLkr(v.toString())}';

String _plusDays(int n) => ymd(colomboToday().add(Duration(days: n)));

/// Lines of a request (read only).
class RfqLines extends StatelessWidget {
  const RfqLines({super.key, required this.rfq});

  final Map<String, dynamic> rfq;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final items = ((rfq['items'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      for (final i in items)
        ListTile(
          dense: true,
          leading: CircleAvatar(radius: 12, child: Text('${i['line_no']}', style: const TextStyle(fontSize: 11))),
          title: Text(i['description'] as String? ?? ''),
          subtitle: Text('${(i['category'] as Map?)?['title'] ?? ''} · ${i['quantity']} ${unitName(t, i['unit'] as String?)}'),
        ),
    ]);
  }
}

// ---------------------------------------------------------------------------------------------------- customer

/// The customer's requests for quotation.
class MyRfqsScreen extends StatefulWidget {
  const MyRfqsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyRfqsScreen> createState() => _MyRfqsScreenState();
}

class _MyRfqsScreenState extends State<MyRfqsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).materials.myRfqs(widget.actorId);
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

  Future<void> _open(Widget page) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page));
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(t.rfqMine)),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('rfq-new'),
        icon: const Icon(Icons.add),
        label: Text(t.rfqNew),
        onPressed: () => _open(RfqFormScreen(actorId: widget.actorId)),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            Text(t.rfqIntro),
            if (_error != null) ErrorBanner(message: _error!),
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.rfqNone, key: const Key('rfq-none'), icon: Icons.request_quote_outlined),
            for (final r in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('rfq-${r['id']}'),
                  title: Text(r['title'] as String? ?? ''),
                  subtitle: Text('${r['number']} · ${rfqStatusName(t, r['status'] as String?)} · ${t.rfqQuotesCount((r['quotes_count'] as num?)?.toInt() ?? 0)}'),
                  onTap: () => _open(RfqDetailScreen(actorId: widget.actorId, rfqId: r['id'] as String)),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class _LineDraft {
  final description = TextEditingController();
  final quantity = TextEditingController();
  String? category;
  String unit = 'piece';

  void dispose() {
    description.dispose();
    quantity.dispose();
  }
}

/// New request for quotation with several lines (a BOQ).
class RfqFormScreen extends StatefulWidget {
  const RfqFormScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<RfqFormScreen> createState() => _RfqFormScreenState();
}

class _RfqFormScreenState extends State<RfqFormScreen> {
  final _key = IdempotencyKey();
  final _title = TextEditingController();
  final _notes = TextEditingController();
  final _town = TextEditingController();
  final _site = TextEditingController();
  final List<_LineDraft> _lines = [_LineDraft()];
  List<Map<String, dynamic>> _cats = [];
  List<Map<String, dynamic>> _districts = [];
  String? _district;
  String _requiredBy = _plusDays(14);
  String _fulfilment = 'delivery';
  bool _alternatives = false;
  int _closesIn = 7;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
  }

  @override
  void dispose() {
    for (final c in [_title, _notes, _town, _site]) {
      c.dispose();
    }
    for (final l in _lines) {
      l.dispose();
    }
    super.dispose();
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'materials');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _cats = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  String? _opt(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> _save() async {
    final t = AppLocalizations.of(context);
    final linesOk = _lines.every((l) => l.category != null && l.description.text.trim().length >= 3 && RegExp(r'^\d{1,10}(\.\d{1,3})?$').hasMatch(l.quantity.text.trim()));
    if (_title.text.trim().length < 5 || _district == null || _town.text.trim().length < 2 || !linesOk) {
      setState(() => _error = t.fieldRequired);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.materials.createRfq(widget.actorId, {
        'title': _title.text.trim(), 'notes': _opt(_notes), 'source_locale': locale, 'district': _district, 'town': _town.text.trim(),
        'site_access': _opt(_site), 'required_by': _requiredBy, 'fulfilment': _fulfilment, 'alternatives_allowed': _alternatives, 'closes_in_days': _closesIn,
        'items': [
          for (final l in _lines) {'category': l.category, 'description': l.description.text.trim(), 'quantity': l.quantity.text.trim(), 'unit': l.unit},
        ],
      }, _key);
      nav.pop();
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

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    return Scaffold(
      appBar: AppBar(title: Text(t.rfqNew)),
      body: ListView(
        key: const Key('rfq-form'),
        padding: const EdgeInsets.all(16),
        children: [
          TextField(key: const Key('rfq-title'), controller: _title, maxLength: 120, decoration: InputDecoration(labelText: t.rfqTitle)),
          Text(t.rfqLines, style: Theme.of(context).textTheme.titleMedium),
          for (final (i, l) in _lines.indexed)
            Card(
              key: Key('rfq-line-$i'),
              child: Padding(
                padding: const EdgeInsets.all(8),
                child: Column(children: [
                  DropdownButtonFormField<String>(
                    key: Key('rfq-line-$i-cat'),
                    initialValue: l.category,
                    isExpanded: true,
                    decoration: InputDecoration(labelText: t.rfqCategory),
                    items: [for (final c in _cats) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
                    onChanged: (v) => setState(() => l.category = v),
                  ),
                  TextField(key: Key('rfq-line-$i-desc'), controller: l.description, maxLength: 300, decoration: InputDecoration(labelText: t.rfqSpec)),
                  Row(children: [
                    Expanded(
                      child: TextField(
                        key: Key('rfq-line-$i-qty'),
                        controller: l.quantity,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: InputDecoration(labelText: t.rfqQuantity),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        key: Key('rfq-line-$i-unit'),
                        initialValue: l.unit,
                        isExpanded: true,
                        decoration: InputDecoration(labelText: t.rfqUnit),
                        items: [for (final u in MaterialsRepository.units) DropdownMenuItem(value: u, child: Text(unitName(t, u)))],
                        onChanged: (v) => setState(() => l.unit = v ?? 'piece'),
                      ),
                    ),
                  ]),
                  if (_lines.length > 1)
                    Align(
                      alignment: AlignmentDirectional.centerEnd,
                      child: TextButton(
                        key: Key('rfq-line-$i-remove'),
                        onPressed: () => setState(() => _lines.removeAt(i).dispose()),
                        child: Text(t.rfqRemoveLine),
                      ),
                    ),
                ]),
              ),
            ),
          if (_lines.length < 50)
            TextButton.icon(key: const Key('rfq-add-line'), icon: const Icon(Icons.add), label: Text(t.rfqAddLine), onPressed: () => setState(() => _lines.add(_LineDraft()))),
          DropdownButtonFormField<String>(
            key: const Key('rfq-district'),
            initialValue: _district,
            isExpanded: true,
            decoration: InputDecoration(labelText: t.district),
            items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
            onChanged: (v) => setState(() => _district = v),
          ),
          TextField(key: const Key('rfq-town'), controller: _town, maxLength: 60, decoration: InputDecoration(labelText: t.rfqTown)),
          ListTile(
            key: const Key('rfq-required-by'),
            contentPadding: EdgeInsets.zero,
            title: Text(t.rfqRequiredBy),
            subtitle: Text(_requiredBy),
            trailing: const Icon(Icons.event),
            onTap: () async {
              final d = await pickDate(context, _requiredBy, first: colomboToday().add(const Duration(days: 1)));
              if (d != null) {
                setState(() => _requiredBy = d);
              }
            },
          ),
          Wrap(spacing: 8, children: [
            for (final f in const ['delivery', 'collection', 'either'])
              ChoiceChip(key: Key('rfq-ful-$f'), label: Text(fulfilmentName(t, f)), selected: _fulfilment == f, onSelected: (_) => setState(() => _fulfilment = f)),
          ]),
          Text(t.rfqClosesIn, style: Theme.of(context).textTheme.titleSmall),
          Wrap(spacing: 8, children: [
            for (final n in const [3, 7, 14])
              ChoiceChip(key: Key('rfq-close-$n'), label: Text(t.rfqDays(n)), selected: _closesIn == n, onSelected: (_) => setState(() => _closesIn = n)),
          ]),
          SwitchListTile(key: const Key('rfq-alt'), value: _alternatives, title: Text(t.rfqAlternatives), onChanged: (v) => setState(() => _alternatives = v)),
          TextField(key: const Key('rfq-site'), controller: _site, maxLength: 1000, maxLines: 2, decoration: InputDecoration(labelText: t.rfqSiteAccess, helperText: t.rfqSiteAccessHelp, helperMaxLines: 3)),
          TextField(key: const Key('rfq-notes'), controller: _notes, maxLength: 2000, maxLines: 3, decoration: InputDecoration(labelText: t.rfqNotes)),
          if (_error != null) ErrorBanner(message: _error!),
          FilledButton(key: const Key('rfq-send'), onPressed: _busy ? null : _save, child: Text(t.rfqSend)),
        ],
      ),
    );
  }
}

/// A quote version as a compact block (lines + totals).
class QuoteVersionView extends StatelessWidget {
  const QuoteVersionView({super.key, required this.version, required this.rfq});

  final Map<String, dynamic> version;
  final Map<String, dynamic> rfq;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final items = {for (final i in ((rfq['items'] as List?) ?? const []).cast<Map<String, dynamic>>()) i['id']: i};
    final lines = ((version['lines'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      for (final l in lines)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: 2),
          child: Text(
            l['available'] == true
                ? '${items[l['item_id']]?['line_no'] ?? ''}. ${l['quantity']} × ${_lkr(l['unit_price'])} = ${_lkr(l['line_total'])}'
                    '${l['offered_spec'] != null ? ' · ${l['offered_spec']}' : ''}${l['alternative'] == true ? ' (${t.mqAlternative})' : ''}'
                : '${items[l['item_id']]?['line_no'] ?? ''}. ${t.mqNotAvailable}',
          ),
        ),
      LabeledLine(t.mqGoods, _lkr(version['items_total'])),
      LabeledLine(t.mqDeliveryFee, _lkr(version['delivery_fee'])),
      LabeledLine(t.mqLoadingFee, _lkr(version['loading_fee'])),
      LabeledLine(t.mqDiscount, _lkr(version['discount'])),
      LabeledLine(t.mqTax, '${_lkr(version['tax'])}${version['tax_note'] != null ? ' (${version['tax_note']})' : ''}'),
      Text('${t.mqTotal}: ${_lkr(version['total'])}', style: Theme.of(context).textTheme.titleMedium),
      LabeledLine(t.mqValidUntil, version['valid_until'] as String?),
      LabeledLine(t.mqAvailableFrom, version['available_from'] as String?),
      LabeledLine(t.mqFulfilment, fulfilmentName(t, version['fulfilment'] as String?)),
      if (version['notes'] != null) Text(version['notes'] as String),
    ]);
  }
}

void _openThread(BuildContext context, String actorId, String quoteId, String title) {
  final repo = AppScope.of(context).materials;
  Navigator.of(context).push(MaterialPageRoute<void>(
    builder: (_) => ThreadScreen(
      title: title,
      load: () => repo.quoteMessages(actorId, quoteId),
      send: (b) => repo.sendQuoteMessage(actorId, quoteId, b),
      actions: [SafetyMenu.conversation(actorId: actorId, kind: 'material_quote', id: quoteId)],
    ),
  ));
}

/// The customer's request with all quotes (cheapest first) and the accept action.
class RfqDetailScreen extends StatefulWidget {
  const RfqDetailScreen({super.key, required this.actorId, required this.rfqId});

  final String actorId;
  final String rfqId;

  @override
  State<RfqDetailScreen> createState() => _RfqDetailScreenState();
}

class _RfqDetailScreenState extends State<RfqDetailScreen> {
  final _acceptKey = IdempotencyKey();
  Map<String, dynamic>? _r;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final r = await AppScope.of(context).materials.myRfq(widget.actorId, widget.rfqId);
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

  Future<void> _run(Future<Object?> Function() f) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await f();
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

  Future<void> _accept(Map<String, dynamic> quote, Map<String, dynamic> version) async {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).materials;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(t.mqAcceptTitle),
        content: Text(t.mqAcceptBody((quote['supplier'] as Map?)?['name'] as String? ?? '', version['version'].toString(), _lkr(version['total']))),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
          FilledButton(key: const Key('mq-accept-ok'), onPressed: () => Navigator.of(ctx).pop(true), child: Text(t.mqAccept)),
        ],
      ),
    );
    if (ok == true) {
      await _run(() => repo.acceptQuote(widget.actorId, widget.rfqId, version['id'] as String, _acceptKey));
      // The accepted quote is now a confirmed order (IW-101m): go straight to it.
      final orderId = _r?['order_id'] as String?;
      if (mounted && _error == null && orderId != null) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(AppLocalizations.of(context).mqOrdered)));
        await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MaterialOrderScreen(actorId: widget.actorId, orderId: orderId)));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).materials;
    final r = _r;
    final status = r?['status'] as String?;
    final quotes = ((r?['quotes'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text(r?['number'] as String? ?? t.rfqMine)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('rfq-detail'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (r == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (r != null) ...[
              Text(r['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text('${rfqStatusName(t, status)} · ${r['town']}, ${(r['district'] as Map?)?['name'] ?? ''}', key: const Key('rfq-status')),
              LabeledLine(t.rfqRequiredBy, r['required_by'] as String?),
              LabeledLine(t.mqFulfilment, fulfilmentName(t, r['fulfilment'] as String?)),
              RfqLines(rfq: r),
              // IW-101m: the accepted quote is now an order.
              if (r['order_id'] != null)
                FilledButton.icon(
                  key: const Key('rfq-order'),
                  icon: const Icon(Icons.local_shipping_outlined),
                  label: Text(t.mqViewOrder),
                  onPressed: () => Navigator.of(context)
                      .push(MaterialPageRoute<void>(builder: (_) => MaterialOrderScreen(actorId: widget.actorId, orderId: r['order_id'] as String))),
                ),
              Wrap(spacing: 8, children: [
                if (status == 'open') OutlinedButton(key: const Key('rfq-close'), onPressed: _busy ? null : () => _run(() => repo.rfqAction(widget.actorId, widget.rfqId, 'close')), child: Text(t.rfqCloseNow)),
                if (status == 'open' || status == 'closed')
                  TextButton(key: const Key('rfq-cancel'), onPressed: _busy ? null : () => _run(() => repo.rfqAction(widget.actorId, widget.rfqId, 'cancel')), child: Text(t.rfqCancel)),
              ]),
              const Divider(height: 24),
              Text(t.rfqQuotesCount(quotes.length), style: Theme.of(context).textTheme.titleMedium),
              if (quotes.isEmpty) Text(t.rfqNoQuotes),
              for (final q in quotes)
                Card(
                  key: Key('mq-${q['id']}'),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Builder(builder: (context) {
                      final versions = ((q['versions'] as List?) ?? const []).cast<Map<String, dynamic>>();
                      final latest = versions.isEmpty ? null : versions.last;
                      return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text('${(q['supplier'] as Map?)?['name'] ?? ''} · ${quoteStatusName(t, q['status'] as String?)} · ${t.mqVersion(latest?['version'] as int? ?? 0)}',
                            style: Theme.of(context).textTheme.titleSmall),
                        if (latest != null) QuoteVersionView(version: latest, rfq: r),
                        Wrap(spacing: 8, children: [
                          if (latest != null && q['status'] == 'active' && (status == 'open' || status == 'closed'))
                            FilledButton(key: Key('mq-accept-${q['id']}'), onPressed: _busy ? null : () => _accept(q, latest), child: Text(t.mqAccept)),
                          OutlinedButton.icon(
                            key: Key('mq-msg-${q['id']}'),
                            icon: const Icon(Icons.chat_bubble_outline),
                            label: Text(t.messagesTitle),
                            onPressed: () => _openThread(context, widget.actorId, q['id'] as String, (q['supplier'] as Map?)?['name'] as String? ?? t.messagesTitle),
                          ),
                        ]),
                      ]);
                    }),
                  ),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------------------------------------------- supplier

/// Open requests suppliers can quote on.
class RfqFeedScreen extends StatefulWidget {
  const RfqFeedScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<RfqFeedScreen> createState() => _RfqFeedScreenState();
}

class _RfqFeedScreenState extends State<RfqFeedScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).materials.rfqFeed(widget.actorId);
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
      appBar: AppBar(title: Text(t.rfqFeed)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.rfqFeedNone, icon: Icons.request_quote_outlined),
            for (final r in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('rfqf-${r['id']}'),
                  title: Text(r['title'] as String? ?? ''),
                  subtitle: Text('${r['town']}, ${(r['district'] as Map?)?['name'] ?? ''} · ${t.rfqLinesCount(((r['items'] as List?) ?? const []).length)} · ${t.rfqRequiredBy}: ${r['required_by']}'),
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => SupplierRfqScreen(actorId: widget.actorId, rfqId: r['id'] as String)));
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

class _AnswerDraft {
  _AnswerDraft(this.itemId, String qty) : quantity = TextEditingController(text: qty);

  final String itemId;
  final TextEditingController quantity;
  final price = TextEditingController();
  final spec = TextEditingController();
  bool available = true;
  bool alternative = false;

  void dispose() {
    quantity.dispose();
    price.dispose();
    spec.dispose();
  }
}

/// A request as a supplier sees it, with the quote form (every line answered; totals come from the server).
class SupplierRfqScreen extends StatefulWidget {
  const SupplierRfqScreen({super.key, required this.actorId, required this.rfqId});

  final String actorId;
  final String rfqId;

  @override
  State<SupplierRfqScreen> createState() => _SupplierRfqScreenState();
}

class _SupplierRfqScreenState extends State<SupplierRfqScreen> {
  Map<String, dynamic>? _r;
  List<_AnswerDraft> _answers = [];
  final _delivery = TextEditingController();
  final _loading = TextEditingController();
  final _discount = TextEditingController();
  final _tax = TextEditingController();
  final _taxNote = TextEditingController();
  final _notes = TextEditingController();
  String _fulfilment = 'delivery';
  String _validUntil = _plusDays(7);
  String _availableFrom = _plusDays(1);
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final c in [_delivery, _loading, _discount, _tax, _taxNote, _notes]) {
      c.dispose();
    }
    for (final a in _answers) {
      a.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final r = await AppScope.of(context).materials.rfqForSupplier(widget.actorId, widget.rfqId);
      if (!mounted) {
        return;
      }
      setState(() {
        _r = r;
        if (_answers.isEmpty) {
          _answers = [
            for (final i in ((r['items'] as List?) ?? const []).cast<Map<String, dynamic>>()) _AnswerDraft(i['id'] as String, i['quantity'] as String? ?? ''),
          ];
          _fulfilment = r['fulfilment'] == 'collection' ? 'collection' : 'delivery';
        }
        _error = null;
      });
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  String? _opt(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> _submit() async {
    final t = AppLocalizations.of(context);
    if (_answers.any((a) => a.available && a.price.text.trim().isEmpty) || _answers.every((a) => !a.available)) {
      setState(() => _error = t.mqAnswerAll);
      return;
    }
    final repo = AppScope.of(context).materials;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await repo.submitQuote(widget.actorId, widget.rfqId, {
        'valid_until': _validUntil, 'available_from': _availableFrom, 'fulfilment': _fulfilment,
        'delivery_fee': _opt(_delivery), 'loading_fee': _opt(_loading), 'discount': _opt(_discount), 'tax': _opt(_tax), 'tax_note': _opt(_taxNote), 'notes': _opt(_notes),
        'lines': [
          for (final a in _answers)
            a.available
                ? {'item_id': a.itemId, 'available': true, 'quantity': a.quantity.text.trim(), 'unit_price': a.price.text.trim(), 'offered_spec': _opt(a.spec), 'alternative': a.alternative}
                : {'item_id': a.itemId, 'available': false, 'offered_spec': _opt(a.spec)},
        ],
      });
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

  Future<void> _withdraw(String quoteId) async {
    final repo = AppScope.of(context).materials;
    try {
      await repo.withdrawQuote(widget.actorId, quoteId);
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Widget _money(String key, TextEditingController c, String label) => TextField(
        key: Key(key),
        controller: c,
        keyboardType: const TextInputType.numberWithOptions(decimal: true),
        decoration: InputDecoration(labelText: label),
      );

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final r = _r;
    final mine = r?['my_quote'] as Map<String, dynamic>?;
    final versions = ((mine?['versions'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final items = {for (final i in ((r?['items'] as List?) ?? const []).cast<Map<String, dynamic>>()) i['id']: i};
    final canQuote = r != null && r['status'] == 'open' && (mine == null || mine['status'] == 'active' || mine['status'] == 'withdrawn');
    return Scaffold(
      appBar: AppBar(title: Text(r?['number'] as String? ?? t.rfqFeed)),
      body: ListView(
        key: const Key('rfqs-page'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) ErrorBanner(message: _error!),
          if (r == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (r != null) ...[
            Text(r['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
            Text('${r['customer'] ?? ''} · ${r['town']}, ${(r['district'] as Map?)?['name'] ?? ''} · ${rfqStatusName(t, r['status'] as String?)}'),
            LabeledLine(t.rfqRequiredBy, r['required_by'] as String?),
            LabeledLine(t.mqFulfilment, fulfilmentName(t, r['fulfilment'] as String?)),
            if (r['alternatives_allowed'] == true) Text(t.rfqAlternativesOk),
            if (r['notes'] != null) Text(r['notes'] as String),
            if (r['site_access'] != null) Card(key: const Key('rfqs-site'), child: ListTile(leading: const Icon(Icons.place_outlined), title: Text(r['site_access'] as String))),
            RfqLines(rfq: r),
            if (mine != null) ...[
              const Divider(height: 24),
              Text('${t.mqMine} · ${quoteStatusName(t, mine['status'] as String?)} · ${t.mqVersion(mine['current_version'] as int? ?? 0)}',
                  key: const Key('rfqs-mine'), style: Theme.of(context).textTheme.titleMedium),
              if (versions.isNotEmpty) QuoteVersionView(version: versions.last, rfq: r),
              Wrap(spacing: 8, children: [
                if (mine['status'] == 'active') TextButton(key: const Key('rfqs-withdraw'), onPressed: () => _withdraw(mine['id'] as String), child: Text(t.mqWithdraw)),
                OutlinedButton.icon(
                  key: const Key('rfqs-msg'),
                  icon: const Icon(Icons.chat_bubble_outline),
                  label: Text(t.messagesTitle),
                  onPressed: () => _openThread(context, widget.actorId, mine['id'] as String, r['title'] as String? ?? t.messagesTitle),
                ),
              ]),
            ],
            if (canQuote) ...[
              const Divider(height: 24),
              Text(mine == null ? t.mqSendQuote : t.mqNewVersion, style: Theme.of(context).textTheme.titleMedium),
              Text(t.mqTotalsHelp, style: Theme.of(context).textTheme.bodySmall),
              for (final a in _answers)
                Card(
                  key: Key('mqa-${a.itemId}'),
                  child: Padding(
                    padding: const EdgeInsets.all(8),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${items[a.itemId]?['line_no']}. ${items[a.itemId]?['description'] ?? ''} (${items[a.itemId]?['quantity']} ${unitName(t, items[a.itemId]?['unit'] as String?)})'),
                      SwitchListTile(
                        key: Key('mqa-${a.itemId}-avail'),
                        contentPadding: EdgeInsets.zero,
                        value: a.available,
                        title: Text(t.mqAvailable),
                        onChanged: (v) => setState(() => a.available = v),
                      ),
                      if (a.available) ...[
                        Row(children: [
                          Expanded(child: _money('mqa-${a.itemId}-qty', a.quantity, t.rfqQuantity)),
                          const SizedBox(width: 8),
                          Expanded(child: _money('mqa-${a.itemId}-price', a.price, t.mqUnitPrice)),
                        ]),
                        TextField(key: Key('mqa-${a.itemId}-spec'), controller: a.spec, maxLength: 300, decoration: InputDecoration(labelText: t.mqOfferedSpec)),
                        if (r['alternatives_allowed'] == true)
                          CheckboxListTile(
                            key: Key('mqa-${a.itemId}-alt'),
                            contentPadding: EdgeInsets.zero,
                            value: a.alternative,
                            title: Text(t.mqAlternative),
                            onChanged: (v) => setState(() => a.alternative = v == true),
                          ),
                      ],
                    ]),
                  ),
                ),
              if (r['fulfilment'] == 'either')
                Wrap(spacing: 8, children: [
                  for (final f in const ['delivery', 'collection'])
                    ChoiceChip(key: Key('mq-ful-$f'), label: Text(fulfilmentName(t, f)), selected: _fulfilment == f, onSelected: (_) => setState(() => _fulfilment = f)),
                ]),
              _money('mq-delivery', _delivery, t.mqDeliveryFee),
              _money('mq-loading', _loading, t.mqLoadingFee),
              _money('mq-discount', _discount, t.mqDiscount),
              _money('mq-tax', _tax, t.mqTax),
              TextField(key: const Key('mq-tax-note'), controller: _taxNote, maxLength: 120, decoration: InputDecoration(labelText: t.mqTaxNote)),
              ListTile(
                key: const Key('mq-valid'),
                contentPadding: EdgeInsets.zero,
                title: Text(t.mqValidUntil),
                subtitle: Text(_validUntil),
                trailing: const Icon(Icons.event),
                onTap: () async {
                  final d = await pickDate(context, _validUntil);
                  if (d != null) {
                    setState(() => _validUntil = d);
                  }
                },
              ),
              ListTile(
                key: const Key('mq-from'),
                contentPadding: EdgeInsets.zero,
                title: Text(t.mqAvailableFrom),
                subtitle: Text(_availableFrom),
                trailing: const Icon(Icons.event),
                onTap: () async {
                  final d = await pickDate(context, _availableFrom);
                  if (d != null) {
                    setState(() => _availableFrom = d);
                  }
                },
              ),
              TextField(key: const Key('mq-notes'), controller: _notes, maxLength: 2000, maxLines: 3, decoration: InputDecoration(labelText: t.rfqNotes)),
              FilledButton(key: const Key('mq-send'), onPressed: _busy ? null : _submit, child: Text(mine == null ? t.mqSendQuote : t.mqNewVersion)),
            ],
          ],
        ],
      ),
    );
  }
}
