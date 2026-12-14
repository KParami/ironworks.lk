import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/thread_screen.dart';
import '../rentals/rental_common.dart';
import 'material_common.dart';
import '../safety/safety_menu.dart';

/// One materials order for either side (IW-093m). Buttons depend on side and status; the server decides again.
class MaterialOrderScreen extends StatefulWidget {
  const MaterialOrderScreen({super.key, required this.actorId, required this.orderId});

  final String actorId;
  final String orderId;

  @override
  State<MaterialOrderScreen> createState() => _MaterialOrderScreenState();
}

class _MaterialOrderScreenState extends State<MaterialOrderScreen> {
  Map<String, dynamic>? _o;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final o = await AppScope.of(context).materials.orderDetail(widget.actorId, widget.orderId);
      if (mounted) {
        setState(() {
          _o = o;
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

  Future<void> _act(String action, [Map<String, Object?> body = const {}, bool idem = false]) =>
      _run(() => AppScope.of(context).materials.act(widget.actorId, widget.orderId, action, body, idem ? IdempotencyKey() : null));

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final o = _o;
    return Scaffold(
      appBar: AppBar(title: Text((o?['number'] as String?) ?? t.materialOrder)),
      body: o == null
          ? (_error != null
              ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))])
              : const Center(child: CircularProgressIndicator()))
          : RefreshIndicator(onRefresh: _load, child: _body(t, o)),
    );
  }

  Widget _body(AppLocalizations t, Map<String, dynamic> o) {
    final repo = AppScope.of(context).materials;
    final supplier = o['side'] == 'supplier';
    final status = o['status'] as String? ?? '';
    final unit = unitName(t, o['unit'] as String?);
    final deliveries = (o['deliveries'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final issues = (o['issues'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final openIssues = issues.any((i) => i['status'] == 'open');
    // IW-101m: an order made from an accepted quote has lines; deliveries and problems name one.
    final fromQuote = o['source'] == 'quote';
    final lines = (o['lines'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final byId = {for (final l in lines) l['id']: l};
    String lineLabel(Map<String, dynamic> l) => '#${l['line_no']} ${l['description']}';
    final anyDelivered = lines.any((l) => l['delivered_qty'] != '0');
    final quote = (o['quote'] as Map?)?.cast<String, dynamic>();
    Widget btn(String key, String label, VoidCallback onTap, {bool primary = false}) => Padding(
          padding: const EdgeInsets.only(top: 8),
          child: primary
              ? FilledButton(key: Key(key), onPressed: _busy ? null : onTap, child: Text(label))
              : OutlinedButton(key: Key(key), onPressed: _busy ? null : onTap, child: Text(label)),
        );
    return ListView(
      key: const Key('mat-order'),
      padding: const EdgeInsets.all(16),
      children: [
        if (_error != null) ErrorBanner(message: _error!),
        Text((o['product'] as Map?)?['name'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
        Chip(key: const Key('mat-status'), label: Text(orderStatusName(t, status))),
        LabeledLine(t.supplierLabel, o['supplier_name'] as String?),
        if (fromQuote) LabeledLine(t.mqFromRequest, (o['rfq'] as Map?)?['number'] as String?),
        if (!fromQuote) ...[
          LabeledLine(t.quantity, '${o['quantity']} $unit'),
          LabeledLine(t.deliveredSoFar, '${o['delivered_qty']} $unit'),
        ],
        if (quote != null)
          Text(
            t.mqBreakdown(formatLkr(quote['items_total'] as String?), formatLkr(quote['loading_fee'] as String?), formatLkr(quote['discount'] as String?),
                formatLkr(quote['tax'] as String?)),
            key: const Key('mat-breakdown'),
          ),
        LabeledLine(t.goodsLabel, 'LKR ${formatLkr(o['goods_amount'] as String?)}'),
        if (o['fulfilment'] == 'deliver') LabeledLine(t.deliveryFee, 'LKR ${formatLkr(o['delivery_fee'] as String?)}'),
        LabeledLine(t.totalLabel, 'LKR ${formatLkr(o['total'] as String?)}'),
        LabeledLine(t.howReceived, o['fulfilment'] == 'deliver' ? t.deliverToSite : t.collectMyself),
        LabeledLine(t.siteDistrict, [((o['site_district'] as Map?)?['name'] as String?) ?? '', o['site_area'] as String? ?? ''].where((s) => s.isNotEmpty).join(' · ')),
        LabeledLine(t.neededBy, o['needed_by'] as String?),
        LabeledLine(t.noteOptional, o['note'] as String?),
        LabeledLine(t.reason, o['reason'] as String?),
        if (supplier && (o['rfq'] as Map?)?['site_access'] != null) LabeledLine(t.rfqSiteAccess, (o['rfq'] as Map)['site_access'] as String?),
        Text(t.paySupplierDirectly, style: Theme.of(context).textTheme.bodySmall),
        for (final l in lines)
          Card(
            key: Key('mat-line-${l['id']}'),
            child: ListTile(
              title: Text(lineLabel(l)),
              subtitle: Text([
                if (l['offered_spec'] != null) '${l['offered_spec']}${l['alternative'] == true ? ' · ${t.mqAlternative}' : ''}',
                t.mqLineProgress(l['delivered_qty'] as String, l['quantity'] as String, unitName(t, l['unit'] as String?)),
              ].join('\n')),
              trailing: Text('LKR ${formatLkr(l['line_total'] as String?)}'),
            ),
          ),
        for (final d in deliveries)
          Card(child: ListTile(leading: const Icon(Icons.local_shipping_outlined), title: Text(byId[d['line_id']] == null
                ? '${d['quantity']} $unit'
                : '${lineLabel(byId[d['line_id']]!)}: ${d['quantity']} ${unitName(t, byId[d['line_id']]!['unit'] as String?)}'), subtitle: Text([d['vehicle'] as String? ?? '', d['note'] as String? ?? ''].where((s) => s.isNotEmpty).join(' · ')))),
        for (final i in issues)
          Card(
            child: ListTile(
              key: Key('issue-${i['id']}'),
              leading: const Icon(Icons.report_problem_outlined),
              title: Text([issueKindName(t, i['kind'] as String?), issueWantsName(t, i['wants'] as String?), if (byId[i['line_id']] != null) lineLabel(byId[i['line_id']]!)].join(' · ')),
              subtitle: Text([i['description'] as String? ?? '', switch (i['status']) { 'agreed' => t.issueAgreed, 'rejected' => t.issueRejected, _ => t.issueOpen }, i['supplier_note'] as String? ?? '']
                  .where((s) => s.isNotEmpty)
                  .join('\n')),
              isThreeLine: true,
              trailing: supplier && i['status'] == 'open'
                  ? Wrap(children: [
                      IconButton(
                        key: Key('issue-agree-${i['id']}'),
                        tooltip: t.agree,
                        icon: const Icon(Icons.check),
                        onPressed: _busy
                            ? null
                            : () async {
                                final n = await askText(context, t.agree, hint: t.noteOptional, required: false);
                                if (n != null) {
                                  await _run(() => repo.answerIssue(widget.actorId, i['id'] as String, true, n.isEmpty ? null : n));
                                }
                              },
                      ),
                      IconButton(
                        key: Key('issue-reject-${i['id']}'),
                        tooltip: t.reject,
                        icon: const Icon(Icons.close),
                        onPressed: _busy
                            ? null
                            : () async {
                                final n = await askText(context, t.reject, hint: t.reasonRequired);
                                if (n != null) {
                                  await _run(() => repo.answerIssue(widget.actorId, i['id'] as String, false, n));
                                }
                              },
                      ),
                    ])
                  : null,
            ),
          ),
        // customer
        if (!supplier && ['placed', 'confirmed'].contains(status))
          btn('mat-cancel', t.cancelOrder, () async {
            final r = await askText(context, t.cancelOrder, hint: t.reasonOptional, required: false, maxLength: 300);
            if (r != null) {
              await _act('cancel', {'reason': r.isEmpty ? null : r});
            }
          }),
        if (!supplier && ['delivered', 'disputed'].contains(status) && !openIssues) btn('mat-received', t.confirmReceived, () => _act('received'), primary: true),
        if (!supplier && (['dispatched', 'delivered', 'disputed'].contains(status) || (fromQuote && anyDelivered && ['confirmed', 'preparing', 'ready'].contains(status))))
          btn('mat-issue', t.reportProblem, () async {
            final data = await Navigator.of(context).push(MaterialPageRoute<Map<String, Object?>>(builder: (_) => _IssueForm(lines: lines)));
            if (data != null) {
              await _act('issues', data);
            }
          }),
        // supplier
        if (supplier && status == 'placed') ...[
          btn('mat-confirm', t.confirmOrder, () => _act('confirm', const {}, true), primary: true),
          btn('mat-decline', t.declineBooking, () async {
            final r = await askText(context, t.declineBooking, hint: t.reasonOptional, required: false, maxLength: 300);
            if (r != null) {
              await _act('decline', {'reason': r.isEmpty ? null : r});
            }
          }),
        ],
        if (supplier && status == 'confirmed') btn('mat-preparing', t.markPreparing, () => _act('preparing')),
        if (supplier && ['confirmed', 'preparing'].contains(status)) btn('mat-ready', t.markReady, () => _act('ready')),
        if (supplier && o['fulfilment'] == 'deliver' && ['confirmed', 'preparing', 'ready'].contains(status)) btn('mat-dispatch', t.markDispatched, () => _act('dispatched')),
        if (supplier && ['confirmed', 'preparing', 'ready', 'dispatched', 'disputed'].contains(status) && o['delivered_qty'] != o['quantity'])
          btn('mat-deliver', t.recordHandedOver, () async {
            final open = [for (final l in lines) if (l['delivered_qty'] != l['quantity']) l];
            final data = await Navigator.of(context).push(MaterialPageRoute<Map<String, Object?>>(builder: (_) => _DeliveryForm(unit: unit, lines: open)));
            if (data != null) {
              await _act('deliveries', data, true);
            }
          }, primary: true),
        if (supplier && ['confirmed', 'preparing', 'ready'].contains(status))
          btn('mat-cancel', t.cancelOrder, () async {
            final r = await askText(context, t.cancelOrder, hint: t.reasonRequired, maxLength: 300);
            if (r != null) {
              await _act('cancel', {'reason': r});
            }
          }),
        btn('mat-messages', t.messagesTitle, () => Navigator.of(context).push(MaterialPageRoute<void>(
            builder: (_) => ThreadScreen(
                  title: o['number'] as String? ?? '',
                  load: () => repo.messages(widget.actorId, widget.orderId),
                  send: (b) => repo.send(widget.actorId, widget.orderId, b),
                  actions: [SafetyMenu.conversation(actorId: widget.actorId, kind: 'material_order', id: widget.orderId)],
                )))),
      ],
    );
  }
}

final _qtyRe = RegExp(r'^\d{1,11}(\.\d{1,3})?$');
final _markup = RegExp('[<>]');

class _DeliveryForm extends StatefulWidget {
  const _DeliveryForm({required this.unit, this.lines = const []});

  final String unit;

  /// Lines still open on a quote order; empty for a product order.
  final List<Map<String, dynamic>> lines;

  @override
  State<_DeliveryForm> createState() => _DeliveryFormState();
}

class _DeliveryFormState extends State<_DeliveryForm> {
  final _form = GlobalKey<FormState>();
  String _qty = '';
  String _vehicle = '';
  String _note = '';
  String? _line;

  @override
  void initState() {
    super.initState();
    _line = widget.lines.isEmpty ? null : widget.lines.first['id'] as String;
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final chosen = widget.lines.where((l) => l['id'] == _line).firstOrNull;
    final unit = chosen == null ? widget.unit : unitName(t, chosen['unit'] as String?);
    return Scaffold(
      appBar: AppBar(title: Text(t.recordHandedOver)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (widget.lines.isNotEmpty)
              DropdownButtonFormField<String>(
                key: const Key('del-line'),
                initialValue: _line,
                isExpanded: true,
                decoration: InputDecoration(labelText: t.mqItem),
                items: [
                  for (final l in widget.lines)
                    DropdownMenuItem(
                      value: l['id'] as String,
                      child: Text('#${l['line_no']} ${l['description']} (${t.mqLineProgress(l['delivered_qty'] as String, l['quantity'] as String, unitName(t, l['unit'] as String?))})',
                          overflow: TextOverflow.ellipsis),
                    ),
                ],
                onChanged: (v) => setState(() => _line = v),
              ),
            TextFormField(
              key: const Key('del-qty'),
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: '${t.quantity} ($unit)'),
              onChanged: (v) => _qty = v.trim(),
              validator: (v) => _qtyRe.hasMatch((v ?? '').trim()) ? null : t.invalidQuantity,
            ),
            TextFormField(key: const Key('del-vehicle'), maxLength: 30, decoration: InputDecoration(labelText: t.vehicle), onChanged: (v) => _vehicle = v.trim(),
                validator: (v) => _markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
            TextFormField(key: const Key('del-note'), maxLength: 500, decoration: InputDecoration(labelText: t.noteOptional), onChanged: (v) => _note = v.trim(),
                validator: (v) => _markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
            const SizedBox(height: 16),
            FilledButton(
              key: const Key('del-save'),
              onPressed: () {
                if (_form.currentState?.validate() ?? false) {
                  Navigator.of(context).pop(<String, Object?>{'quantity': _qty, 'line_id': ?_line, if (_vehicle.isNotEmpty) 'vehicle': _vehicle, if (_note.isNotEmpty) 'note': _note});
                }
              },
              child: Text(t.save),
            ),
          ]),
        ),
      ),
    );
  }
}

class _IssueForm extends StatefulWidget {
  const _IssueForm({this.lines = const []});

  /// Lines of a quote order: the problem may name one.
  final List<Map<String, dynamic>> lines;

  @override
  State<_IssueForm> createState() => _IssueFormState();
}

class _IssueFormState extends State<_IssueForm> {
  final _form = GlobalKey<FormState>();
  String _kind = 'damaged';
  String _wants = 'replacement';
  String _qty = '';
  String _desc = '';
  String? _line;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(t.reportProblem)),
      body: Form(
        key: _form,
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            if (widget.lines.isNotEmpty)
              DropdownButtonFormField<String?>(
                key: const Key('issue-line'),
                initialValue: _line,
                isExpanded: true,
                decoration: InputDecoration(labelText: t.mqItem),
                items: [
                  DropdownMenuItem<String?>(child: Text(t.mqWholeOrder)),
                  for (final l in widget.lines)
                    DropdownMenuItem<String?>(value: l['id'] as String, child: Text('#${l['line_no']} ${l['description']}', overflow: TextOverflow.ellipsis)),
                ],
                onChanged: (v) => setState(() => _line = v),
              ),
            DropdownButtonFormField<String>(
              key: const Key('issue-kind'),
              initialValue: _kind,
              decoration: InputDecoration(labelText: t.problemType),
              items: [for (final k in ['wrong', 'damaged', 'missing', 'quality', 'other']) DropdownMenuItem(value: k, child: Text(issueKindName(t, k)))],
              onChanged: (v) => setState(() => _kind = v ?? 'other'),
            ),
            TextFormField(
              key: const Key('issue-qty'),
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: InputDecoration(labelText: t.howManyOptional),
              onChanged: (v) => _qty = v.trim(),
              validator: (v) => (v ?? '').trim().isEmpty || _qtyRe.hasMatch((v ?? '').trim()) ? null : t.invalidQuantity,
            ),
            TextFormField(
              key: const Key('issue-desc'),
              maxLength: 1000,
              maxLines: 3,
              decoration: InputDecoration(labelText: t.whatHappened),
              onChanged: (v) => _desc = v.trim(),
              validator: (v) => (v ?? '').trim().length < 5 ? t.fieldRequired : (_markup.hasMatch(v ?? '') ? t.adNoMarkup : null),
            ),
            DropdownButtonFormField<String>(
              key: const Key('issue-wants'),
              initialValue: _wants,
              decoration: InputDecoration(labelText: t.whatYouWant),
              items: [for (final k in ['replacement', 'refund', 'return', 'other']) DropdownMenuItem(value: k, child: Text(issueWantsName(t, k)))],
              onChanged: (v) => setState(() => _wants = v ?? 'other'),
            ),
            const SizedBox(height: 16),
            FilledButton(
              key: const Key('issue-save'),
              onPressed: () {
                if (_form.currentState?.validate() ?? false) {
                  Navigator.of(context).pop(<String, Object?>{'kind': _kind, if (_qty.isNotEmpty) 'quantity': _qty, 'description': _desc, 'wants': _wants, 'line_id': ?_line});
                }
              },
              child: Text(t.send),
            ),
          ]),
        ),
      ),
    );
  }
}
