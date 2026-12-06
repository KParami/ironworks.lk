import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../core/support_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'attachment_picker.dart';
import 'support_labels.dart';

/// New support request. Pops with the created ticket so the list can show its reference.
class NewTicketScreen extends StatefulWidget {
  const NewTicketScreen({super.key});

  @override
  State<NewTicketScreen> createState() => _NewTicketScreenState();
}

class _NewTicketScreenState extends State<NewTicketScreen> {
  final _form = GlobalKey<FormState>();
  final _subject = TextEditingController();
  final _body = TextEditingController();
  final _related = TextEditingController();
  final _attachments = AttachmentController();
  String _type = 'account';
  bool _busy = false;
  String? _error;
  final IdempotencyKey _key = IdempotencyKey(); // a double tap or retry sends one request

  @override
  void initState() {
    super.initState();
    _attachments.addListener(_changed);
  }

  void _changed() {
    if (mounted) {
      setState(() {});
    }
  }

  @override
  void dispose() {
    _attachments.removeListener(_changed);
    _attachments.dispose();
    _subject.dispose();
    _body.dispose();
    _related.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final state = AppScope.of(context);
    final navigator = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final created = await state.support.open(
        type: _type,
        mode: state.mode,
        subject: _subject.text,
        body: _body.text,
        relatedReference: _related.text,
        fileIds: _attachments.fileIds,
        key: _key,
      );
      navigator.pop(created);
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
    return Scaffold(
      appBar: AppBar(title: Text(t.supportNewRequest)),
      body: Form(
        key: _form,
        child: ListView(
          key: const Key('new-ticket'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            DropdownButtonFormField<String>(
              key: const Key('ticket-type'),
              initialValue: _type,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.supportTopic),
              items: [for (final ty in SupportRepository.types) DropdownMenuItem(value: ty, child: Text(supportTypeName(t, ty)))],
              onChanged: _busy ? null : (v) => setState(() => _type = v ?? _type),
            ),
            const SizedBox(height: 8),
            TextFormField(
              key: const Key('ticket-subject'),
              controller: _subject,
              maxLength: 150,
              decoration: InputDecoration(labelText: t.supportSubject),
              validator: (v) => (v ?? '').trim().length < 3 ? t.supportSubject : null,
            ),
            TextFormField(
              key: const Key('ticket-body'),
              controller: _body,
              maxLength: 5000,
              minLines: 4,
              maxLines: 10,
              decoration: InputDecoration(labelText: t.supportMessage),
              validator: (v) => (v ?? '').trim().length < 5 ? t.supportMessage : null,
            ),
            TextFormField(
              key: const Key('ticket-related'),
              controller: _related,
              maxLength: 60,
              decoration: InputDecoration(labelText: t.supportRelated),
            ),
            AttachmentPicker(controller: _attachments, enabled: !_busy),
            const SizedBox(height: 12),
            FilledButton(key: const Key('ticket-send'), onPressed: _busy || _attachments.uploading ? null : _send, child: Text(t.supportSend)),
            if (_busy) const Padding(padding: EdgeInsets.only(top: 8), child: LinearProgressIndicator()),
          ],
        ),
      ),
    );
  }
}
