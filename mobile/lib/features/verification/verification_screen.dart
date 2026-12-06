import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_state.dart';
import '../../core/document_picker.dart';
import '../../core/idempotency.dart';
import '../../core/verification_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/labels.dart';
import '../../ui/messages.dart';

/// Verification of the selected profile's provider roles (FR-ID-05/06, IW-017m).
/// One card per role: start → add documents → send → status from the server. Documents never come back to the app.
class VerificationScreen extends StatefulWidget {
  const VerificationScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<VerificationScreen> createState() => _VerificationScreenState();
}

class _VerificationScreenState extends State<VerificationScreen> {
  List<Map<String, dynamic>>? _cases;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final cases = await AppScope.of(context).verification.cases(widget.actorId);
      if (mounted) {
        setState(() => _cases = cases);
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
    final state = AppScope.of(context);
    final actor = state.actors.firstWhere((a) => a['id'] == widget.actorId, orElse: () => const <String, dynamic>{});
    final roles = (actor['roles'] as List<dynamic>? ?? const [])
        .cast<Map<String, dynamic>>()
        .where((r) => VerificationRepository.verifiableRoles.contains(r['role']) && r['status'] != 'deactivated')
        .toList();

    final Widget body;
    if (_error != null) {
      body = ListView(padding: const EdgeInsets.all(16), children: [
        ErrorBanner(message: _error!),
        const SizedBox(height: 8),
        OutlinedButton(key: const Key('verification-retry'), onPressed: _load, child: Text(t.retry)),
      ]);
    } else if (_cases == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('verification-screen'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.verificationIntro),
            const SizedBox(height: 12),
            for (final r in roles)
              _RoleCard(
                actorId: widget.actorId,
                role: r['role'] as String,
                // Newest case for this role (the server returns newest first).
                current: _cases!.where((c) => c['role'] == r['role']).firstOrNull,
                onChanged: _load,
              ),
          ],
        ),
      );
    }
    return Scaffold(appBar: AppBar(title: Text(t.verificationTitle)), body: body);
  }
}

String verificationStatusName(AppLocalizations t, String? status) => switch (status) {
      'draft' => t.vStatusDraft,
      'submitted' => t.vStatusSubmitted,
      'under_review' => t.vStatusUnderReview,
      'more_info' => t.vStatusMoreInfo,
      'approved' => t.vStatusApproved,
      'rejected' => t.vStatusRejected,
      'suspended' => t.vStatusSuspended,
      _ => t.vStatusNone,
    };

String _kindName(AppLocalizations t, String kind) => switch (kind) {
      'nic_front' => t.kindNicFront,
      'nic_back' => t.kindNicBack,
      'business_registration' => t.kindBusinessRegistration,
      'authorization_letter' => t.kindAuthorizationLetter,
      'qualification' => t.kindQualification,
      _ => t.kindOther,
    };

String _scopeName(AppLocalizations t, String s) => switch (s) {
      'identity' => t.scopeIdentity,
      'business_registration' => t.scopeBusinessRegistration,
      'authorization' => t.scopeAuthorization,
      'qualification' => t.scopeQualification,
      _ => s,
    };

String _date(String? iso) {
  final d = DateTime.tryParse(iso ?? '')?.toLocal();
  return d == null ? '' : '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';
}

class _RoleCard extends StatefulWidget {
  const _RoleCard({required this.actorId, required this.role, required this.current, required this.onChanged});

  final String actorId;
  final String role;
  final Map<String, dynamic>? current;
  final Future<void> Function() onChanged;

  @override
  State<_RoleCard> createState() => _RoleCardState();
}

class _RoleCardState extends State<_RoleCard> {
  bool _busy = false;
  String? _error;
  final _note = TextEditingController();
  IdempotencyKey _openKey = IdempotencyKey();
  IdempotencyKey _submitKey = IdempotencyKey();

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _run(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
      await widget.onChanged();
    } catch (e) {
      if (mounted) {
        setState(() => _error = _message(e));
      }
    } finally {
      if (mounted) {
        setState(() => _busy = false);
      }
    }
  }

  String _message(Object e) {
    final t = AppLocalizations.of(context);
    if (e is PickerException) {
      return switch (e.code) {
        'too_large' => t.verificationFileTooLarge,
        'unavailable' => t.verificationPickerUnavailable,
        _ => t.genericError,
      };
    }
    if (e is ApiException && e.code == 'file.rejected') {
      return t.verificationFileRejected;
    }
    return errorText(context, e);
  }

  Future<void> _start() => _run(() async {
        await AppScope.of(context).verification.open(widget.actorId, widget.role, _openKey);
        _openKey = IdempotencyKey();
      });

  Future<void> _addDocument(String caseId) async {
    final state = AppScope.of(context);
    final kind = await showDialog<String>(context: context, builder: (_) => const _KindDialog());
    if (kind == null || !mounted) {
      return;
    }
    await _run(() async {
      final doc = await state.picker.pick(maxBytes: state.config.maxUploadMb * 1024 * 1024);
      if (doc == null) {
        return; // cancelled
      }
      if (!DocumentPicker.allowedMimes.contains(doc.mime)) {
        throw ApiException(status: 422, code: 'file.rejected', message: '');
      }
      await state.verification.addDocument(widget.actorId, caseId, kind, doc, IdempotencyKey());
    });
  }

  Future<void> _remove(String caseId, String documentId) =>
      _run(() => AppScope.of(context).verification.removeDocument(widget.actorId, caseId, documentId));

  Future<void> _submit(String caseId) {
    final messenger = ScaffoldMessenger.of(context);
    final sent = AppLocalizations.of(context).verificationSubmitted;
    return _run(() async {
      await AppScope.of(context).verification.submit(widget.actorId, caseId, _note.text, _submitKey);
      _submitKey = IdempotencyKey();
      messenger.showSnackBar(SnackBar(content: Text(sent)));
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final c = widget.current;
    final status = c?['status'] as String?;
    final editable = status == 'draft' || status == 'more_info';
    final canStart = c == null || status == 'rejected' || status == 'suspended';
    final uploadsOn = state.config.moduleOn('file_uploads', 'provider', fallback: false);
    final docs = (c?['documents'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final message = c?['message'] as String?;
    final scope = (c?['scope'] as List<dynamic>? ?? const []).cast<String>();

    return Card(
      key: Key('verification-${widget.role}'),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(actorRoleName(t, widget.role), style: Theme.of(context).textTheme.titleMedium),
            Text(verificationStatusName(t, status), key: Key('verification-status-${widget.role}')),
            if (_error != null) ...[const SizedBox(height: 8), ErrorBanner(message: _error!)],
            if (message != null && message.isNotEmpty) ...[
              const SizedBox(height: 8),
              Text(t.verificationMessageFromTeam, style: Theme.of(context).textTheme.labelLarge),
              // Plain text from staff; Text never interprets it.
              Text(message, key: Key('verification-message-${widget.role}')),
            ],
            if (status == 'approved') ...[
              const SizedBox(height: 8),
              Text(t.verificationChecked(scope.map((s) => _scopeName(t, s)).join(', '))),
              Text(t.verificationValidUntil(_date(c?['expires_at'] as String?))),
            ],
            if (editable) ...[
              const SizedBox(height: 8),
              if (docs.isEmpty) Text(t.verificationNoDocuments),
              for (final d in docs)
                ListTile(
                  key: Key('verification-doc-${d['id']}'),
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.description_outlined),
                  title: Text(_kindName(t, d['kind'] as String? ?? '')),
                  trailing: TextButton(
                    onPressed: _busy ? null : () => _remove(c!['id'] as String, d['id'] as String),
                    child: Text(t.verificationRemove),
                  ),
                ),
              if (!uploadsOn)
                Text(t.verificationUploadsOff, key: const Key('verification-uploads-off'))
              else
                OutlinedButton.icon(
                  key: Key('verification-add-${widget.role}'),
                  icon: const Icon(Icons.upload_file),
                  label: Text(t.verificationAddDocument),
                  onPressed: _busy || docs.length >= 10 ? null : () => _addDocument(c!['id'] as String),
                ),
              const SizedBox(height: 8),
              TextField(
                key: Key('verification-note-${widget.role}'),
                controller: _note,
                maxLength: 1000,
                maxLines: 3,
                minLines: 1,
                decoration: InputDecoration(labelText: t.verificationNote),
              ),
              FilledButton(
                key: Key('verification-submit-${widget.role}'),
                onPressed: _busy || docs.isEmpty ? null : () => _submit(c!['id'] as String),
                child: Text(t.verificationSubmit),
              ),
            ],
            if (canStart) ...[
              const SizedBox(height: 8),
              FilledButton(
                key: Key('verification-start-${widget.role}'),
                onPressed: _busy ? null : _start,
                child: Text(c == null ? t.verificationStart : t.verificationStartAgain),
              ),
            ],
            if (_busy) const Padding(padding: EdgeInsets.only(top: 8), child: LinearProgressIndicator()),
          ],
        ),
      ),
    );
  }
}

class _KindDialog extends StatelessWidget {
  const _KindDialog();

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return SimpleDialog(
      title: Text(t.verificationDocumentKind),
      children: [
        for (final k in VerificationRepository.kinds)
          SimpleDialogOption(key: Key('kind-$k'), onPressed: () => Navigator.of(context).pop(k), child: Text(_kindName(t, k))),
      ],
    );
  }
}
