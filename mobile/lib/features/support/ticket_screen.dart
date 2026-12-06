import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'attachment_picker.dart';
import 'support_labels.dart';

/// One support request: the conversation, reply box, and rating when resolved.
/// While open it refreshes every [pollEvery] so team replies appear without leaving the screen.
class TicketScreen extends StatefulWidget {
  const TicketScreen({super.key, required this.ticketId, this.pollEvery = const Duration(seconds: 10)});

  final String ticketId;
  final Duration pollEvery;

  @override
  State<TicketScreen> createState() => _TicketScreenState();
}

class _TicketScreenState extends State<TicketScreen> {
  Map<String, dynamic>? _ticket;
  String? _error;
  bool _busy = false;
  int _score = 0;
  Timer? _timer;
  final _reply = TextEditingController();
  final _comment = TextEditingController();
  final _attachments = AttachmentController();
  IdempotencyKey _replyKey = IdempotencyKey();

  @override
  void initState() {
    super.initState();
    _attachments.addListener(_changed);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _load();
      _timer = Timer.periodic(widget.pollEvery, (_) => _load(quiet: true));
    });
  }

  void _changed() {
    if (mounted) {
      setState(() {});
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    _attachments.removeListener(_changed);
    _attachments.dispose();
    _reply.dispose();
    _comment.dispose();
    super.dispose();
  }

  Future<void> _load({bool quiet = false}) async {
    if (!mounted || (_busy && quiet)) {
      return;
    }
    try {
      final tk = await AppScope.of(context).support.ticket(widget.ticketId);
      if (mounted) {
        setState(() {
          _ticket = tk;
          _error = null;
        });
        if (tk['status'] == 'closed') {
          _timer?.cancel();
        }
      }
    } catch (e) {
      // A failed background refresh keeps the conversation on screen.
      if (mounted && !quiet) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _send() async {
    if (_reply.text.trim().isEmpty) {
      return;
    }
    final support = AppScope.of(context).support;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final tk = await support.reply(widget.ticketId, _reply.text, List.of(_attachments.fileIds), _replyKey);
      _replyKey = IdempotencyKey();
      _reply.clear();
      _attachments.clear();
      if (mounted) {
        setState(() => _ticket = tk);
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

  Future<void> _rate() async {
    final support = AppScope.of(context).support;
    final messenger = ScaffoldMessenger.of(context);
    final thanks = AppLocalizations.of(context).supportThanks;
    setState(() => _busy = true);
    try {
      final tk = await support.rate(widget.ticketId, _score, _comment.text);
      messenger.showSnackBar(SnackBar(content: Text(thanks)));
      if (mounted) {
        setState(() => _ticket = tk);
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
    final tk = _ticket;
    if (tk == null) {
      return Scaffold(
        appBar: AppBar(title: Text(t.helpSupport)),
        body: _error != null
            ? ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), OutlinedButton(onPressed: _load, child: Text(t.retry))])
            : const Center(child: CircularProgressIndicator()),
      );
    }
    final messages = (tk['messages'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
    final scheme = Theme.of(context).colorScheme;
    return Scaffold(
      appBar: AppBar(title: Text(tk['reference'] as String? ?? '')),
      body: Column(
        children: [
          Expanded(
            child: ListView(
              key: const Key('ticket-conversation'),
              padding: const EdgeInsets.all(16),
              children: [
                Text(tk['subject'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium),
                Text(supportStatusName(t, tk['status'] as String? ?? ''), key: const Key('ticket-status')),
                if (_error != null) ...[const SizedBox(height: 8), ErrorBanner(message: _error!)],
                const SizedBox(height: 12),
                for (final m in messages)
                  Align(
                    alignment: m['from'] == 'user' ? Alignment.centerRight : Alignment.centerLeft,
                    child: Card(
                      key: Key('message-${m['id']}'),
                      color: m['from'] == 'user' ? scheme.primaryContainer : scheme.surfaceContainerHighest,
                      child: Padding(
                        padding: const EdgeInsets.all(10),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(m['from'] == 'user' ? t.supportYou : t.supportTeam, style: Theme.of(context).textTheme.labelMedium),
                            // Message text is shown literally (never as markup or a link to follow automatically).
                            Text(m['body'] as String? ?? ''),
                            if ((m['attachments'] as List<dynamic>? ?? const []).isNotEmpty)
                              Text(t.supportAttachments((m['attachments'] as List<dynamic>).length), style: Theme.of(context).textTheme.bodySmall),
                            Text(shortDateTime(m['created_at'] as String?), style: Theme.of(context).textTheme.bodySmall),
                          ],
                        ),
                      ),
                    ),
                  ),
                if (tk['can_rate'] == true) ...[
                  const Divider(height: 32),
                  Text(t.supportRateTitle, style: Theme.of(context).textTheme.titleSmall),
                  Row(
                    children: [
                      for (var i = 1; i <= 5; i++)
                        IconButton(
                          key: Key('star-$i'),
                          tooltip: '$i',
                          icon: Icon(i <= _score ? Icons.star : Icons.star_border),
                          onPressed: _busy ? null : () => setState(() => _score = i),
                        ),
                    ],
                  ),
                  TextField(controller: _comment, maxLength: 1000, decoration: InputDecoration(labelText: t.supportMessage)),
                  FilledButton(key: const Key('rate-send'), onPressed: _busy || _score == 0 ? null : _rate, child: Text(t.supportRateSend)),
                ],
                if (tk['can_reply'] != true) Padding(padding: const EdgeInsets.only(top: 12), child: Text(t.supportClosedNote, key: const Key('ticket-closed'))),
              ],
            ),
          ),
          if (tk['can_reply'] == true)
            SafeArea(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    AttachmentPicker(controller: _attachments, enabled: !_busy),
                    Row(
                      children: [
                        Expanded(
                          child: TextField(
                            key: const Key('ticket-reply'),
                            controller: _reply,
                            minLines: 1,
                            maxLines: 4,
                            maxLength: 5000,
                            decoration: InputDecoration(hintText: t.supportReplyHint, counterText: ''),
                          ),
                        ),
                        IconButton(
                          key: const Key('ticket-reply-send'),
                          tooltip: t.supportSend,
                          icon: const Icon(Icons.send),
                          onPressed: _busy || _attachments.uploading ? null : _send,
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}
