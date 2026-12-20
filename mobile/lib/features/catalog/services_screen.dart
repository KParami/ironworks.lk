import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/illustrations.dart';
import '../../ui/messages.dart';
import '../providers/providers_screen.dart';
import '../../ui/empty_note.dart';

/// Browse service categories in the chosen language (IW-024). Requests for a chosen service follow (IW-032).
class ServicesScreen extends StatefulWidget {
  const ServicesScreen({super.key, this.family, this.title});

  /// Open on one service family (home photo tiles, IW-110f); null shows every family.
  final String? family;
  final String? title;

  @override
  State<ServicesScreen> createState() => _ServicesScreenState();
}

class _ServicesScreenState extends State<ServicesScreen> {
  List<Map<String, dynamic>>? _families;
  String? _error;
  String? _locale;
  String _query = '';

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
    final repo = AppScope.of(context).catalog;
    final locale = _locale!;
    _error = null; // no setState here: this also runs from didChangeDependencies (during build)
    try {
      final list = await repo.categories(locale);
      if (mounted) {
        setState(() => _families = list);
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
        OutlinedButton(
          key: const Key('services-retry'),
          onPressed: () {
            setState(() => _error = null);
            _load();
          },
          child: Text(t.retry),
        ),
      ]);
    } else if (_families == null) {
      body = const Center(child: CircularProgressIndicator());
    } else {
      final q = _query.trim().toLowerCase();
      final shown = <Map<String, dynamic>>[];
      for (final f in _families!) {
        if (widget.family != null && f['code'] != widget.family) {
          continue;
        }
        final children = (f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
        final familyHit = q.isEmpty || (f['title'] as String? ?? '').toLowerCase().contains(q);
        final hits = familyHit ? children : children.where((c) => (c['title'] as String? ?? '').toLowerCase().contains(q)).toList();
        if (hits.isNotEmpty) {
          shown.add({...f, 'children': hits});
        }
      }
      body = ListView(
        key: const Key('services-list'),
        padding: const EdgeInsets.all(16),
        children: [
          TextField(
            key: const Key('services-search'),
            decoration: InputDecoration(prefixIcon: const Icon(Icons.search), labelText: t.servicesSearch),
            onChanged: (v) => setState(() => _query = v),
          ),
          const SizedBox(height: 8),
          if (shown.isEmpty) EmptyNote(t.servicesNone, key: const Key('services-empty'), icon: Icons.search_off),
          for (final f in shown)
            // New state when the search starts or ends, so matching families open while searching.
            KeyedSubtree(
              key: ValueKey('${f['code']}-${q.isNotEmpty}'),
              child: Card(
              child: ExpansionTile(
                key: Key('family-${f['code']}'),
                initiallyExpanded: q.isNotEmpty || widget.family != null,
                shape: const Border(),
                collapsedShape: const Border(),
                leading: Container(
                  width: 48,
                  height: 48,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(color: tileColor(categoryArt(f['code'] as String?)), borderRadius: BorderRadius.circular(14)),
                  child: Illustration(categoryArt(f['code'] as String?), size: 34),
                ),
                title: Text(f['title'] as String? ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                children: [
                  for (final c in (f['children'] as List<dynamic>).cast<Map<String, dynamic>>())
                    ListTile(
                      key: Key('category-${c['code']}'),
                      dense: true,
                      leading: Illustration(categoryArt(c['code'] as String?), size: 30),
                      title: Text(c['title'] as String? ?? ''),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
                          builder: (_) => ProvidersScreen(category: c['code'] as String, title: c['title'] as String? ?? ''))),
                    ),
                ],
              ),
            ),
            ),
        ],
      );
    }
    return Scaffold(appBar: AppBar(title: Text(widget.title ?? t.servicesTitle)), body: body);
  }
}
