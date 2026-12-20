import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/photos.dart';
import '../requests/new_request_screen.dart';
import 'price_text.dart';
import 'provider_screen.dart';
import '../../ui/empty_note.dart';

/// Providers for one service (IW-031): public fields only, in the reader's language.
class ProvidersScreen extends StatefulWidget {
  const ProvidersScreen({super.key, required this.category, required this.title});

  final String category;
  final String title;

  @override
  State<ProvidersScreen> createState() => _ProvidersScreenState();
}

class _ProvidersScreenState extends State<ProvidersScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;
  String? _locale;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final locale = Localizations.localeOf(context).languageCode;
    if (locale != _locale) {
      _locale = locale;
      _load();
    }
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).providers;
    final locale = _locale!;
    try {
      final res = await repo.search(category: widget.category, locale: locale);
      if (mounted) {
        setState(() {
          _items = (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
          _error = null;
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
    final Widget body;
    if (_error != null) {
      body = ListView(padding: const EdgeInsets.all(16), children: [
        ErrorBanner(message: _error!),
        OutlinedButton(onPressed: _load, child: Text(t.retry)),
      ]);
    } else if (_items == null) {
      body = const Center(child: CircularProgressIndicator());
    } else if (_items!.isEmpty) {
      body = ListView(padding: const EdgeInsets.all(16), children: [EmptyNote(t.providersNone, key: const Key('providers-empty'), icon: Icons.storefront_outlined)]);
    } else {
      body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('providers-list'),
          padding: const EdgeInsets.all(16),
          children: [
            for (final p in _items!)
              Card(
                child: ListTile(
                  key: Key('provider-${p['id']}'),
                  leading: SamplePhoto(samplePhotoFor('provider', _items!.indexOf(p), widget.category)),
                  title: Text(p['name'] as String? ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text([
                    if (p['verification'] != null) '✓ ${t.checkedByTeam}',
                    (p['districts'] as List<dynamic>? ?? const []).map((d) => (d as Map)['name']).take(3).join(', '),
                    for (final s in (p['services'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>().where((s) => s['category'] == widget.category))
                      priceText(t, s),
                  ].where((x) => x.isNotEmpty).join('\n')),
                  isThreeLine: true,
                  onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => ProviderScreen(providerId: p['id'] as String))),
                ),
              ),
          ],
        ),
      );
    }
    final state = AppScope.of(context);
    final actorId = (state.currentActor ?? state.actors.firstOrNull)?['id'] as String?;
    return Scaffold(
      appBar: AppBar(title: Text(widget.title)),
      body: body,
      // Signed-in customers describe the job once; every matching provider can then send a quote.
      floatingActionButton: actorId == null || !state.config.moduleOn('jobs', 'customer')
          ? null
          : FloatingActionButton.extended(
              key: const Key('post-request'),
              icon: const Icon(Icons.edit_note),
              label: Text(t.newRequest),
              onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => NewRequestScreen(actorId: actorId, category: widget.category, categoryTitle: widget.title))),
            ),
    );
  }
}
