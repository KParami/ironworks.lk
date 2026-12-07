import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/labour_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../rentals/rental_common.dart';
import 'labour_common.dart';

/// Assigned workers, daily attendance and the timesheet, for the customer or the accepted provider (FR-LAB-05/06/08).
/// Provider records each day; the customer confirms or disputes it and approves overtime. Amounts come from the server.
class LabourWorkScreen extends StatefulWidget {
  const LabourWorkScreen({super.key, required this.actorId, required this.requestId});

  final String actorId;
  final String requestId;

  @override
  State<LabourWorkScreen> createState() => _LabourWorkScreenState();
}

class _LabourWorkScreenState extends State<LabourWorkScreen> {
  Map<String, dynamic>? _w;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final w = await AppScope.of(context).labour.work(widget.actorId, widget.requestId);
      if (mounted) {
        setState(() {
          _w = w;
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

  Future<void> _recordDay(Map<String, dynamic> a, {Map<String, dynamic>? existing}) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final today = ymd(colomboToday());
    final last = (a['end_date'] as String).compareTo(today) < 0 ? a['end_date'] as String : today;
    var date = existing?['work_date'] as String? ?? last;
    var status = existing?['status'] as String? ?? 'present';
    var checkIn = existing?['check_in'] as String? ?? '';
    var checkOut = existing?['check_out'] as String? ?? '';
    var overtime = existing?['overtime_hours'] as String? ?? '0';
    var note = existing?['note'] as String? ?? '';
    final time = RegExp(r'^([01]\d|2[0-3]):[0-5]\d$');
    final ot = RegExp(r'^(\d|1[0-2])(\.(0|25|5|50|75))?$');
    String? problem;
    final data = await showDialog<Map<String, Object?>>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(t.labRecordDay(a['worker'] as String? ?? '')),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              ListTile(
                key: const Key('day-date'),
                contentPadding: EdgeInsets.zero,
                title: Text(t.labDay),
                subtitle: Text(date),
                trailing: existing == null ? const Icon(Icons.calendar_today) : null,
                onTap: existing != null
                    ? null
                    : () async {
                        final first = DateTime.parse(a['start_date'] as String);
                        final d = await showDatePicker(context: ctx, firstDate: first, lastDate: DateTime.parse(last), initialDate: DateTime.parse(date));
                        if (d != null) {
                          setD(() => date = ymd(d));
                        }
                      },
              ),
              DropdownButtonFormField<String>(
                key: const Key('day-status'),
                initialValue: status,
                decoration: InputDecoration(labelText: t.labAttendance),
                items: [for (final s in LabourRepository.attendanceStates) DropdownMenuItem(value: s, child: Text(attendanceName(t, s)))],
                onChanged: (v) => setD(() => status = v ?? 'present'),
              ),
              TextFormField(key: const Key('day-in'), initialValue: checkIn, decoration: InputDecoration(labelText: t.labCheckIn, hintText: '08:00'), onChanged: (v) => checkIn = v.trim()),
              TextFormField(key: const Key('day-out'), initialValue: checkOut, decoration: InputDecoration(labelText: t.labCheckOut, hintText: '17:00'), onChanged: (v) => checkOut = v.trim()),
              TextFormField(
                key: const Key('day-ot'),
                initialValue: overtime,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(labelText: t.labOvertimeHours),
                onChanged: (v) => overtime = v.trim(),
              ),
              TextFormField(key: const Key('day-note'), initialValue: note, maxLength: 300, decoration: InputDecoration(labelText: t.labNote), onChanged: (v) => note = v),
              if (problem != null) Text(problem!, key: const Key('day-problem'), style: TextStyle(color: Theme.of(ctx).colorScheme.error)),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(t.cancel)),
            FilledButton(
              key: const Key('day-save'),
              onPressed: () {
                final bad = (checkIn.isNotEmpty && !time.hasMatch(checkIn)) || (checkOut.isNotEmpty && !time.hasMatch(checkOut))
                    ? t.labTimeInvalid
                    : (overtime.isNotEmpty && !ot.hasMatch(overtime))
                        ? t.labOvertimeInvalid
                        : note.contains(RegExp('[<>]'))
                            ? t.adNoMarkup
                            : null;
                if (bad != null) {
                  setD(() => problem = bad);
                  return;
                }
                Navigator.of(ctx).pop({
                  'work_date': date, 'status': status, if (checkIn.isNotEmpty) 'check_in': checkIn, if (checkOut.isNotEmpty) 'check_out': checkOut,
                  'overtime_hours': overtime.isEmpty ? '0' : overtime, if (note.trim().isNotEmpty) 'note': note.trim(),
                });
              },
              child: Text(t.save),
            ),
          ],
        ),
      ),
    );
    if (data != null) {
      await _run(() => state.labour.recordDay(widget.actorId, a['id'] as String, data));
    }
  }

  Future<void> _confirm(Map<String, dynamic> d) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final hasOt = (double.tryParse(d['overtime_hours'] as String? ?? '0') ?? 0) > 0;
    var approve = false;
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(t.labConfirmDay(d['work_date'] as String? ?? '')),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            Text(attendanceName(t, d['status'] as String?)),
            if (hasOt)
              CheckboxListTile(
                key: const Key('day-approve-ot'),
                value: approve,
                title: Text(t.labApproveOvertime(d['overtime_hours'] as String)),
                onChanged: (v) => setD(() => approve = v ?? false),
              ),
          ]),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
            FilledButton(key: const Key('day-confirm-ok'), onPressed: () => Navigator.of(ctx).pop(true), child: Text(t.labConfirm)),
          ],
        ),
      ),
    );
    if (ok == true) {
      await _run(() => state.labour.review(widget.actorId, d['id'] as String, true, approveOvertime: approve));
    }
  }

  Future<void> _dispute(Map<String, dynamic> d) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final reason = await askText(context, t.labDisputeDay(d['work_date'] as String? ?? ''), hint: t.reasonRequired, maxLength: 300, okLabel: t.labDispute);
    if (reason != null && reason.isNotEmpty) {
      await _run(() => state.labour.review(widget.actorId, d['id'] as String, false, note: reason));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final w = _w;
    final customer = (w?['request'] as Map?)?['mine'] == true;
    final assignments = ((w?['assignments'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final sheet = (w?['timesheet'] as Map?)?.cast<String, dynamic>();
    final rows = ((sheet?['rows'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final today = ymd(colomboToday());
    return Scaffold(
      appBar: AppBar(title: Text(t.labWorkAttendance)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('lab-workpage'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (w == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (w != null) ...[
              Text((w['request'] as Map?)?['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text(datesLine((w['request'] as Map).cast<String, dynamic>())),
              Text(customer ? t.labCustomerReviewHelp : t.labProviderRecordHelp),
              for (final a in assignments)
                Card(
                  key: Key('lab-as-${a['id']}'),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${a['worker']} — ${a['skill_title'] ?? a['skill']}', style: Theme.of(context).textTheme.titleSmall),
                      Text('LKR ${formatLkr(a['day_rate'] as String?)}${a['overtime_rate'] == null ? '' : ' · ${t.labOvertimeRate(formatLkr(a['overtime_rate'] as String?))}'}'),
                      for (final d in ((a['attendance'] as List?) ?? const []).cast<Map<String, dynamic>>())
                        ListTile(
                          key: Key('day-${d['id']}'),
                          contentPadding: EdgeInsets.zero,
                          title: Text('${d['work_date']} · ${attendanceName(t, d['status'] as String?)}'
                              '${(double.tryParse(d['overtime_hours'] as String? ?? '0') ?? 0) > 0 ? ' · ${t.labOt(d['overtime_hours'] as String)}${d['overtime_approved'] == true ? ' ✓' : ''}' : ''}'),
                          subtitle: Text([
                            attendanceReview(t, d['review'] as String?),
                            if (d['check_in'] != null) '${d['check_in']}–${d['check_out'] ?? ''}',
                            if ((d['revision'] as int? ?? 1) > 1) t.labRevision(d['revision'] as int),
                            if (d['customer_note'] != null) t.labCustomerSaid(d['customer_note'] as String),
                            if (d['note'] != null) d['note'] as String,
                          ].join(' · ')),
                          trailing: customer && d['review'] == 'pending'
                              ? Wrap(children: [
                                  IconButton(key: Key('day-ok-${d['id']}'), tooltip: t.labConfirm, icon: const Icon(Icons.check_circle_outline), onPressed: _busy ? null : () => _confirm(d)),
                                  IconButton(key: Key('day-no-${d['id']}'), tooltip: t.labDispute, icon: const Icon(Icons.report_gmailerrorred), onPressed: _busy ? null : () => _dispute(d)),
                                ])
                              : !customer && d['review'] != 'confirmed'
                                  ? IconButton(key: Key('day-edit-${d['id']}'), tooltip: t.labCorrect, icon: const Icon(Icons.edit_outlined), onPressed: _busy ? null : () => _recordDay(a, existing: d))
                                  : null,
                        ),
                      if (!customer && (a['start_date'] as String).compareTo(today) <= 0)
                        TextButton.icon(
                          key: Key('day-add-${a['id']}'),
                          icon: const Icon(Icons.add),
                          label: Text(t.labAddDay),
                          onPressed: _busy ? null : () => _recordDay(a),
                        ),
                    ]),
                  ),
                ),
              const Divider(height: 32),
              Text(t.labTimesheet, style: Theme.of(context).textTheme.titleMedium),
              Text(t.labTimesheetHelp, style: Theme.of(context).textTheme.bodySmall),
              for (final row in rows)
                ListTile(
                  key: Key('sheet-${row['assignment_id']}'),
                  contentPadding: EdgeInsets.zero,
                  title: Text('${row['worker']}: ${t.labSheetLine(row['days'] as String, row['overtime_hours'] as String)}'),
                  subtitle: (row['pending_days'] as int? ?? 0) + (row['disputed_days'] as int? ?? 0) > 0
                      ? Text(t.labSheetOpen(row['pending_days'] as int? ?? 0, row['disputed_days'] as int? ?? 0))
                      : null,
                  trailing: Text('LKR ${formatLkr(row['amount'] as String?)}'),
                ),
              Text(t.labSheetTotal(formatLkr(sheet?['total'] as String?)), key: const Key('sheet-total'), style: Theme.of(context).textTheme.titleMedium),
              Text(t.labPaymentNote, style: Theme.of(context).textTheme.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}
