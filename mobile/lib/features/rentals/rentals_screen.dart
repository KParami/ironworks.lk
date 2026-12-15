import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/photos.dart';
import 'rental_item_screen.dart';

/// Browse equipment for rent (IW-091m): category, district and a search word. Public fields only.
class RentalsScreen extends StatefulWidget {
  const RentalsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<RentalsScreen> createState() => _RentalsScreenState();
}

class _RentalsScreenState extends State<RentalsScreen> {
  List<Map<String, dynamic>>? _items;
  List<Map<String, dynamic>> _cats = [];
  List<Map<String, dynamic>> _districts = [];
  String? _cat;
  String? _district;
  String _q = '';
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _init());
  }

  Future<void> _init() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'rental');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _cats = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (_) {
      // Filters are optional; the list still loads.
    }
    await _load();
  }

  Future<void> _load() async {
    try {
      final list = await AppScope.of(context).rentals.search(category: _cat, district: _district, q: _q.trim());
      if (mounted) {
        setState(() {
          _items = list;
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
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: Text(t.rentEquipment)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('rentals-list'),
          padding: const EdgeInsets.all(16),
          children: [
            TextField(
              key: const Key('rent-q'),
              decoration: InputDecoration(labelText: t.searchWord, prefixIcon: const Icon(Icons.search)),
              onChanged: (v) => _q = v,
              onSubmitted: (_) => _load(),
            ),
            DropdownButtonFormField<String?>(
              key: const Key('rent-cat'),
              initialValue: _cat,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.category),
              items: [DropdownMenuItem<String?>(value: null, child: Text(t.all)), for (final c in _cats) DropdownMenuItem<String?>(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) {
                setState(() => _cat = v);
                _load();
              },
            ),
            DropdownButtonFormField<String?>(
              key: const Key('rent-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [DropdownMenuItem<String?>(value: null, child: Text(t.all)), for (final d in _districts) DropdownMenuItem<String?>(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) {
                setState(() => _district = v);
                _load();
              },
            ),
            const SizedBox(height: 12),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (items == null && _error == null) Center(child: Semantics(label: t.loading, child: const CircularProgressIndicator())),
            if (items != null && items.isEmpty) Padding(padding: const EdgeInsets.all(8), child: Text(t.rentNothingFound)),
            for (final i in items ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('rent-item-${i['id']}'),
                  leading: SamplePhoto(samplePhotoFor('rental', (items ?? const []).indexOf(i), (i['category'] as Map?)?['code'] as String?)),
                  title: Text(i['title'] as String? ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text([
                    (i['provider'] as Map?)?['name'] as String? ?? '',
                    ((i['district'] as Map?)?['name'] as String?) ?? '',
                    t.perDay(formatLkr((i['rates'] as Map?)?['day'] as String?)),
                  ].where((s) => s.isNotEmpty).join(' · ')),
                  trailing: (i['provider'] as Map?)?['verification'] != null ? Icon(Icons.verified, semanticLabel: t.verifiedLabel) : null,
                  onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => RentalItemScreen(actorId: widget.actorId, itemId: i['id'] as String))),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
