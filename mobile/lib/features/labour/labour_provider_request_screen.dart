import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/thread_screen.dart';
import '../rentals/rental_common.dart';
import 'labour_common.dart';
import 'labour_work_screen.dart';
import '../safety/safety_menu.dart';

/// Provider view of one labour request: send or change an offer naming my workers and their day rates (FR-LAB-04).
/// The customer's identity is never shown. Workers already committed on these dates are refused by the server.
class LabourProviderRequestScreen extends StatefulWidget {
  const LabourProviderRequestScreen({super.key, required this.actorId, required this.requestId});

  final String actorId;
  final String requestId;

  @override
  State<LabourProviderRequestScreen> createState() => _LabourProviderRequestScreenState();
}

class _LabourProviderRequestScreenState extends State<LabourProviderRequestScreen> {
  Map<String, dynamic>? _r;
  List<Map<String, dynamic>> _workers = [];
  final Map<String, String> _chosen = {}; // worker id → skill
  final Map<String, String> _rates = {}; // worker id → day rate
  String? _validUntil;
  String _terms = '';
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).labour;
    try {
      final r = await repo.asProvider(widget.actorId, widget.requestId);
      final w = await repo.workers(widget.actorId);
      if (mounted) {
        setState(() {
          _r = r;
          _workers = w.where((x) => x['active'] == true).toList();
          _error = null;
          final mine = r['my_offer'] as Map<String, dynamic>?;
          _chosen.clear();
          _rates.clear();
          for (final ow in ((mine?['workers'] as List?) ?? const []).cast<Map<String, dynamic>>()) {
            _chosen[ow['worker_id'] as String] = ow['skill'] as String;
            _rates[ow['worker_id'] as String] = ow['day_rate'] as String;
          }
          _validUntil = mine?['valid_until'] as String? ?? r['end_date'] as String?;
          _terms = mine?['terms'] as String? ?? _terms;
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

  Future<void> _submit() async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    if (_chosen.isEmpty) {
      setState(() => _error = t.labPickWorkers);
      return;
    }
    if (_chosen.keys.any((id) => !_money.hasMatch((_rates[id] ?? '').trim()) || RegExp(r'^0+(\.0+)?$').hasMatch(_rates[id]!.trim()))) {
      setState(() => _error = t.enterPrice);
      return;
    }
    if (_terms.contains(RegExp('[<>]'))) {
      setState(() => _error = t.adNoMarkup);
      return;
    }
    await _run(() => state.labour.submitOffer(widget.actorId, widget.requestId, {
          'workers': [for (final e in _chosen.entries) {'worker_id': e.key, 'skill': e.value, 'day_rate': _rates[e.key]!.trim()}],
          'valid_until': _validUntil,
          if (_terms.trim().isNotEmpty) 'terms': _terms.trim(),
        }));
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final r = _r;
    final mine = r?['my_offer'] as Map<String, dynamic>?;
    final editable = r?['status'] == 'open' && (mine == null || mine['status'] == 'active' || mine['status'] == 'withdrawn');
    final positions = ((r?['positions'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text(r?['number'] as String? ?? t.labSupply)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('lab-prov-request'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (r == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (r != null) ...[
              Text(r['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text(labourRequestStatus(t, r['status'] as String?)),
              Text('${datesLine(r)} · ${r['hours']}'),
              Text('${(r['district'] as Map?)?['name'] ?? ''}${r['area'] == null ? '' : ' · ${r['area']}'}'),
              const SizedBox(height: 8),
              Text(r['description'] as String? ?? ''),
              Text(requestExtrasLine(t, r), key: const Key('lab-extras')),
              if (r['qualifications'] != null) Text(t.labQualificationsLine(r['qualifications'] as String)),
              if (r['facilities'] != null) Text(t.labFacilitiesLine(r['facilities'] as String)),
              if (r['safety'] != null) Text(t.labSafetyLine(r['safety'] as String)),
              if (r['budget_day_rate'] != null) Text(t.labBudgetLine(formatLkr(r['budget_day_rate'] as String?))),
              if (mine != null) ...[
                const Divider(height: 32),
                Text(t.labYourOffer(labourOfferStatus(t, mine['status'] as String?)), key: const Key('lab-my-offer'), style: Theme.of(context).textTheme.titleMedium),
                Text(t.labOfferTotal(formatLkr(mine['total'] as String?))),
                Wrap(spacing: 8, children: [
                  if (mine['status'] == 'accepted')
                    FilledButton.icon(
                      key: const Key('lab-prov-work'),
                      icon: const Icon(Icons.fact_check_outlined),
                      label: Text(t.labWorkAttendance),
                      onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourWorkScreen(actorId: widget.actorId, requestId: widget.requestId))),
                    ),
                  OutlinedButton(
                    key: const Key('lab-prov-msg'),
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                      builder: (_) => ThreadScreen(
                        title: r['title'] as String? ?? t.messagesTitle,
                        load: () => state.labour.messages(widget.actorId, mine['id'] as String),
                        send: (body) => state.labour.send(widget.actorId, mine['id'] as String, body),
                        actions: [SafetyMenu.conversation(actorId: widget.actorId, kind: 'labour_offer', id: mine['id'] as String)],
                      ),
                    )),
                    child: Text(t.messagesTitle),
                  ),
                  if (mine['status'] == 'active')
                    TextButton(key: const Key('lab-withdraw'), onPressed: _busy ? null : () => _run(() => state.labour.withdraw(widget.actorId, mine['id'] as String)), child: Text(t.labWithdraw)),
                ]),
              ],
              if (editable) ...[
                const Divider(height: 32),
                Text(mine == null ? t.labSendOffer : t.labChangeOffer, style: Theme.of(context).textTheme.titleMedium),
                if (_workers.isEmpty) Text(t.labNoWorkers),
                for (final p in positions) ...[
                  Padding(
                    padding: const EdgeInsets.only(top: 12),
                    child: Text(t.labChooseFor(p['title'] as String? ?? p['skill'] as String, p['quantity'] as int), style: Theme.of(context).textTheme.titleSmall),
                  ),
                  for (final w in _workers.where((w) => ((w['skills'] as List?) ?? const []).any((s) => (s as Map)['code'] == p['skill'])))
                    Builder(builder: (context) {
                      final id = w['id'] as String;
                      final picked = _chosen[id] == p['skill'];
                      final takenElsewhere = _chosen.containsKey(id) && !picked;
                      final full = _chosen.values.where((s) => s == p['skill']).length >= (p['quantity'] as int);
                      // Free only after the first work day: the server refuses such a worker, so it cannot be picked.
                      final from = w['available_from'] as String?;
                      final later = from != null && from.compareTo(r['start_date'] as String) > 0;
                      return Column(children: [
                        CheckboxListTile(
                          key: Key('lab-pick-${p['skill']}-$id'),
                          contentPadding: EdgeInsets.zero,
                          value: picked,
                          title: Text(w['name'] as String? ?? ''),
                          subtitle: Text(takenElsewhere
                              ? t.labWorkerTaken
                              : later
                                  ? t.labAvailableFromLine(from ?? '')
                                  : '${w['experience_years'] == null ? '' : '${t.labYears(w['experience_years'] as int)} · '}LKR ${formatLkr(w['day_rate'] as String?)}'),
                          onChanged: takenElsewhere || later || (!picked && full)
                              ? null
                              : (on) => setState(() {
                                    if (on == true) {
                                      _chosen[id] = p['skill'] as String;
                                      _rates.putIfAbsent(id, () => w['day_rate'] as String? ?? '');
                                    } else {
                                      _chosen.remove(id);
                                    }
                                  }),
                        ),
                        if (picked)
                          TextFormField(
                            key: Key('lab-rate-$id'),
                            initialValue: _rates[id],
                            keyboardType: const TextInputType.numberWithOptions(decimal: true),
                            decoration: InputDecoration(labelText: t.labDayRateFor(w['name'] as String? ?? '')),
                            onChanged: (v) => _rates[id] = v,
                          ),
                      ]);
                    }),
                ],
                ListTile(
                  key: const Key('lab-valid'),
                  contentPadding: EdgeInsets.zero,
                  title: Text(t.labOfferValidUntil),
                  subtitle: Text(_validUntil ?? '—'),
                  trailing: const Icon(Icons.calendar_today),
                  onTap: () async {
                    final end = DateTime.parse(r['end_date'] as String);
                    final today = colomboToday();
                    final d = await showDatePicker(context: context, firstDate: today, lastDate: end.isBefore(today) ? today : end, initialDate: today);
                    if (d != null) {
                      setState(() => _validUntil = ymd(d));
                    }
                  },
                ),
                TextFormField(
                  key: const Key('lab-terms'),
                  initialValue: _terms,
                  maxLength: 1000,
                  maxLines: 3,
                  decoration: InputDecoration(labelText: t.labTerms),
                  onChanged: (v) => _terms = v,
                ),
                FilledButton(key: const Key('lab-submit'), onPressed: _busy || _workers.isEmpty ? null : _submit, child: Text(mine == null ? t.labSendOffer : t.labChangeOffer)),
              ],
              const SizedBox(height: 12),
              Text(t.labPaymentNote, style: Theme.of(context).textTheme.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}
