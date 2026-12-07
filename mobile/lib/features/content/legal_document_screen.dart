import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// One published legal document (IW-028). Plain text; if not translated yet, the English text is shown with a note.
class LegalDocumentScreen extends StatefulWidget {
  const LegalDocumentScreen({super.key, required this.kind});

  final String kind;

  @override
  State<LegalDocumentScreen> createState() => _LegalDocumentScreenState();
}

class _LegalDocumentScreenState extends State<LegalDocumentScreen> {
  Map<String, dynamic>? _doc;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    setState(() => _error = null);
    try {
      final d = await AppScope.of(context).content.legal(widget.kind);
      if (mounted) {
        setState(() => _doc = d);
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
    final d = _doc;
    return Scaffold(
      appBar: AppBar(title: Text((d?['title'] as String?) ?? t.legalTitle)),
      body: SafeArea(
        child: _error != null
            ? ListView(padding: const EdgeInsets.all(16), children: [
                ErrorBanner(message: _error!),
                TextButton(onPressed: _load, child: Text(t.retry)),
              ])
            : d == null
                ? Center(child: Semantics(label: t.loading, child: const CircularProgressIndicator()))
                : ListView(
                    key: const Key('legal-document'),
                    padding: const EdgeInsets.all(16),
                    children: [
                      Text(d['title'] as String? ?? '', style: Theme.of(context).textTheme.headlineSmall),
                      const SizedBox(height: 4),
                      Text(t.legalVersion((d['version'] as int? ?? 0).toString()), style: Theme.of(context).textTheme.bodySmall),
                      if (d['translated'] == false)
                        Card(
                          key: const Key('legal-english-only'),
                          child: Padding(padding: const EdgeInsets.all(12), child: Text(t.legalEnglishOnly)),
                        ),
                      const SizedBox(height: 12),
                      SelectableText(d['body'] as String? ?? ''),
                    ],
                  ),
      ),
    );
  }
}
