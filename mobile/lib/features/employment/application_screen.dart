import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/thread_screen.dart';
import '../rentals/rental_common.dart';
import 'job_common.dart';
import '../safety/safety_menu.dart';

/// One application, for the worker or the employer (WORK5-01/02): shared details, timeline, next steps and messages.
class ApplicationScreen extends StatefulWidget {
  const ApplicationScreen({super.key, required this.actorId, required this.applicationId});

  final String actorId;
  final String applicationId;

  @override
  State<ApplicationScreen> createState() => _ApplicationScreenState();
}

class _ApplicationScreenState extends State<ApplicationScreen> {
  Map<String, dynamic>? _a;
  String? _error;
  bool _busy = false;

  static const _open = ['submitted', 'viewed', 'shortlisted', 'interview', 'offer'];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final a = await AppScope.of(context).employment.application(widget.actorId, widget.applicationId);
      if (mounted) {
        setState(() {
          _a = a;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _move(String action, {String? askTitle, String? hint}) async {
    final state = AppScope.of(context);
    String? note;
    if (askTitle != null) {
      note = await askText(context, askTitle, hint: hint, maxLength: 1000, okLabel: askTitle);
      if (note == null || note.trim().isEmpty) {
        return;
      }
      note = note.trim();
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final a = await state.employment.move(widget.actorId, widget.applicationId, action, note: note);
      if (mounted) {
        setState(() => _a = a);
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

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final a = _a;
    final employer = a?['side'] == 'employer';
    final status = a?['status'] as String?;
    final open = _open.contains(status);
    final shared = ((a?['shared'] as Map?) ?? const {}).cast<String, Object?>();
    final timeline = ((a?['timeline'] as List?) ?? const []).cast<Map<String, dynamic>>();
    return Scaffold(
      appBar: AppBar(title: Text(a?['number'] as String? ?? t.jbMyApplications)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('ja-page'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (a == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (a != null) ...[
              Text((a['vacancy'] as Map?)?['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
              Text(employer ? '${t.jbApplicant}: ${a['applicant'] ?? ''}' : '${(a['vacancy'] as Map?)?['employer'] ?? ''} · ${(a['vacancy'] as Map?)?['town'] ?? ''}'),
              Text(applicationStatus(t, status), key: const Key('ja-status'), style: Theme.of(context).textTheme.titleMedium),
              const SizedBox(height: 8),
              Text(t.jbShared, style: Theme.of(context).textTheme.titleMedium),
              LabeledLine(t.jbHeadline, shared['headline'] as String?),
              for (final e in shared.entries.where((e) => e.key != 'headline')) LabeledLine(shareFieldName(t, e.key), sharedValue(e.value)),
              if (a['note'] != null) LabeledLine(t.jbNote, a['note'] as String),
              const SizedBox(height: 8),
              if (employer && open)
                Wrap(spacing: 8, children: [
                  if (status == 'submitted' || status == 'viewed')
                    FilledButton(key: const Key('ja-shortlist'), onPressed: _busy ? null : () => _move('shortlist'), child: Text(t.jbShortlist)),
                  if (status == 'shortlisted' || status == 'interview')
                    OutlinedButton(key: const Key('ja-interview'), onPressed: _busy ? null : () => _move('interview', askTitle: t.jbInterview, hint: t.jbInterviewHint), child: Text(t.jbInterview)),
                  if (status == 'shortlisted' || status == 'interview')
                    FilledButton(key: const Key('ja-offer'), onPressed: _busy ? null : () => _move('offer', askTitle: t.jbOffer, hint: t.jbOfferHint), child: Text(t.jbOffer)),
                  if (status != 'offer') TextButton(key: const Key('ja-reject'), onPressed: _busy ? null : () => _move('reject'), child: Text(t.jbReject)),
                ]),
              if (!employer && open)
                Wrap(spacing: 8, children: [
                  if (status == 'offer') ...[
                    FilledButton(key: const Key('ja-accept'), onPressed: _busy ? null : () => _move('accept'), child: Text(t.jbAccept)),
                    OutlinedButton(key: const Key('ja-decline'), onPressed: _busy ? null : () => _move('decline'), child: Text(t.jbDecline)),
                  ] else
                    TextButton(key: const Key('ja-withdraw'), onPressed: _busy ? null : () => _move('withdraw'), child: Text(t.jbWithdraw)),
                ]),
              const Divider(height: 32),
              Text(t.jbTimeline, style: Theme.of(context).textTheme.titleMedium),
              for (final e in timeline)
                ListTile(
                  dense: true,
                  leading: const Icon(Icons.circle, size: 10),
                  title: Text(applicationStatus(t, e['status'] as String?)),
                  subtitle: e['note'] == null ? null : Text(e['note'] as String),
                ),
              const Divider(height: 32),
              OutlinedButton.icon(
                key: const Key('ja-messages'),
                icon: const Icon(Icons.chat_bubble_outline),
                label: Text(t.messagesTitle),
                onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => ThreadScreen(
                    title: (a['vacancy'] as Map?)?['title'] as String? ?? t.messagesTitle,
                    load: () => state.employment.messages(widget.actorId, widget.applicationId),
                    send: (body) => state.employment.send(widget.actorId, widget.applicationId, body),
                    actions: [SafetyMenu.conversation(actorId: widget.actorId, kind: 'job_application', id: widget.applicationId)],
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
