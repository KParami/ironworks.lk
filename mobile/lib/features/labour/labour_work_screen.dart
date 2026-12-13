import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../core/labour_offline_queue.dart';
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
  List<Map<String, dynamic>> _incidents = [];
  List<Map<String, dynamic>> _queued = [];
  String? _notice;
  bool _flushing = false;
  String _period = 'week';
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final repo = AppScope.of(context).labour;
      final w = await repo.work(widget.actorId, widget.requestId);
      // The incident list is secondary: if it cannot load, the attendance page still works.
      var incidents = _incidents;
      try {
        incidents = await repo.incidents(widget.actorId, widget.requestId);
      } catch (_) {
        // Keep the last list; the error is not shown because attendance is the main task here.
      }
      final ids = {for (final a in ((w['assignments'] as List?) ?? const []).cast<Map<String, dynamic>>()) a['id']};
      final queued = (await repo.queue.items(widget.actorId)).where((e) => ids.contains(e['assignment_id'])).toList();
      if (mounted) {
        setState(() {
          _w = w;
          _queued = queued;
          _incidents = incidents;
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
    var code = '';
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
              TextFormField(
                key: const Key('day-code'),
                keyboardType: TextInputType.number,
                maxLength: 6,
                decoration: InputDecoration(labelText: t.labSiteCodeField, helperText: t.labSiteCodeHelp, helperMaxLines: 3),
                onChanged: (v) => code = v.trim(),
              ),
              if (problem != null) Text(problem!, key: const Key('day-problem'), style: TextStyle(color: Theme.of(ctx).colorScheme.error)),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(t.cancel)),
            FilledButton(
              key: const Key('day-save'),
              onPressed: () {
                final bad = code.isNotEmpty && !RegExp(r'^\d{6}$').hasMatch(code)
                    ? t.labSiteCodeInvalid
                    : (checkIn.isNotEmpty && !time.hasMatch(checkIn)) || (checkOut.isNotEmpty && !time.hasMatch(checkOut))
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
                  'overtime_hours': overtime.isEmpty ? '0' : overtime, if (note.trim().isNotEmpty) 'note': note.trim(), if (code.isNotEmpty) 'site_code': code,
                });
              },
              child: Text(t.save),
            ),
          ],
        ),
      ),
    );
    if (data != null) {
      await _send(a['id'] as String, data);
    }
  }

  /// Sends a day; without a connection it is kept on this phone with the device time and sent later.
  Future<void> _send(String assignmentId, Map<String, Object?> data) async {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).labour;
    setState(() {
      _busy = true;
      _error = null;
      _notice = null;
    });
    try {
      await repo.recordDay(widget.actorId, assignmentId, data);
      await _load();
    } on ApiException catch (e) {
      if (e.isOffline) {
        // A site code cannot be checked offline; the day is sent without it.
        await repo.queue.add(widget.actorId, assignmentId, {...data}..remove('site_code'));
        final queued = await repo.queue.items(widget.actorId);
        if (mounted) {
          setState(() {
            _queued = queued.where((q) => (_w?['assignments'] as List? ?? const []).any((a) => (a as Map)['id'] == q['assignment_id'])).toList();
            _notice = t.labSavedOffline;
          });
        }
      } else if (mounted) {
        setState(() => _error = errorText(context, e));
      }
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

  /// Sends every waiting day of this request, oldest first. Stops at the first connection failure; a refused day stays
  /// with the server's reason so the person can correct or discard it.
  Future<void> _flush() async {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).labour;
    setState(() {
      _flushing = true;
      _error = null;
      _notice = null;
    });
    var sent = 0;
    for (final q in List<Map<String, dynamic>>.of(_queued)) {
      try {
        await repo.recordDay(widget.actorId, q['assignment_id'] as String, (q['data'] as Map).cast<String, Object?>());
        await repo.queue.remove(widget.actorId, q['id'] as String);
        sent++;
      } on ApiException catch (e) {
        if (e.isOffline) {
          if (mounted) {
            setState(() => _notice = t.labStillOffline);
          }
          break;
        }
        await repo.queue.markFailed(widget.actorId, q['id'] as String, e.message.isEmpty ? e.code : e.message);
      }
    }
    if (mounted) {
      setState(() => _flushing = false);
      await _load();
      if (mounted && sent > 0) {
        setState(() => _notice = t.labSentQueued(sent));
      }
    }
  }

  Future<void> _discard(Map<String, dynamic> q) async {
    final repo = AppScope.of(context).labour;
    await repo.queue.remove(widget.actorId, q['id'] as String);
    await _load();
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

  Future<void> _siteCode() async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    try {
      final res = await state.labour.siteCode(widget.actorId, widget.requestId);
      if (!mounted) {
        return;
      }
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(t.labSiteCodeTitle(res['work_date'] as String? ?? '')),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            SelectableText(res['code'] as String? ?? '', key: const Key('lab-code-value'), style: Theme.of(ctx).textTheme.displaySmall),
            const SizedBox(height: 8),
            Text(t.labSiteCodeShare),
          ]),
          actions: [TextButton(onPressed: () => Navigator.of(ctx).pop(), child: Text(t.labClose))],
        ),
      );
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _extend(Map<String, dynamic> a) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final end = DateTime.parse(a['end_date'] as String);
    final date = await pickDate(context, ymd(end.add(const Duration(days: 1))), first: end.add(const Duration(days: 1)));
    if (date == null || !mounted) {
      return;
    }
    final reason = await askText(context, t.labExtendTo(date), hint: t.reasonRequired, maxLength: 500, okLabel: t.labPropose);
    if (reason != null && reason.trim().length >= 3) {
      await _run(() => state.labour.proposeChange(widget.actorId, a['id'] as String, {'kind': 'extension', 'new_end_date': date, 'reason': reason.trim()}));
    }
  }

  Future<void> _replace(Map<String, dynamic> a) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    List<Map<String, dynamic>> workers;
    try {
      workers = (await state.labour.workers(widget.actorId))
          .where((w) => w['name'] != a['worker'] && ((w['skills'] as List?) ?? const []).any((s) => (s is Map ? s['code'] : s) == a['skill']))
          .toList();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
      return;
    }
    if (!mounted) {
      return;
    }
    final today = ymd(colomboToday());
    var from = (a['start_date'] as String).compareTo(today) > 0 ? a['start_date'] as String : today;
    String? workerId = workers.isEmpty ? null : workers.first['id'] as String;
    var reason = '';
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(t.labReplaceTitle(a['worker'] as String? ?? '')),
          content: Column(mainAxisSize: MainAxisSize.min, children: [
            if (workers.isEmpty) Text(t.labNoReplacement),
            if (workers.isNotEmpty)
              DropdownButtonFormField<String>(
                key: const Key('rep-worker'),
                initialValue: workerId,
                isExpanded: true,
                decoration: InputDecoration(labelText: t.labNewWorker),
                items: [for (final w in workers) DropdownMenuItem(value: w['id'] as String, child: Text(w['name'] as String? ?? ''))],
                onChanged: (v) => setD(() => workerId = v),
              ),
            ListTile(
              key: const Key('rep-from'),
              contentPadding: EdgeInsets.zero,
              title: Text(t.labFromDate),
              subtitle: Text(from),
              trailing: const Icon(Icons.event),
              onTap: () async {
                final d = await pickDate(ctx, from, first: DateTime.parse(from));
                if (d != null) {
                  setD(() => from = d);
                }
              },
            ),
            TextField(key: const Key('rep-reason'), maxLength: 500, decoration: InputDecoration(labelText: t.reasonRequired), onChanged: (v) => reason = v.trim()),
          ]),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
            FilledButton(key: const Key('rep-ok'), onPressed: workers.isEmpty ? null : () => Navigator.of(ctx).pop(true), child: Text(t.labPropose)),
          ],
        ),
      ),
    );
    if (ok == true && workerId != null && reason.length >= 3) {
      await _run(() => state.labour.proposeChange(widget.actorId, a['id'] as String, {'kind': 'replacement', 'new_worker_id': workerId, 'from_date': from, 'reason': reason}));
    }
  }

  Future<void> _remove(Map<String, dynamic> a) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final today = ymd(colomboToday());
    final from = (a['start_date'] as String).compareTo(today) > 0 ? a['start_date'] as String : today;
    final reason = await askText(context, t.labRemoveTitle(a['worker'] as String? ?? '', from), hint: t.reasonRequired, maxLength: 500, okLabel: t.labRemove);
    if (reason != null && reason.trim().length >= 3) {
      await _run(() => state.labour.removeWorker(widget.actorId, a['id'] as String, from, reason.trim()));
    }
  }

  Future<void> _decide(Map<String, dynamic> c, String decision) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    String? note;
    if (decision == 'decline') {
      note = await askText(context, t.labDeclineChange, hint: t.reasonRequired, maxLength: 300, okLabel: t.labDecline);
      if (note == null || note.trim().isEmpty) {
        return;
      }
    }
    await _run(() => state.labour.decideChange(widget.actorId, c['id'] as String, decision, note: note?.trim()));
  }

  Future<void> _reportIncident() async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    var kind = 'near_miss';
    var date = ymd(colomboToday());
    var what = '';
    var action = '';
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(t.labIncidentReport),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Text(t.labIncidentEmergency),
              DropdownButtonFormField<String>(
                key: const Key('inc-kind'),
                initialValue: kind,
                isExpanded: true,
                decoration: InputDecoration(labelText: t.labIncidentKind),
                items: [for (final k in LabourRepository.incidentKinds) DropdownMenuItem(value: k, child: Text(incidentName(t, k)))],
                onChanged: (v) => setD(() => kind = v ?? 'other'),
              ),
              ListTile(
                key: const Key('inc-date'),
                contentPadding: EdgeInsets.zero,
                title: Text(t.labDay),
                subtitle: Text(date),
                trailing: const Icon(Icons.event),
                onTap: () async {
                  final today = colomboToday();
                  final d = await showDatePicker(context: ctx, firstDate: today.subtract(const Duration(days: 365)), lastDate: today, initialDate: DateTime.parse(date));
                  if (d != null) {
                    setD(() => date = ymd(d));
                  }
                },
              ),
              TextField(key: const Key('inc-what'), maxLength: 3000, maxLines: 4, decoration: InputDecoration(labelText: t.labIncidentWhat), onChanged: (v) => what = v.trim()),
              TextField(key: const Key('inc-action'), maxLength: 1000, maxLines: 2, decoration: InputDecoration(labelText: t.labIncidentAction), onChanged: (v) => action = v.trim()),
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
            FilledButton(key: const Key('inc-ok'), onPressed: () => Navigator.of(ctx).pop(true), child: Text(t.labIncidentSend)),
          ],
        ),
      ),
    );
    if (ok == true) {
      if (what.length < 10) {
        setState(() => _error = t.labIncidentTooShort);
        return;
      }
      await _run(() => state.labour.reportIncident(widget.actorId, widget.requestId,
          {'kind': kind, 'occurred_on': date, 'description': what, if (action.isNotEmpty) 'action_taken': action}));
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final w = _w;
    final customer = (w?['request'] as Map?)?['mine'] == true;
    final assignments = ((w?['assignments'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final changes = ((w?['changes'] as List?) ?? const []).cast<Map<String, dynamic>>();
    final remaining = ((w?['remaining'] as Map?) ?? const {}).map((k, v) => MapEntry(k.toString(), (v as num?)?.toInt() ?? 0));
    final mySide = customer ? 'customer' : 'provider';
    String workerOf(Object? assignmentId) => assignments.firstWhere((a) => a['id'] == assignmentId, orElse: () => const {})['worker'] as String? ?? '';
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
            if (_notice != null) Card(key: const Key('lab-notice'), child: ListTile(leading: const Icon(Icons.cloud_off_outlined), title: Text(_notice!))),
            if (_queued.isNotEmpty)
              Card(
                key: const Key('lab-queue'),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(t.labQueued(_queued.length), style: Theme.of(context).textTheme.titleSmall),
                    Text(t.labQueuedHelp, style: Theme.of(context).textTheme.bodySmall),
                    for (final q in _queued)
                      ListTile(
                        key: Key('lab-q-${q['id']}'),
                        contentPadding: EdgeInsets.zero,
                        title: Text('${(q['data'] as Map)['work_date']} · ${attendanceName(t, (q['data'] as Map)['status'] as String?)}'),
                        subtitle: Text([
                          workerOf(q['assignment_id']),
                          if (DateTime.tryParse((q['data'] as Map)['device_recorded_at'] as String? ?? '')?.isBefore(DateTime.now().subtract(LabourOfflineQueue.maxAge)) ?? false)
                            t.labQueuedTooOld,
                          if (q['error'] != null) q['error'] as String,
                        ].join(' · ')),
                        trailing: IconButton(key: Key('lab-q-del-${q['id']}'), tooltip: t.labDiscard, icon: const Icon(Icons.delete_outline),
                            onPressed: _busy || _flushing ? null : () => _discard(q)),
                      ),
                    FilledButton.tonal(key: const Key('lab-q-send'), onPressed: _busy || _flushing ? null : _flush, child: Text(t.labSendNow)),
                  ]),
                ),
              ),
            if (w == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (w != null) ...[
              Text((w['request'] as Map?)?['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text(datesLine((w['request'] as Map).cast<String, dynamic>())),
              Text(customer ? t.labCustomerReviewHelp : t.labProviderRecordHelp),
              if (customer && remaining.values.any((n) => n > 0)) Text(t.labStillNeeded(remaining.values.fold<int>(0, (a, b) => a + b)), key: const Key('lab-still-needed')),
              if (customer)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: OutlinedButton.icon(key: const Key('lab-site-code'), icon: const Icon(Icons.pin_outlined), label: Text(t.labSiteCodeButton), onPressed: _busy ? null : _siteCode),
                ),
              for (final a in assignments)
                Card(
                  key: Key('lab-as-${a['id']}'),
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Text('${a['worker']} — ${a['skill_title'] ?? a['skill']}', style: Theme.of(context).textTheme.titleSmall),
                      Text('${a['start_date']} → ${a['end_date']}${a['released'] == true ? ' · ${t.labReleased}' : ''}'),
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
                            if (d['site_code_verified'] == true) t.labCodeVerified,
                            if (d['recorded_offline'] == true) t.labEnteredOffline(localTime(d['device_recorded_at'] as String?)),
                            if (d['location'] != null) t.labLocationAt((d['location'] as Map)['lat'] as String, (d['location'] as Map)['lng'] as String, (d['location'] as Map)['accuracy_m'] as int)
                            else if (d['location_recorded'] == true) t.labLocationDeleted,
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
                      if (a['released'] != true && (a['end_date'] as String).compareTo(today) >= 0)
                        Wrap(spacing: 4, children: [
                          TextButton(key: Key('as-extend-${a['id']}'), onPressed: _busy ? null : () => _extend(a), child: Text(t.labExtend)),
                          if (!customer) TextButton(key: Key('as-replace-${a['id']}'), onPressed: _busy ? null : () => _replace(a), child: Text(t.labReplace)),
                          if (customer) TextButton(key: Key('as-remove-${a['id']}'), onPressed: _busy ? null : () => _remove(a), child: Text(t.labRemove)),
                        ]),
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
              if (changes.isNotEmpty) ...[
                const Divider(height: 32),
                Text(t.labChanges, style: Theme.of(context).textTheme.titleMedium),
                for (final c in changes)
                  ListTile(
                    key: Key('ch-${c['id']}'),
                    contentPadding: EdgeInsets.zero,
                    title: Text(changeLine(t, c, workerOf(c['assignment_id']))),
                    subtitle: Text('${changeStatusName(t, c['status'] as String?)} · ${c['reason']}${c['decision_note'] != null ? ' · ${c['decision_note']}' : ''}'),
                    trailing: c['status'] != 'pending'
                        ? null
                        : c['proposed_by'] == mySide
                            ? TextButton(key: Key('ch-cancel-${c['id']}'), onPressed: _busy ? null : () => _decide(c, 'cancel'), child: Text(t.labCancelChange))
                            : Wrap(children: [
                                IconButton(key: Key('ch-ok-${c['id']}'), tooltip: t.labApprove, icon: const Icon(Icons.check_circle_outline), onPressed: _busy ? null : () => _decide(c, 'approve')),
                                IconButton(key: Key('ch-no-${c['id']}'), tooltip: t.labDecline, icon: const Icon(Icons.cancel_outlined), onPressed: _busy ? null : () => _decide(c, 'decline')),
                              ]),
                  ),
              ],
              const Divider(height: 32),
              Text(t.labIncidents, style: Theme.of(context).textTheme.titleMedium),
              for (final i in _incidents)
                ListTile(
                  key: Key('inc-${i['id']}'),
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(i['kind'] == 'injury' ? Icons.healing_outlined : Icons.warning_amber_outlined),
                  title: Text('${incidentName(t, i['kind'] as String?)} · ${i['occurred_on']}'),
                  subtitle: Text('${i['description']}${i['action_taken'] != null ? '\n${i['action_taken']}' : ''}'),
                ),
              OutlinedButton.icon(key: const Key('inc-report'), icon: const Icon(Icons.health_and_safety_outlined), label: Text(t.labIncidentReport), onPressed: _busy ? null : _reportIncident),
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
              if (((sheet?['weeks'] as List?) ?? const []).isNotEmpty) ...[
                Wrap(spacing: 6, children: [
                  ChoiceChip(key: const Key('sheet-week'), label: Text(t.labByWeek), selected: _period == 'week', onSelected: (_) => setState(() => _period = 'week')),
                  ChoiceChip(key: const Key('sheet-month'), label: Text(t.labByMonth), selected: _period == 'month', onSelected: (_) => setState(() => _period = 'month')),
                ]),
                for (final p in ((sheet?[_period == 'week' ? 'weeks' : 'months'] as List?) ?? const []).cast<Map<String, dynamic>>())
                  ListTile(
                    key: Key('period-${p['period']}'),
                    dense: true,
                    contentPadding: EdgeInsets.zero,
                    title: Text(_period == 'week' ? t.labWeekOf(p['period'] as String) : p['period'] as String),
                    subtitle: Text(t.labSheetLine(p['days'] as String, p['overtime_hours'] as String)),
                    trailing: Text('LKR ${formatLkr(p['amount'] as String?)}'),
                  ),
              ],
              Text(t.labSheetTotal(formatLkr(sheet?['total'] as String?)), key: const Key('sheet-total'), style: Theme.of(context).textTheme.titleMedium),
              Text(t.labPaymentNote, style: Theme.of(context).textTheme.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}
