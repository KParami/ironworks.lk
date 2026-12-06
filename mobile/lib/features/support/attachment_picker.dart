import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/app_state.dart';
import '../../core/document_picker.dart';
import '../../core/support_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Holds the IDs of screenshots/PDFs already uploaded for the next message.
class AttachmentController extends ChangeNotifier {
  final List<String> fileIds = [];
  final List<String> names = [];
  bool uploading = false;

  void clear() {
    fileIds.clear();
    names.clear();
    notifyListeners();
  }

  void setUploading(bool value) {
    uploading = value;
    notifyListeners();
  }

  void add(String id, String name) {
    fileIds.add(id);
    names.add(name);
    notifyListeners();
  }
}

/// "Attach screenshot or PDF" button. Hidden when the admin has file uploads switched off.
class AttachmentPicker extends StatefulWidget {
  const AttachmentPicker({super.key, required this.controller, this.enabled = true});

  final AttachmentController controller;
  final bool enabled;

  @override
  State<AttachmentPicker> createState() => _AttachmentPickerState();
}

class _AttachmentPickerState extends State<AttachmentPicker> {
  String? _error;

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_changed);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_changed);
    super.dispose();
  }

  void _changed() {
    if (mounted) {
      setState(() {});
    }
  }

  Future<void> _pick() async {
    final state = AppScope.of(context);
    final t = AppLocalizations.of(context);
    final actorId = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
    if (actorId == null) {
      return;
    }
    setState(() => _error = null);
    widget.controller.setUploading(true);
    try {
      final doc = await state.picker.pick(maxBytes: state.config.maxUploadMb * 1024 * 1024);
      if (doc != null) {
        if (!DocumentPicker.allowedMimes.contains(doc.mime)) {
          throw ApiException(status: 422, code: 'file.rejected', message: '');
        }
        final id = await state.support.uploadAttachment(actorId, doc);
        widget.controller.add(id, doc.name);
      }
    } on PickerException catch (e) {
      if (mounted) {
        setState(() => _error = e.code == 'too_large' ? t.verificationFileTooLarge : t.verificationPickerUnavailable);
      }
    } on ApiException catch (e) {
      if (mounted) {
        setState(() => _error = e.code == 'file.rejected' ? t.verificationFileRejected : errorText(context, e));
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    } finally {
      widget.controller.setUploading(false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    if (!state.config.moduleOn('file_uploads', state.mode, fallback: false)) {
      return const SizedBox.shrink();
    }
    final c = widget.controller;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (_error != null) ErrorBanner(message: _error!),
        for (final n in c.names) ListTile(dense: true, contentPadding: EdgeInsets.zero, leading: const Icon(Icons.attach_file), title: Text(n)),
        TextButton.icon(
          key: const Key('support-attach'),
          icon: const Icon(Icons.attach_file),
          label: Text(t.supportAttach),
          onPressed: !widget.enabled || c.uploading || c.fileIds.length >= SupportRepository.maxAttachments ? null : _pick,
        ),
        if (c.uploading) const LinearProgressIndicator(),
      ],
    );
  }
}
