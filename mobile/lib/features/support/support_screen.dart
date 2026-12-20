import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'new_ticket_screen.dart';
import 'support_labels.dart';
import 'ticket_screen.dart';
import '../../ui/empty_note.dart';

/// Help and support: my requests and a button to open a new one (FR-COM-08, BOP-03, IW-043m).
class SupportScreen extends StatefulWidget {
  const SupportScreen({super.key});

  @override
  State<SupportScreen> createState() => _SupportScreenState();
}

class _SupportScreenState extends State<SupportScreen> {
  List<Map<String, dynamic>>? _tickets;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final list = await AppScope.of(context).support.tickets();
      if (mounted) {
        setState(() => _tickets = list);
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _openNew() async {
    final created = await Navigator.of(context).push(MaterialPageRoute<Map<String, dynamic>>(builder: (_) => const NewTicketScreen()));
    if (created != null && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(AppLocalizations.of(context).supportSent(created['reference'] as String? ?? ''))));
      await _load();
    }
  }

  Future<void> _openTicket(String id) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => TicketScreen(ticketId: id)));
    if (mounted) {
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
        OutlinedButton(key: const Key('support-retry'), onPressed: _load, child: Text(t.retry)),
      ]);
    } else if (_tickets == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('support-screen'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.supportIntro),
            const SizedBox(height: 12),
            Text(t.supportMyRequests, style: Theme.of(context).textTheme.titleMedium),
            if (_tickets!.isEmpty) EmptyNote(t.supportNoRequests, key: const Key('support-empty'), icon: Icons.support_agent),
            for (final tk in _tickets!)
              Card(
                child: ListTile(
                  key: Key('ticket-${tk['id']}'),
                  // Subject is the person's own text; Text shows it literally.
                  title: Text(tk['subject'] as String? ?? ''),
                  subtitle: Text('${tk['reference']} · ${supportStatusName(t, tk['status'] as String? ?? '')}\n${supportTypeName(t, tk['type'] as String? ?? '')}'),
                  isThreeLine: true,
                  trailing: tk['status'] == 'pending_user' ? Icon(Icons.mark_chat_unread_outlined, color: Theme.of(context).colorScheme.primary) : null,
                  onTap: () => _openTicket(tk['id'] as String),
                ),
              ),
          ],
        ),
      );
    }
    return Scaffold(
      appBar: AppBar(title: Text(t.helpSupport)),
      body: body,
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('support-new'),
        icon: const Icon(Icons.add_comment_outlined),
        label: Text(t.supportNewRequest),
        onPressed: _openNew,
      ),
    );
  }
}
