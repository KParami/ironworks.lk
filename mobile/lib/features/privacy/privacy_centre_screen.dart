import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../core/privacy_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/empty_note.dart';

/// Privacy centre (MOB-C03/C04, PRIV-01/03): optional marketing consent per purpose and the
/// person's own privacy requests. The server keeps the consent history and checks identity.
class PrivacyCentreScreen extends StatefulWidget {
  const PrivacyCentreScreen({super.key});

  @override
  State<PrivacyCentreScreen> createState() => _PrivacyCentreScreenState();
}

class _PrivacyCentreScreenState extends State<PrivacyCentreScreen> {
  List<Map<String, dynamic>>? _consents;
  List<Map<String, dynamic>>? _requests;
  String? _error;
  final Set<String> _saving = {};

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  PrivacyRepository get _repo => AppScope.of(context).privacy;

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final results = await Future.wait([_repo.consents(), _repo.requests()]);
      if (mounted) {
        setState(() {
          _consents = results[0];
          _requests = results[1];
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _toggle(String purpose, bool granted) async {
    final messenger = ScaffoldMessenger.of(context);
    setState(() => _saving.add(purpose));
    try {
      final updated = await _repo.setConsent(purpose, granted);
      if (mounted) {
        setState(() => _consents = [for (final c in _consents!) c['purpose'] == purpose ? updated : c]);
      }
    } catch (e) {
      if (mounted) {
        messenger.showSnackBar(SnackBar(content: Text(errorText(context, e))));
      }
    } finally {
      if (mounted) {
        setState(() => _saving.remove(purpose));
      }
    }
  }

  Future<void> _newRequest() async {
    final sent = await showDialog<bool>(context: context, builder: (_) => const _NewRequestDialog());
    if (sent == true && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(AppLocalizations.of(context).privacyRequestSent)));
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final Widget body;
    if (_error != null) {
      body = ListView(padding: const EdgeInsets.all(16), children: [
        ErrorBanner(message: _error!),
        const SizedBox(height: 8),
        OutlinedButton(key: const Key('privacy-retry'), onPressed: _load, child: Text(t.retry)),
      ]);
    } else if (_consents == null || _requests == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('privacy-centre'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.privacyCentreIntro),
            const SizedBox(height: 16),
            Text(t.marketingTitle, style: Theme.of(context).textTheme.titleMedium),
            Text(t.marketingHint, style: Theme.of(context).textTheme.bodySmall),
            for (final c in _consents!)
              SwitchListTile(
                key: Key('consent-${c['purpose']}'),
                title: Text(_purposeLabel(t, c['purpose'] as String? ?? '')),
                value: c['granted'] == true,
                onChanged: _saving.contains(c['purpose']) ? null : (v) => _toggle(c['purpose'] as String, v),
              ),
            const Divider(height: 32),
            Text(t.privacyRequests, style: Theme.of(context).textTheme.titleMedium),
            if (_requests!.isEmpty)
              EmptyNote(t.privacyRequestsEmpty, key: const Key('privacy-requests-empty'), icon: Icons.shield_outlined),
            for (final r in _requests!) _RequestTile(request: r),
            const SizedBox(height: 8),
            FilledButton.icon(
              key: const Key('new-privacy-request'),
              icon: const Icon(Icons.add),
              label: Text(t.newPrivacyRequest),
              onPressed: _newRequest,
            ),
            const SizedBox(height: 16),
            Text(t.privacyDeletionHint, style: Theme.of(context).textTheme.bodySmall),
          ],
        ),
      );
    }
    return Scaffold(appBar: AppBar(title: Text(t.privacyCentre)), body: body);
  }
}

String _purposeLabel(AppLocalizations t, String purpose) => switch (purpose) {
      'marketing_sms' => t.consentMarketingSms,
      'marketing_push' => t.consentMarketingPush,
      'marketing_email' => t.consentMarketingEmail,
      _ => purpose,
    };

String _typeLabel(AppLocalizations t, String type) => switch (type) {
      'access' => t.privacyTypeAccess,
      'export' => t.privacyTypeExport,
      'correction' => t.privacyTypeCorrection,
      'objection' => t.privacyTypeObjection,
      _ => t.privacyTypeOther,
    };

String _statusLabel(AppLocalizations t, String status) => switch (status) {
      'in_progress' => t.privacyStatusInProgress,
      'completed' => t.privacyStatusCompleted,
      'rejected' => t.privacyStatusRejected,
      _ => t.privacyStatusSubmitted,
    };

String _date(String? iso) {
  final d = DateTime.tryParse(iso ?? '')?.toLocal();
  return d == null ? '' : '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}

class _RequestTile extends StatelessWidget {
  const _RequestTile({required this.request});

  final Map<String, dynamic> request;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final status = request['status'] as String? ?? 'submitted';
    final open = status == 'submitted' || status == 'in_progress';
    final reply = request['outcome_note'] as String?;
    return Card(
      key: Key('privacy-request-${request['id']}'),
      child: ListTile(
        title: Text(_typeLabel(t, request['type'] as String? ?? '')),
        subtitle: Text([
          _statusLabel(t, status),
          if (open) t.privacyAnswerBy(_date(request['due_at'] as String?)),
          // The privacy team's reply is plain text from staff; Text never interprets it.
          if (reply != null && reply.isNotEmpty) reply,
        ].join('\n')),
        isThreeLine: reply != null && reply.isNotEmpty,
      ),
    );
  }
}

class _NewRequestDialog extends StatefulWidget {
  const _NewRequestDialog();

  @override
  State<_NewRequestDialog> createState() => _NewRequestDialogState();
}

class _NewRequestDialogState extends State<_NewRequestDialog> {
  String _type = 'access';
  final _details = TextEditingController();
  final IdempotencyKey _key = IdempotencyKey(); // one key per dialog: a double tap sends one request
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _details.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    final navigator = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await AppScope.of(context).privacy.submit(_type, _details.text, _key);
      navigator.pop(true);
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
    return AlertDialog(
      title: Text(t.newPrivacyRequest),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            DropdownButtonFormField<String>(
              key: const Key('privacy-type'),
              initialValue: _type,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.privacyRequestType),
              items: [
                for (final type in PrivacyRepository.requestTypes)
                  DropdownMenuItem(value: type, child: Text(_typeLabel(t, type), overflow: TextOverflow.ellipsis)),
              ],
              onChanged: _busy ? null : (v) => setState(() => _type = v ?? _type),
            ),
            const SizedBox(height: 8),
            TextField(
              key: const Key('privacy-details'),
              controller: _details,
              maxLength: 2000,
              minLines: 2,
              maxLines: 5,
              decoration: InputDecoration(labelText: t.privacyRequestDetails),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: _busy ? null : () => Navigator.of(context).pop(false), child: Text(t.cancel)),
        FilledButton(key: const Key('privacy-submit'), onPressed: _busy ? null : _send, child: Text(t.privacyRequestSubmit)),
      ],
    );
  }
}
