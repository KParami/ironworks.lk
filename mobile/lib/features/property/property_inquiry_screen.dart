import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/thread_screen.dart';
import '../rentals/rental_common.dart';
import 'lease_screens.dart';
import 'property_common.dart';
import '../safety/safety_menu.dart';

/// One inquiry, for the seeker or the owner (WH-05): answer / ask details / decline / share address (owner),
/// close (seeker), viewings (propose, alternative, confirm, decline, cancel, completed, no-show) and messages.
class PropertyInquiryScreen extends StatefulWidget {
  const PropertyInquiryScreen({super.key, required this.actorId, required this.inquiryId});

  final String actorId;
  final String inquiryId;

  @override
  State<PropertyInquiryScreen> createState() => _PropertyInquiryScreenState();
}

class _PropertyInquiryScreenState extends State<PropertyInquiryScreen> {
  Map<String, dynamic>? _i;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final i = await AppScope.of(context).property.inquiry(widget.actorId, widget.inquiryId);
      if (mounted) {
        setState(() {
          _i = i;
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

  Future<void> _withText(String action, String title, String ok) async {
    final state = AppScope.of(context);
    final text = await askText(context, title, maxLength: 2000, okLabel: ok);
    if (text != null && text.trim().isNotEmpty) {
      await _run(() => state.property.inquiryAction(widget.actorId, widget.inquiryId, action, text: text.trim()));
    }
  }

  /// Date then time picker; returns local (Colombo) time as DateTime.
  Future<DateTime?> _pickTime() async {
    final today = colomboToday();
    final d = await showDatePicker(context: context, firstDate: today, lastDate: today.add(const Duration(days: 60)), initialDate: today.add(const Duration(days: 1)));
    if (d == null || !mounted) {
      return null;
    }
    final tm = await showTimePicker(context: context, initialTime: const TimeOfDay(hour: 10, minute: 0));
    if (tm == null) {
      return null;
    }
    // Colombo is UTC+05:30 all year.
    return DateTime.utc(d.year, d.month, d.day, tm.hour, tm.minute).subtract(const Duration(hours: 5, minutes: 30));
  }

  Future<void> _propose() async {
    final state = AppScope.of(context);
    final at = await _pickTime();
    if (at != null) {
      await _run(() => state.property.proposeViewing(widget.actorId, widget.inquiryId, at, 60));
    }
  }

  Future<void> _viewing(Map<String, dynamic> v, String action) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    if (action == 'cancel') {
      final reason = await askText(context, t.prCancelViewing, hint: t.reasonRequired, maxLength: 300, okLabel: t.prCancelViewing);
      if (reason != null && reason.trim().isNotEmpty) {
        await _run(() => state.property.viewingAction(widget.actorId, v['id'] as String, 'cancel', reason: reason.trim()));
      }
      return;
    }
    if (action == 'alternative') {
      final at = await _pickTime();
      if (at != null) {
        await _run(() => state.property.viewingAction(widget.actorId, v['id'] as String, 'alternative', startsAt: at));
      }
      return;
    }
    await _run(() => state.property.viewingAction(widget.actorId, v['id'] as String, action));
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final i = _i;
    final owner = i?['side'] == 'owner';
    final open = ['open', 'answered', 'details_requested'].contains(i?['status']);
    final viewings = ((i?['viewings'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final active = viewings.any((v) => v['status'] == 'proposed' || v['status'] == 'confirmed');
    final me = owner ? 'owner' : 'seeker';
    final nowUtc = DateTime.now().toUtc();
    return Scaffold(
      appBar: AppBar(title: Text(i?['number'] as String? ?? t.prMyInquiries)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('pq-page'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (i == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (i != null) ...[
              Text((i['listing'] as Map?)?['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text('${(i['listing'] as Map?)?['town'] ?? ''} · ${owner ? t.prFrom(i['seeker'] as String? ?? '') : (i['listing'] as Map?)?['owner'] ?? ''}'),
              Text(inquiryStatus(t, i['status'] as String?), key: const Key('pq-status')),
              const SizedBox(height: 8),
              LabeledLine(t.prPurpose, i['purpose'] == 'rent' ? t.prRent : t.prLease),
              LabeledLine(t.prIntendedUse, i['intended_use'] as String?),
              LabeledLine(t.prAreaNeededShort, i['area_needed'] as String?),
              LabeledLine(t.prMoveIn, i['move_in'] as String?),
              LabeledLine(t.prDurationMonths, i['duration_months']?.toString()),
              LabeledLine(t.prBudget, i['budget'] == null ? null : 'LKR ${formatLkr(i['budget'] as String?)}'),
              if (i['message'] != null) Text(i['message'] as String),
              if (i['decline_reason'] != null) ErrorBanner(message: t.prDeclinedBecause(i['decline_reason'] as String)),
              if (!owner)
                Card(
                  key: const Key('pq-address'),
                  child: ListTile(
                    leading: const Icon(Icons.place_outlined),
                    title: Text(i['exact_address'] as String? ?? t.prAddressHidden),
                    subtitle: i['exact_address'] == null ? Text(t.prAddressHiddenHelp) : null,
                  ),
                ),
              if (owner && open)
                Wrap(spacing: 8, children: [
                  FilledButton(key: const Key('pq-answer'), onPressed: _busy ? null : () => _withText('answer', t.prAnswer, t.prAnswer), child: Text(t.prAnswer)),
                  OutlinedButton(key: const Key('pq-details'), onPressed: _busy ? null : () => _withText('request_details', t.prAskDetails, t.prAskDetails), child: Text(t.prAskDetails)),
                  if (i['address_shared'] != true)
                    OutlinedButton(
                      key: const Key('pq-share'),
                      onPressed: _busy
                          ? null
                          : () async {
                              final ok = await showDialog<bool>(
                                context: context,
                                builder: (ctx) => AlertDialog(
                                  title: Text(t.prShareAddress),
                                  content: Text(t.prShareAddressBody),
                                  actions: [
                                    TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
                                    FilledButton(key: const Key('pq-share-ok'), onPressed: () => Navigator.of(ctx).pop(true), child: Text(t.prShareAddress)),
                                  ],
                                ),
                              );
                              if (ok == true) {
                                await _run(() => state.property.inquiryAction(widget.actorId, widget.inquiryId, 'share_address'));
                              }
                            },
                      child: Text(t.prShareAddress),
                    ),
                  TextButton(key: const Key('pq-decline'), onPressed: _busy ? null : () => _withText('decline', t.prDecline, t.prDecline), child: Text(t.prDecline)),
                ]),
              if (!owner && open)
                TextButton(
                  key: const Key('pq-close'),
                  onPressed: _busy ? null : () => _run(() => state.property.inquiryAction(widget.actorId, widget.inquiryId, 'close')),
                  child: Text(t.prCloseInquiry),
                ),
              const Divider(height: 32),
              Text(t.prViewings, style: Theme.of(context).textTheme.titleMedium),
              Text(t.prViewingNote, style: Theme.of(context).textTheme.bodySmall),
              for (final v in viewings)
                Card(
                  key: Key('pv-${v['id']}'),
                  child: Padding(
                    padding: const EdgeInsets.all(8),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${v['local']} · ${viewingStatus(t, v['status'] as String?)}'),
                      if (v['status'] == 'proposed') Text(v['proposed_by'] == me ? t.prWaitingOther : t.prProposedToYou),
                      if (v['cancel_reason'] != null) Text(t.prCancelledBecause(v['cancel_reason'] as String)),
                      Wrap(spacing: 8, children: [
                        if (v['status'] == 'proposed' && v['proposed_by'] != me) ...[
                          FilledButton(key: Key('pv-confirm-${v['id']}'), onPressed: _busy ? null : () => _viewing(v, 'confirm'), child: Text(t.prConfirm)),
                          if (owner) OutlinedButton(key: Key('pv-alt-${v['id']}'), onPressed: _busy ? null : () => _viewing(v, 'alternative'), child: Text(t.prOtherTime)),
                          TextButton(key: Key('pv-decline-${v['id']}'), onPressed: _busy ? null : () => _viewing(v, 'decline'), child: Text(t.prDecline)),
                        ],
                        if (v['status'] == 'proposed' || v['status'] == 'confirmed')
                          TextButton(key: Key('pv-cancel-${v['id']}'), onPressed: _busy ? null : () => _viewing(v, 'cancel'), child: Text(t.prCancelViewing)),
                        if (owner && v['status'] == 'confirmed' && (DateTime.tryParse(v['starts_at'] as String? ?? '')?.isBefore(nowUtc) ?? false)) ...[
                          OutlinedButton(key: Key('pv-done-${v['id']}'), onPressed: _busy ? null : () => _viewing(v, 'completed'), child: Text(t.prVwCompleted)),
                          TextButton(key: Key('pv-noshow-${v['id']}'), onPressed: _busy ? null : () => _viewing(v, 'no_show'), child: Text(t.prVwNoShow)),
                        ],
                      ]),
                    ]),
                  ),
                ),
              if (open && !active)
                OutlinedButton.icon(key: const Key('pv-propose'), icon: const Icon(Icons.event_outlined), label: Text(t.prProposeViewing), onPressed: _busy ? null : _propose),
              if (state.config.moduleOn('lease', owner ? 'provider' : 'customer', fallback: false)) ...[
                const Divider(height: 32),
                LeaseOffersSection(actorId: widget.actorId, inquiryId: widget.inquiryId, owner: owner, open: open),
              ],
              const Divider(height: 32),
              OutlinedButton.icon(
                key: const Key('pq-messages'),
                icon: const Icon(Icons.chat_bubble_outline),
                label: Text(t.messagesTitle),
                onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => ThreadScreen(
                    title: (i['listing'] as Map?)?['title'] as String? ?? t.messagesTitle,
                    load: () => state.property.messages(widget.actorId, widget.inquiryId),
                    send: (body) => state.property.send(widget.actorId, widget.inquiryId, body),
                    actions: [SafetyMenu.conversation(actorId: widget.actorId, kind: 'property_inquiry', id: widget.inquiryId)],
                  ),
                )),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
