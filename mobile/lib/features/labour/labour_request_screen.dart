import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/thread_screen.dart';
import 'labour_common.dart';
import 'labour_work_screen.dart';
import '../safety/safety_menu.dart';

/// Customer view of one labour request: compare offers, accept one, talk to a provider, cancel, follow the work (FR-LAB-04).
class LabourRequestScreen extends StatefulWidget {
  const LabourRequestScreen({super.key, required this.actorId, required this.requestId});

  final String actorId;
  final String requestId;

  @override
  State<LabourRequestScreen> createState() => _LabourRequestScreenState();
}

class _LabourRequestScreenState extends State<LabourRequestScreen> {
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
      final r = await AppScope.of(context).labour.request(widget.actorId, widget.requestId);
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
    var keepOpen = false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(t.labAcceptTitle),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            Text(t.labAcceptBody(formatLkr(o['total'] as String?))),
            CheckboxListTile(
              key: const Key('lab-keep-open'),
              contentPadding: EdgeInsets.zero,
              value: keepOpen,
              title: Text(t.labKeepOpen),
              onChanged: (v) => setD(() => keepOpen = v == true),
            ),
          ]),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
            FilledButton(key: const Key('lab-accept-ok'), onPressed: () => Navigator.of(ctx).pop(true), child: Text(t.acceptQuote)),
          ],
        ),
      ),
    );
    if (ok == true && mounted) {
      final state = AppScope.of(context);
      final key = _acceptKeys.putIfAbsent(o['id'] as String, IdempotencyKey.new);
      await _run(() => state.labour.accept(widget.actorId, o['id'] as String, key, keepOpen: keepOpen));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final r = _r;
    final offers = ((r?['offers'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final someAccepted = offers.any((o) => o['status'] == 'accepted');
    return Scaffold(
      appBar: AppBar(title: Text(r?['number'] as String? ?? t.labMyRequests)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('lab-request'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (r == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (r != null) ...[
              Text(r['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text(labourRequestStatus(t, r['status'] as String?), key: const Key('lab-status')),
              if (r['hidden_reason'] != null) ErrorBanner(message: t.labHiddenByStaff(r['hidden_reason'] as String)),
              const SizedBox(height: 8),
              Text(positionsLine(r)),
              Text(requestExtrasLine(t, r)),
              if (r['qualifications'] != null) Text(t.labQualificationsLine(r['qualifications'] as String)),
              Text('${datesLine(r)} · ${r['hours']}'),
              Text('${(r['district'] as Map?)?['name'] ?? ''}${r['area'] == null ? '' : ' · ${r['area']}'}'),
              const SizedBox(height: 8),
              Text(r['description'] as String? ?? ''),
              if (r['status'] == 'open' && someAccepted) ...[
                Card(
                  key: const Key('lab-partial'),
                  child: ListTile(
                    leading: const Icon(Icons.group_add_outlined),
                    title: Text(t.labPartlyFilled),
                    trailing: TextButton(
                      key: const Key('lab-finish'),
                      onPressed: _busy ? null : () => _run(() => state.labour.finishHiring(widget.actorId, widget.requestId)),
                      child: Text(t.labFinishHiring),
                    ),
                  ),
                ),
              ],
              if (r['status'] == 'awarded' || someAccepted)
                Padding(
                  padding: const EdgeInsets.only(top: 12),
                  child: FilledButton.icon(
                    key: const Key('lab-work'),
                    icon: const Icon(Icons.fact_check_outlined),
                    label: Text(t.labWorkAttendance),
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LabourWorkScreen(actorId: widget.actorId, requestId: widget.requestId))),
                  ),
                ),
              const Divider(height: 32),
              Text(t.labOffers, style: Theme.of(context).textTheme.titleMedium),
              if (offers.isEmpty) Text(t.labNoOffers),
              for (final o in offers)
                Card(
                  key: Key('lab-offer-${o['id']}'),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text((o['provider'] as Map?)?['name'] as String? ?? '', style: Theme.of(context).textTheme.titleSmall),
                      if ((o['provider'] as Map?)?['verification'] != null) Text(t.labVerifiedProvider),
                      Text(labourOfferStatus(t, o['status'] as String?)),
                      for (final w in ((o['workers'] as List?) ?? const []).cast<Map<String, dynamic>>()) ...[
                        Text('• ${w['name']} — ${w['skill_title'] ?? w['skill']}${w['experience_years'] == null ? '' : ' · ${t.labYears(w['experience_years'] as int)}'} · LKR ${formatLkr(w['day_rate'] as String?)}'),
                        if (((w['certificates'] as List?) ?? const []).isNotEmpty)
                          Padding(
                            padding: const EdgeInsetsDirectional.only(start: 12),
                            child: Text(t.labCertsStated(certificatesLine(t, w['certificates'] as List?)), key: Key('lab-certs-${w['worker_id']}'),
                                style: Theme.of(context).textTheme.bodySmall),
                          ),
                      ],
                      Text(t.labPerDay(formatLkr(o['day_total'] as String?))),
                      Text(t.labOfferTotal(formatLkr(o['total'] as String?)), key: Key('lab-total-${o['id']}')),
                      if (o['terms'] != null) Text(o['terms'] as String),
                      Text(t.labValidUntil(o['valid_until'] as String? ?? '')),
                      Wrap(spacing: 8, children: [
                        if (r['status'] == 'open' && o['status'] == 'active')
                          FilledButton(key: Key('lab-accept-${o['id']}'), onPressed: _busy ? null : () => _accept(o), child: Text(t.acceptQuote)),
                        OutlinedButton(
                          key: Key('lab-msg-${o['id']}'),
                          onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                            builder: (_) => ThreadScreen(
                              title: (o['provider'] as Map?)?['name'] as String? ?? t.messagesTitle,
                              load: () => state.labour.messages(widget.actorId, o['id'] as String),
                              send: (body) => state.labour.send(widget.actorId, o['id'] as String, body),
                              actions: [SafetyMenu.conversation(actorId: widget.actorId, kind: 'labour_offer', id: o['id'] as String, ownerName: (o['provider'] as Map?)?['name'] as String?)],
                            ),
                          )),
                          child: Text(t.messagesTitle),
                        ),
                      ]),
                    ]),
                  ),
                ),
              if (r['status'] == 'open' && !someAccepted)
                TextButton(key: const Key('lab-cancel'), onPressed: _busy ? null : () => _run(() => state.labour.cancel(widget.actorId, widget.requestId)), child: Text(t.cancelRequest)),
              Text(t.labPaymentNote, style: Theme.of(context).textTheme.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}
