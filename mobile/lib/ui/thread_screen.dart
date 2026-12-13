import 'package:material_ui/material_ui.dart';

import '../l10n/app_localizations.dart';
import 'messages.dart';

/// Private two-party conversation (orders, bookings). Loading and sending are given by the caller. Pull to refresh.
class ThreadScreen extends StatefulWidget {
  const ThreadScreen({super.key, required this.title, required this.load, required this.send, this.actions = const []});

  final String title;
  final Future<List<Map<String, dynamic>>> Function() load;
  final Future<Object?> Function(String body) send;

  /// App bar actions, e.g. the report/block menu for this conversation.
  final List<Widget> actions;

  @override
  State<ThreadScreen> createState() => _ThreadScreenState();
}

class _ThreadScreenState extends State<ThreadScreen> {
  final _text = TextEditingController();
  List<Map<String, dynamic>>? _messages;
  String? _error;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final list = await widget.load();
      if (mounted) {
        setState(() {
          _messages = list;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _send() async {
    final body = _text.text.trim();
    if (body.isEmpty) {
      return;
    }
    setState(() => _sending = true);
    try {
      await widget.send(body);
      _text.clear();
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    } finally {
      if (mounted) {
        setState(() => _sending = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final scheme = Theme.of(context).colorScheme;
    final list = _messages;
    return Scaffold(
      appBar: AppBar(title: Text(widget.title), actions: widget.actions),
      body: Column(children: [
        if (_error != null) Padding(padding: const EdgeInsets.all(8), child: ErrorBanner(message: _error!)),
        Padding(padding: const EdgeInsets.fromLTRB(16, 8, 16, 0), child: Text(t.messagesPrivate, style: Theme.of(context).textTheme.bodySmall)),
        Expanded(
          child: list == null
              ? const Center(child: CircularProgressIndicator())
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    key: const Key('chat-thread'),
                    padding: const EdgeInsets.all(16),
                    children: [
                      if (list.isEmpty) Text(t.noMessagesYet),
                      for (final m in list)
                        Align(
                          alignment: m['mine'] == true ? Alignment.centerRight : Alignment.centerLeft,
                          child: Container(
                            margin: const EdgeInsets.symmetric(vertical: 4),
                            padding: const EdgeInsets.all(10),
                            constraints: const BoxConstraints(maxWidth: 320),
                            decoration: BoxDecoration(
                              color: m['mine'] == true ? scheme.primaryContainer : scheme.surfaceContainerHighest,
                              borderRadius: BorderRadius.circular(10),
                            ),
                            child: Text(m['body'] as String? ?? ''),
                          ),
                        ),
                    ],
                  ),
                ),
        ),
        SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(8),
            child: Row(children: [
              Expanded(
                child: TextField(
                  key: const Key('chat-input'),
                  controller: _text,
                  maxLength: 2000,
                  minLines: 1,
                  maxLines: 4,
                  decoration: InputDecoration(hintText: t.writeMessage, counterText: ''),
                ),
              ),
              IconButton(key: const Key('chat-send'), tooltip: t.send, onPressed: _sending ? null : _send, icon: const Icon(Icons.send)),
            ]),
          ),
        ),
      ]),
    );
  }
}
