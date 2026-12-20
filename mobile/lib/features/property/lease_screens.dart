import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../rentals/rental_common.dart';
import '../../ui/empty_note.dart';

String leaseStatus(AppLocalizations t, String? s) => switch (s) {
      'accepted' => t.lsAccepted,
      'confirmed' => t.lsConfirmed,
      'active' => t.lsActive,
      'ended' => t.lsEnded,
      'declined' => t.lsDeclined,
      'cancelled' => t.lsCancelled,
      'disputed' => t.lsDisputed,
      _ => s ?? '',
    };

String offerStatus(AppLocalizations t, String? s) => switch (s) {
      'sent' => t.lsOfferSent,
      'superseded' => t.lsOfferSuperseded,
      'withdrawn' => t.lsOfferWithdrawn,
      'accepted' => t.lsAccepted,
      'declined' => t.lsDeclined,
      'expired' => t.lsOfferExpired,
      _ => s ?? '',
    };

String periodName(AppLocalizations t, String? p) => switch (p) { 'day' => t.prPerDay, 'year' => t.prPerYear, _ => t.prPerMonth };

/// All terms of one offer version, as plain lines.
class LeaseOfferTerms extends StatelessWidget {
  const LeaseOfferTerms(this.o, {super.key});

  final Map<String, dynamic> o;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    String? money(Object? v) => v == null ? null : 'LKR ${formatLkr(v as String)}';
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(t.lsVersion(o['version'] as int? ?? 1, offerStatus(t, o['status'] as String?)), style: Theme.of(context).textTheme.titleSmall),
      LabeledLine(t.lsUnit, o['unit'] as String?),
      LabeledLine(t.lsPeriod, '${o['start_date']} → ${o['end_date']}'),
      LabeledLine(t.prRent, '${money(o['rent'])} / ${periodName(t, o['rent_period'] as String?)}'),
      LabeledLine(t.lsSchedule, o['payment_schedule'] as String?),
      LabeledLine(t.prDeposit, money(o['deposit'])),
      LabeledLine(t.prAdvance, money(o['advance'])),
      LabeledLine(t.lsFees, o['fees'] as String?),
      LabeledLine(t.lsInclusions, o['inclusions'] as String?),
      LabeledLine(t.lsRestrictions, o['restrictions'] as String?),
      LabeledLine(t.lsMaintenance, o['maintenance'] as String?),
      LabeledLine(t.prNotice, o['notice_days'] == null ? null : t.prDays(o['notice_days'] as int)),
      LabeledLine(t.lsRenewal, o['renewal'] as String?),
      LabeledLine(t.lsConditions, o['conditions'] as String?),
      LabeledLine(t.lsValidUntil, o['valid_until'] as String?),
    ]);
  }
}

/// Lease offers on an inquiry (WH-06): owner sends / withdraws versions; seeker accepts the exact version after reading
/// the current lease terms, or declines. Shown only while the `lease` module is on.
class LeaseOffersSection extends StatefulWidget {
  const LeaseOffersSection({super.key, required this.actorId, required this.inquiryId, required this.owner, required this.open});

  final String actorId;
  final String inquiryId;
  final bool owner;
  final bool open;

  @override
  State<LeaseOffersSection> createState() => _LeaseOffersSectionState();
}

class _LeaseOffersSectionState extends State<LeaseOffersSection> {
  List<Map<String, dynamic>>? _offers;
  String? _error;
  bool _busy = false;
  final Map<String, IdempotencyKey> _keys = {};

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final o = await AppScope.of(context).property.leaseOffers(widget.actorId, widget.inquiryId);
      if (mounted) {
        setState(() {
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

  Future<void> _run(Future<Object?> Function() op) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await op();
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

  Future<void> _accept(Map<String, dynamic> o) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    Map<String, dynamic> terms;
    try {
      terms = await state.property.leaseTerms();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
      return;
    }
    if (!mounted) {
      return;
    }
    if (terms['published'] != true) {
      setState(() => _error = t.lsTermsMissing);
      return;
    }
    var ack = false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(terms['title'] as String? ?? t.lsTerms),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(terms['body'] as String? ?? ''),
              const SizedBox(height: 12),
              CheckboxListTile(
                key: const Key('ls-ack'),
                contentPadding: EdgeInsets.zero,
                value: ack,
                title: Text(t.lsAcknowledge(o['version'] as int? ?? 1)),
                onChanged: (v) => setD(() => ack = v ?? false),
              ),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
            FilledButton(key: const Key('ls-accept-ok'), onPressed: ack ? () => Navigator.of(ctx).pop(true) : null, child: Text(t.lsAccept)),
          ],
        ),
      ),
    );
    if (ok != true) {
      return;
    }
    final key = _keys.putIfAbsent(o['id'] as String, IdempotencyKey.new);
    setState(() => _busy = true);
    try {
      final lease = await state.property.acceptLeaseOffer(widget.actorId, o['id'] as String, o['version'] as int, terms['version'] as int, locale, key);
      await nav.push(MaterialPageRoute<void>(builder: (_) => LeaseScreen(actorId: widget.actorId, leaseId: lease['id'] as String)));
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

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final offers = _offers ?? const <Map<String, dynamic>>[];
    final latest = offers.isEmpty ? null : offers.first;
    final sent = latest != null && latest['status'] == 'sent';
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(t.lsOffers, style: Theme.of(context).textTheme.titleMedium),
      Text(t.lsNotAgreement, style: Theme.of(context).textTheme.bodySmall),
      if (_error != null) ErrorBanner(message: _error!),
      if (_offers != null && offers.isEmpty) Text(widget.owner ? t.lsNoOffersOwner : t.lsNoOffersSeeker),
      if (latest != null)
        Card(
          key: const Key('ls-latest'),
          child: Padding(
            padding: const EdgeInsets.all(12),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              LeaseOfferTerms(latest),
              Wrap(spacing: 8, children: [
                if (!widget.owner && sent) ...[
                  FilledButton(key: const Key('ls-accept'), onPressed: _busy ? null : () => _accept(latest), child: Text(t.lsAccept)),
                  TextButton(
                    key: const Key('ls-decline'),
                    onPressed: _busy ? null : () => _run(() => state.property.closeLeaseOffer(widget.actorId, latest['id'] as String, 'decline')),
                    child: Text(t.prDecline),
                  ),
                ],
                if (widget.owner && sent)
                  TextButton(
                    key: const Key('ls-withdraw'),
                    onPressed: _busy ? null : () => _run(() => state.property.closeLeaseOffer(widget.actorId, latest['id'] as String, 'withdraw')),
                    child: Text(t.prWithdraw),
                  ),
              ]),
            ]),
          ),
        ),
      if (offers.length > 1)
        ExpansionTile(
          key: const Key('ls-history'),
          tilePadding: EdgeInsets.zero,
          title: Text(t.lsEarlierVersions(offers.length - 1)),
          children: [for (final o in offers.skip(1)) Padding(padding: const EdgeInsets.only(bottom: 8), child: LeaseOfferTerms(o))],
        ),
      if (widget.owner && widget.open)
        OutlinedButton.icon(
          key: const Key('ls-send'),
          icon: const Icon(Icons.description_outlined),
          label: Text(latest == null ? t.lsSendOffer : t.lsSendNewVersion),
          onPressed: _busy
              ? null
              : () async {
                  final sentOk = await Navigator.of(context).push<bool>(MaterialPageRoute(
                    builder: (_) => LeaseOfferFormScreen(actorId: widget.actorId, inquiryId: widget.inquiryId, previous: latest),
                  ));
                  if (sentOk == true) {
                    await _load();
                  }
                },
        ),
    ]);
  }
}

/// Owner's offer form. Sending again creates a new version; the earlier one is kept unchanged.
class LeaseOfferFormScreen extends StatefulWidget {
  const LeaseOfferFormScreen({super.key, required this.actorId, required this.inquiryId, this.previous});

  final String actorId;
  final String inquiryId;
  final Map<String, dynamic>? previous;

  @override
  State<LeaseOfferFormScreen> createState() => _LeaseOfferFormScreenState();
}

class _LeaseOfferFormScreenState extends State<LeaseOfferFormScreen> {
  final _form = GlobalKey<FormState>();
  late final Map<String, String> _v;
  late String _period;
  String? _start;
  String? _end;
  String? _validUntil;
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,11}(\.\d{1,2})?$');

  @override
  void initState() {
    super.initState();
    final p = widget.previous ?? const <String, dynamic>{};
    String s(Object? x) => x?.toString() ?? '';
    _v = {
      'unit': s(p['unit']), 'rent': s(p['rent']), 'payment_schedule': s(p['payment_schedule']), 'deposit': s(p['deposit']), 'advance': s(p['advance']),
      'fees': s(p['fees']), 'inclusions': s(p['inclusions']), 'restrictions': s(p['restrictions']), 'maintenance': s(p['maintenance']),
      'notice_days': s(p['notice_days']), 'renewal': s(p['renewal']), 'conditions': s(p['conditions']),
    };
    _period = p['rent_period'] as String? ?? 'month';
    _start = p['start_date'] as String?;
    _end = p['end_date'] as String?;
    _validUntil = p['valid_until'] as String?;
  }

  Future<void> _send() async {
    final t = AppLocalizations.of(context);
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    if (_start == null || _end == null || _validUntil == null || _end!.compareTo(_start!) < 0 || _validUntil!.compareTo(_start!) > 0) {
      setState(() => _error = t.lsDatesInvalid);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.property.sendLeaseOffer(widget.actorId, widget.inquiryId, {
        'unit': _v['unit']!.trim(), 'start_date': _start, 'end_date': _end, 'rent': _v['rent']!.trim(), 'rent_period': _period,
        'payment_schedule': _v['payment_schedule']!.trim(), 'deposit': opt('deposit'), 'advance': opt('advance'), 'fees': opt('fees'),
        'inclusions': opt('inclusions'), 'restrictions': opt('restrictions'), 'maintenance': opt('maintenance'),
        'notice_days': int.tryParse(_v['notice_days']!.trim()), 'renewal': opt('renewal'), 'conditions': opt('conditions'), 'valid_until': _validUntil,
      });
      nav.pop(true);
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
    String? check(String? x, {bool required = false, RegExp? re, bool integer = false}) {
      final s = (x ?? '').trim();
      if (required && s.length < 2) {
        return t.fieldRequired;
      }
      if (s.contains(RegExp('[<>]'))) {
        return t.adNoMarkup;
      }
      if (re != null && s.isNotEmpty && !re.hasMatch(s)) {
        return t.enterPrice;
      }
      if (integer && s.isNotEmpty && ((int.tryParse(s) ?? 0) < 1 || int.parse(s) > 730)) {
        return t.prNumberInvalid;
      }
      return null;
    }

    Widget field(String k, String label, {int max = 500, int lines = 1, bool required = false, RegExp? re, bool integer = false}) => TextFormField(
          key: Key('lo-$k'),
          initialValue: _v[k],
          maxLength: max,
          maxLines: lines,
          keyboardType: re != null || integer ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) => check(x, required: required, re: re, integer: integer),
        );
    Widget date(String key, String label, String? value, void Function(String) set) => ListTile(
          key: Key(key),
          contentPadding: EdgeInsets.zero,
          title: Text(label),
          subtitle: Text(value ?? '—'),
          trailing: const Icon(Icons.calendar_today),
          onTap: () async {
            final d = await pickDate(context, value);
            if (d != null) {
              setState(() => set(d));
            }
          },
        );
    return Scaffold(
      appBar: AppBar(title: Text(widget.previous == null ? t.lsSendOffer : t.lsSendNewVersion)),
      body: Form(
        key: _form,
        child: ListView(
          key: const Key('lo-form'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            Text(t.lsVersionNote, style: Theme.of(context).textTheme.bodySmall),
            field('unit', t.lsUnit, max: 120, required: true),
            date('lo-start', t.lsStart, _start, (d) => _start = d),
            date('lo-end', t.lsEnd, _end, (d) => _end = d),
            field('rent', t.prRentField, max: 14, required: true, re: _money),
            DropdownButtonFormField<String>(
              key: const Key('lo-period'),
              initialValue: _period,
              decoration: InputDecoration(labelText: t.prPricePeriod),
              items: [
                DropdownMenuItem(value: 'day', child: Text(t.prPerDay)),
                DropdownMenuItem(value: 'month', child: Text(t.prPerMonth)),
                DropdownMenuItem(value: 'year', child: Text(t.prPerYear)),
              ],
              onChanged: (v) => setState(() => _period = v ?? 'month'),
            ),
            field('payment_schedule', t.lsSchedule, max: 300, required: true),
            field('deposit', t.prDeposit, max: 14, re: _money),
            field('advance', t.prAdvance, max: 14, re: _money),
            field('fees', t.lsFees),
            field('inclusions', t.lsInclusions),
            field('restrictions', t.lsRestrictions),
            field('maintenance', t.lsMaintenance),
            field('notice_days', t.prNoticeField, max: 3, integer: true),
            field('renewal', t.lsRenewal),
            field('conditions', t.lsConditions, max: 2000, lines: 3),
            date('lo-valid', t.lsValidUntil, _validUntil, (d) => _validUntil = d),
            Text(t.lsNotAgreement, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 16),
            FilledButton(key: const Key('lo-send'), onPressed: _busy ? null : _send, child: Text(t.lsSendOffer)),
          ],
        ),
      ),
    );
  }
}

/// My lease records (owner or seeker).
class MyLeasesScreen extends StatefulWidget {
  const MyLeasesScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyLeasesScreen> createState() => _MyLeasesScreenState();
}

class _MyLeasesScreenState extends State<MyLeasesScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).property.myLeases(widget.actorId);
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
      appBar: AppBar(title: Text(t.lsMyLeases)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(key: const Key('ls-list'), padding: const EdgeInsets.all(16), children: [
          if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
          if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (list != null && list.isEmpty) EmptyNote(t.lsNone, icon: Icons.description_outlined),
          for (final l in list ?? const <Map<String, dynamic>>[])
            Card(
              child: ListTile(
                key: Key('ls-${l['id']}'),
                title: Text((l['listing'] as Map?)?['title'] as String? ?? ''),
                subtitle: Text('${l['number']} · ${l['start_date']} → ${l['end_date']}\n${l['side'] == 'owner' ? t.prOwner : t.lsTenant} · ${l['other_party']}'),
                isThreeLine: true,
                trailing: Text(leaseStatus(t, l['status'] as String?)),
                onTap: () async {
                  await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LeaseScreen(actorId: widget.actorId, leaseId: l['id'] as String)));
                  await _load();
                },
              ),
            ),
        ]),
      ),
    );
  }
}

/// One lease record: terms, status actions (owner confirm/decline, cancel before start) and append-only records.
class LeaseScreen extends StatefulWidget {
  const LeaseScreen({super.key, required this.actorId, required this.leaseId});

  final String actorId;
  final String leaseId;

  @override
  State<LeaseScreen> createState() => _LeaseScreenState();
}

class _LeaseScreenState extends State<LeaseScreen> {
  static const _kinds = ['handover', 'note', 'payment_declared', 'renewal_request', 'termination_notice', 'dispute', 'return'];

  Map<String, dynamic>? _l;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).property.lease(widget.actorId, widget.leaseId);
      if (mounted) {
        setState(() {
          _l = l;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _run(Future<Object?> Function() op) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await op();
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

  Future<void> _withReason(String action, String title) async {
    final state = AppScope.of(context);
    final t = AppLocalizations.of(context);
    final r = await askText(context, title, hint: t.reasonRequired, maxLength: 300, okLabel: title);
    if (r != null && r.trim().isNotEmpty) {
      await _run(() => state.property.leaseTransition(widget.actorId, widget.leaseId, action, reason: r.trim()));
    }
  }

  String kindName(AppLocalizations t, String? k) => switch (k) {
        'handover' => t.lsKHandover,
        'note' => t.lsKNote,
        'payment_declared' => t.lsKPayment,
        'renewal_request' => t.lsKRenewal,
        'termination_notice' => t.lsKTermination,
        'return' => t.lsKReturn,
        'dispute' => t.lsKDispute,
        _ => t.lsKStatus,
      };

  Future<void> _addRecord(bool owner, String status) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final kinds = _kinds.where((k) => k != 'return' || (owner && status == 'active')).toList();
    var kind = status == 'accepted' ? 'note' : kinds.first;
    var body = '';
    var amount = '';
    String? problem;
    final data = await showDialog<Map<String, Object?>>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(t.lsAddRecord),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              DropdownButtonFormField<String>(
                key: const Key('lr-kind'),
                initialValue: kind,
                isExpanded: true,
                items: [for (final k in status == 'accepted' ? const ['note'] : kinds) DropdownMenuItem(value: k, child: Text(kindName(t, k)))],
                onChanged: (v) => setD(() => kind = v ?? kind),
              ),
              TextFormField(key: const Key('lr-body'), maxLength: 2000, maxLines: 3, decoration: InputDecoration(labelText: t.lsRecordText), onChanged: (v) => body = v),
              if (kind == 'payment_declared')
                TextFormField(
                  key: const Key('lr-amount'),
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: t.lsAmount),
                  onChanged: (v) => amount = v.trim(),
                ),
              if (kind == 'payment_declared') Text(t.lsPaymentNote, style: Theme.of(ctx).textTheme.bodySmall),
              if (problem != null) Text(problem!, style: TextStyle(color: Theme.of(ctx).colorScheme.error)),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(t.cancel)),
            FilledButton(
              key: const Key('lr-save'),
              onPressed: () {
                final bad = body.trim().length < 2
                    ? t.fieldRequired
                    : body.contains(RegExp('[<>]'))
                        ? t.adNoMarkup
                        : (amount.isNotEmpty && !RegExp(r'^\d{1,11}(\.\d{1,2})?$').hasMatch(amount))
                            ? t.enterPrice
                            : null;
                if (bad != null) {
                  setD(() => problem = bad);
                  return;
                }
                Navigator.of(ctx).pop({'kind': kind, 'body': body.trim(), if (amount.isNotEmpty) 'amount': amount});
              },
              child: Text(t.save),
            ),
          ],
        ),
      ),
    );
    if (data != null) {
      await _run(() => state.property.leaseRecord(widget.actorId, widget.leaseId, data));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final l = _l;
    final owner = l?['side'] == 'owner';
    final status = l?['status'] as String? ?? '';
    final today = ymd(colomboToday());
    final beforeStart = (l?['start_date'] as String? ?? '').compareTo(today) > 0;
    final events = ((l?['events'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text(l?['number'] as String? ?? t.lsMyLeases)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(key: const Key('ls-page'), padding: const EdgeInsets.all(16), children: [
          if (_error != null) ErrorBanner(message: _error!),
          if (l == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (l != null) ...[
            Text((l['listing'] as Map?)?['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
            Text('${leaseStatus(t, status)} · ${owner ? t.prOwner : t.lsTenant} · ${l['other_party']}', key: const Key('ls-status')),
            if (l['exact_address'] != null) LabeledLine(t.lsAddress, l['exact_address'] as String),
            Text(t.lsTermsAcknowledged(l['terms_version'] as int? ?? 1), style: Theme.of(context).textTheme.bodySmall),
            if (l['closed_reason'] != null) ErrorBanner(message: l['closed_reason'] as String),
            const SizedBox(height: 8),
            LeaseOfferTerms((l['offer'] as Map).cast<String, dynamic>()),
            Text(t.lsNotAgreement, style: Theme.of(context).textTheme.bodySmall),
            Wrap(spacing: 8, children: [
              if (owner && status == 'accepted') ...[
                FilledButton(
                  key: const Key('ls-confirm'),
                  onPressed: _busy ? null : () => _run(() => state.property.leaseTransition(widget.actorId, widget.leaseId, 'confirm')),
                  child: Text(t.prConfirm),
                ),
                TextButton(key: const Key('ls-decline-lease'), onPressed: _busy ? null : () => _withReason('decline', t.prDecline), child: Text(t.prDecline)),
              ],
              if ((status == 'accepted' || status == 'confirmed') && beforeStart)
                TextButton(key: const Key('ls-cancel'), onPressed: _busy ? null : () => _withReason('cancel', t.lsCancel), child: Text(t.lsCancel)),
            ]),
            const Divider(height: 32),
            Text(t.lsRecords, style: Theme.of(context).textTheme.titleMedium),
            Text(t.lsRecordsNote, style: Theme.of(context).textTheme.bodySmall),
            for (final e in events)
              ListTile(
                key: Key('le-${e['id']}'),
                contentPadding: EdgeInsets.zero,
                title: Text('${kindName(t, e['kind'] as String?)} · ${e['side'] == 'system' ? t.lsSystem : (e['side'] == 'owner' ? t.prOwner : t.lsTenant)}'),
                subtitle: Text([
                  e['body'] as String? ?? '',
                  if (e['amount'] != null) 'LKR ${formatLkr(e['amount'] as String?)}',
                  (e['created_at'] as String? ?? '').replaceAll('T', ' ').replaceAll('Z', ' UTC'),
                ].join('\n')),
              ),
            if (['accepted', 'confirmed', 'active', 'disputed'].contains(status))
              OutlinedButton.icon(key: const Key('ls-add-record'), icon: const Icon(Icons.add), label: Text(t.lsAddRecord), onPressed: _busy ? null : () => _addRecord(owner, status)),
          ],
        ]),
      ),
    );
  }
}
