import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'rental_common.dart';
import 'rental_forms.dart';
import 'rental_thread_screen.dart';

/// One rental booking for either side (IW-091m). The buttons shown depend on the side and the status; the server
/// decides again on every action.
class RentalBookingScreen extends StatefulWidget {
  const RentalBookingScreen({super.key, required this.actorId, required this.bookingId});

  final String actorId;
  final String bookingId;

  @override
  State<RentalBookingScreen> createState() => _RentalBookingScreenState();
}

class _RentalBookingScreenState extends State<RentalBookingScreen> {
  Map<String, dynamic>? _b;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final b = await AppScope.of(context).rentals.booking(widget.actorId, widget.bookingId);
      if (mounted) {
        setState(() {
          _b = b;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _run(Future<Object?> Function() action) async {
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

  Future<void> _act(String action, [Map<String, Object?> body = const {}, bool idem = false]) =>
      _run(() => AppScope.of(context).rentals.act(widget.actorId, widget.bookingId, action, body, idem ? IdempotencyKey() : null));

  Future<void> _propose() async {
    final start = await pickDate(context, _b?['start_date'] as String?);
    if (start == null || !mounted) {
      return;
    }
    final end = await pickDate(context, start, first: DateTime.parse(start));
    if (end != null) {
      await _act('propose', {'start_date': start, 'end_date': end});
    }
  }

  Future<void> _record(bool handover) async {
    final data = await Navigator.of(context).push(MaterialPageRoute<Map<String, Object?>>(builder: (_) => RentalRecordForm(handover: handover)));
    if (data != null) {
      await _act(handover ? 'handover' : 'return', data);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final b = _b;
    return Scaffold(
      appBar: AppBar(title: Text((b?['number'] as String?) ?? t.rentalBooking)),
      body: b == null
          ? (_error != null
              ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))])
              : const Center(child: CircularProgressIndicator()))
          : RefreshIndicator(onRefresh: _load, child: _body(t, b)),
    );
  }

  Widget _body(AppLocalizations t, Map<String, dynamic> b) {
    final provider = b['side'] == 'provider';
    final status = b['status'] as String? ?? '';
    final records = (b['records'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final charges = (b['charges'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final handover = records.where((r) => r['kind'] == 'handover').firstOrNull;
    Widget btn(String key, String label, VoidCallback onTap, {bool primary = false}) => Padding(
          padding: const EdgeInsets.only(top: 8),
          child: primary
              ? FilledButton(key: Key(key), onPressed: _busy ? null : onTap, child: Text(label))
              : OutlinedButton(key: Key(key), onPressed: _busy ? null : onTap, child: Text(label)),
        );
    return ListView(
      key: const Key('rent-booking'),
      padding: const EdgeInsets.all(16),
      children: [
        if (_error != null) ErrorBanner(message: _error!),
        Text((b['item'] as Map?)?['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
        Chip(key: const Key('rent-status'), label: Text(rentalStatusName(t, status))),
        LabeledLine(t.providerLabel, b['provider_name'] as String?),
        LabeledLine(t.dates, '${b['start_date']} → ${b['end_date']}'),
        LabeledLine(t.quantity, '${b['quantity']}'),
        if (b['units'] is List && (b['units'] as List).isNotEmpty) LabeledLine(t.unitsLabel, (b['units'] as List).join(', ')),
        LabeledLine(t.rentalAmount, 'LKR ${formatLkr(b['rental_amount'] as String?)}'),
        LabeledLine(t.deposit, b['deposit_amount'] == null ? null : 'LKR ${formatLkr(b['deposit_amount'] as String)}'),
        LabeledLine(t.depositReceived, b['deposit_received'] == null ? null : 'LKR ${formatLkr(b['deposit_received'] as String)}'),
        LabeledLine(t.depositReturned, b['deposit_returned'] == null ? null : 'LKR ${formatLkr(b['deposit_returned'] as String)}'),
        LabeledLine(t.siteDistrict, [((b['site_district'] as Map?)?['name'] as String?) ?? '', b['site_area'] as String? ?? ''].where((s) => s.isNotEmpty).join(' · ')),
        LabeledLine(t.rentPurpose, b['purpose'] as String?),
        LabeledLine(t.siteAccess, b['site_access'] as String?),
        LabeledLine(t.extraCharges, b['charges_note'] as String?),
        LabeledLine(t.reason, b['decline_reason'] as String?),
        Text(t.payProviderDirectly, style: Theme.of(context).textTheme.bodySmall),
        if (status == 'proposed') Card(child: ListTile(leading: const Icon(Icons.event), title: Text(t.proposedDates('${b['proposed_start']}', '${b['proposed_end']}')))),
        if (b['extension_end'] != null) Card(child: ListTile(leading: const Icon(Icons.more_time), title: Text(t.extensionAsked('${b['extension_end']}')))),
        for (final r in records)
          Card(
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(r['kind'] == 'handover' ? t.handoverRecord : t.returnRecord, style: Theme.of(context).textTheme.titleSmall),
                LabeledLine(t.unitsLabel, (r['units'] as List?)?.join(', ')),
                LabeledLine(t.conditionNote, r['condition_note'] as String?),
                LabeledLine(t.accessories, r['accessories'] as String?),
                LabeledLine(t.meterReading, r['meter_reading'] as String?),
                LabeledLine(t.fuelLevel, r['fuel_level'] as String?),
                if (r['customer_ack_at'] != null) Text(t.customerAcknowledged(r['customer_note'] as String? ?? '')),
              ]),
            ),
          ),
        if (charges.isNotEmpty) ...[
          const SizedBox(height: 8),
          Text(t.charges, style: Theme.of(context).textTheme.titleMedium),
          for (final c in charges)
            Card(
              child: ListTile(
                key: Key('charge-${c['id']}'),
                title: Text('${chargeKindName(t, c['kind'] as String?)} · LKR ${formatLkr(c['amount'] as String?)}'),
                subtitle: Text([c['description'] as String? ?? '', chargeStatusName(t, c['status'] as String?), c['customer_note'] as String? ?? ''].where((s) => s.isNotEmpty).join('\n')),
                isThreeLine: true,
                trailing: _chargeActions(t, provider, status, c),
              ),
            ),
        ],
        // ---- actions
        if (!provider && status == 'proposed') btn('rent-accept-proposal', t.acceptNewDates, () => _act('accept-proposal', const {}, true), primary: true),
        if (!provider && ['requested', 'proposed', 'confirmed'].contains(status))
          btn('rent-cancel', t.cancelBooking, () async {
            final r = await askText(context, t.cancelBooking, hint: t.reasonOptional, required: false, maxLength: 300);
            if (r != null) {
              await _act('cancel', {'reason': r.isEmpty ? null : r});
            }
          }),
        if (!provider && status == 'active' && handover != null && handover['customer_ack_at'] == null)
          btn('rent-ack', t.acknowledgeHandover, () async {
            final n = await askText(context, t.acknowledgeHandover, hint: t.noteOptional, required: false);
            if (n != null) {
              await _act('acknowledge', {'note': n.isEmpty ? null : n});
            }
          }, primary: true),
        if (!provider && status == 'active' && b['extension_end'] == null)
          btn('rent-extend', t.askExtension, () async {
            final end = await pickDate(context, b['end_date'] as String?, first: DateTime.parse(b['end_date'] as String).add(const Duration(days: 1)));
            if (end != null) {
              await _act('extension', {'end_date': end});
            }
          }),
        if (provider && status == 'requested') ...[
          btn('rent-accept', t.acceptBooking, () => _act('accept', const {}, true), primary: true),
          btn('rent-propose', t.proposeOtherDates, _propose),
          btn('rent-decline', t.declineBooking, () async {
            final r = await askText(context, t.declineBooking, hint: t.reasonOptional, required: false, maxLength: 300);
            if (r != null) {
              await _act('decline', {'reason': r.isEmpty ? null : r});
            }
          }),
        ],
        if (provider && status == 'proposed') btn('rent-decline', t.declineBooking, () => _act('decline')),
        if (provider && status == 'confirmed') ...[
          btn('rent-handover', t.recordHandover, () => _record(true), primary: true),
          btn('rent-cancel', t.cancelBooking, () async {
            final r = await askText(context, t.cancelBooking, hint: t.reasonRequired, maxLength: 300);
            if (r != null) {
              await _act('cancel', {'reason': r});
            }
          }),
        ],
        if (provider && status == 'active' && b['extension_end'] != null) ...[
          btn('rent-ext-approve', t.approveExtension, () => _act('extension-approve'), primary: true),
          btn('rent-ext-decline', t.declineExtension, () => _act('extension-decline')),
        ],
        if (provider && status == 'active') btn('rent-return', t.recordReturn, () => _record(false), primary: b['extension_end'] == null),
        if (provider && status == 'returned') ...[
          btn('rent-add-charge', t.addCharge, () async {
            final data = await Navigator.of(context).push(MaterialPageRoute<Map<String, Object?>>(builder: (_) => const RentalChargeForm()));
            if (data != null) {
              await _act('charges', data);
            }
          }),
          btn('rent-complete', t.completeRental, () async {
            final hasDeposit = b['deposit_received'] != null;
            final amount = hasDeposit ? await askText(context, t.depositReturnedAsk, hint: 'LKR', maxLength: 12) : '';
            if (amount != null) {
              await _act('complete', {'deposit_returned': amount.isEmpty ? null : amount});
            }
          }, primary: true),
        ],
        btn('rent-messages', t.messagesTitle, () => Navigator.of(context).push(MaterialPageRoute<void>(
            builder: (_) => RentalThreadScreen(actorId: widget.actorId, bookingId: widget.bookingId, title: b['number'] as String? ?? '')))),
      ],
    );
  }

  Widget? _chargeActions(AppLocalizations t, bool provider, String status, Map<String, dynamic> c) {
    final repo = AppScope.of(context).rentals;
    final id = c['id'] as String;
    if (!provider && c['status'] == 'proposed') {
      return Wrap(children: [
        IconButton(key: Key('charge-accept-$id'), tooltip: t.acceptCharge, icon: const Icon(Icons.check), onPressed: _busy ? null : () => _run(() => repo.charge(widget.actorId, id, 'accept'))),
        IconButton(
          key: Key('charge-dispute-$id'),
          tooltip: t.disputeCharge,
          icon: const Icon(Icons.report_outlined),
          onPressed: _busy
              ? null
              : () async {
                  final why = await askText(context, t.disputeCharge, hint: t.reasonRequired);
                  if (why != null) {
                    await _run(() => repo.charge(widget.actorId, id, 'dispute', why));
                  }
                },
        ),
      ]);
    }
    if (provider && status == 'returned' && ['proposed', 'disputed'].contains(c['status'])) {
      return IconButton(key: Key('charge-withdraw-$id'), tooltip: t.withdrawCharge, icon: const Icon(Icons.undo), onPressed: _busy ? null : () => _run(() => repo.charge(widget.actorId, id, 'withdraw')));
    }
    return null;
  }
}
