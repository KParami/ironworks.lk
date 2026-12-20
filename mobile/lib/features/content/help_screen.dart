import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../support/support_screen.dart';
import 'legal_document_screen.dart';
import '../../ui/empty_note.dart';

/// Help (FAQ) written by the team in the admin console, plus terms and policies (IW-047, IW-028).
class HelpScreen extends StatefulWidget {
  const HelpScreen({super.key, this.audience});

  /// 'customer' or 'provider' (the current mode); null shows everything.
  final String? audience;

  @override
  State<HelpScreen> createState() => _HelpScreenState();
}

class _HelpScreenState extends State<HelpScreen> {
  List<Map<String, dynamic>>? _articles;
  List<Map<String, dynamic>> _legal = const [];
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    final content = AppScope.of(context).content;
    try {
      final articles = await content.help(audience: widget.audience);
      final legal = await content.legalList();
      if (mounted) {
        setState(() {
          _articles = articles;
          _legal = legal;
        });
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
    final articles = _articles;
    return Scaffold(
      appBar: AppBar(title: Text(t.helpTitle)),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            key: const Key('help-list'),
            padding: const EdgeInsets.all(16),
            children: [
              if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
              if (articles == null && _error == null) Center(child: Semantics(label: t.loading, child: const CircularProgressIndicator())),
              if (articles != null && articles.isEmpty) EmptyNote(t.helpEmpty, icon: Icons.menu_book_outlined),
              for (final a in articles ?? const <Map<String, dynamic>>[])
                Card(
                  child: ExpansionTile(
                    key: Key('help-${a['slug']}'),
                    title: Text(a['title'] as String? ?? ''),
                    childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                    expandedCrossAxisAlignment: CrossAxisAlignment.start,
                    children: [SelectableText(a['body'] as String? ?? '')],
                  ),
                ),
              const SizedBox(height: 8),
              ListTile(
                key: const Key('help-contact'),
                leading: const Icon(Icons.support_agent),
                title: Text(t.helpContact),
                onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const SupportScreen())),
              ),
              if (_legal.isNotEmpty) ...[
                const Divider(),
                Text(t.legalTitle, style: Theme.of(context).textTheme.titleMedium),
                for (final d in _legal)
                  ListTile(
                    key: Key('legal-${d['kind']}'),
                    leading: const Icon(Icons.description_outlined),
                    title: Text(d['title'] as String? ?? ''),
                    onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => LegalDocumentScreen(kind: d['kind'] as String))),
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
