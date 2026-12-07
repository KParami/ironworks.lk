import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'legal_document_screen.dart';

/// Shown after sign-in when updated terms need acceptance (IW-028, LEG-07). The person can read each document,
/// accept it, or sign out. The exact version and language are recorded on the server.
class PolicyAcceptanceScreen extends StatefulWidget {
  const PolicyAcceptanceScreen({super.key, required this.documents});

  final List<Map<String, dynamic>> documents;

  @override
  State<PolicyAcceptanceScreen> createState() => _PolicyAcceptanceScreenState();
}

class _PolicyAcceptanceScreenState extends State<PolicyAcceptanceScreen> {
  late final List<Map<String, dynamic>> _left = [...widget.documents];
  bool _busy = false;
  String? _error;

  Future<void> _accept(Map<String, dynamic> d) async {
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.content.accept(d['kind'] as String, d['version'] as int, state.locale?.languageCode ?? 'en');
      if (!mounted) {
        return;
      }
      setState(() => _left.remove(d));
      if (_left.isEmpty) {
        nav.pop(true);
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
    return PopScope(
      canPop: false,
      child: Scaffold(
        appBar: AppBar(title: Text(t.policiesTitle), automaticallyImplyLeading: false),
        body: SafeArea(
          child: ListView(
            key: const Key('policies-screen'),
            padding: const EdgeInsets.all(16),
            children: [
              Text(t.policiesIntro),
              if (_error != null) ...[const SizedBox(height: 8), ErrorBanner(message: _error!)],
              for (final d in _left)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(d['title'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium),
                        TextButton(
                          key: Key('policy-read-${d['kind']}'),
                          onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LegalDocumentScreen(kind: d['kind'] as String))),
                          child: Text(t.policyRead),
                        ),
                        FilledButton(
                          key: Key('policy-accept-${d['kind']}'),
                          onPressed: _busy ? null : () => _accept(d),
                          child: Text(t.policyAccept),
                        ),
                      ],
                    ),
                  ),
                ),
              const SizedBox(height: 16),
              TextButton(
                key: const Key('policies-sign-out'),
                onPressed: () {
                  Navigator.of(context).pop(false);
                  state.signOut();
                },
                child: Text(t.signOut),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
