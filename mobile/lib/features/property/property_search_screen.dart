import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'lease_screens.dart';
import 'property_common.dart';
import 'property_detail_screen.dart';
import 'property_inquiries_screen.dart';

/// Find warehouses, factories and yards to rent or lease (WH-04). Approximate location only.
class PropertySearchScreen extends StatefulWidget {
  const PropertySearchScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<PropertySearchScreen> createState() => _PropertySearchScreenState();
}

class _PropertySearchScreenState extends State<PropertySearchScreen> {
  List<Map<String, dynamic>>? _list;
  List<Map<String, dynamic>> _types = [];
  List<Map<String, dynamic>> _districts = [];
  String _district = '';
  String _purpose = '';
  String _type = '';
  bool _threePhase = false;
  bool _truck = false;
  bool _favoritesOnly = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      await _loadLists();
      await _load();
    });
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'property');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _types = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (_) {
      // Filters stay empty; the list still loads.
    }
  }

  Future<void> _load() async {
    final repo = AppScope.of(context).property;
    try {
      final l = _favoritesOnly
          ? await repo.favorites(widget.actorId)
          : await repo.search({
              'district': _district, 'purpose': _purpose, 'category': _type, 'three_phase': _threePhase ? '1' : '', 'truck_access': _truck ? '1' : '',
            });
      if (mounted) {
        setState(() {
          _list = l;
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
    final list = _list;
    return Scaffold(
      appBar: AppBar(
        title: Text(t.prFind),
        actions: [
          if (AppScope.of(context).config.moduleOn('lease', 'customer', fallback: false))
            IconButton(
              key: const Key('pr-my-leases'),
              tooltip: t.lsMyLeases,
              icon: const Icon(Icons.description_outlined),
              onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyLeasesScreen(actorId: widget.actorId))),
            ),
          IconButton(
            key: const Key('pr-my-inquiries'),
            tooltip: t.prMyInquiries,
            icon: const Icon(Icons.forum_outlined),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => PropertyInquiriesScreen(actorId: widget.actorId, owner: false))),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('pr-search'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.prIntro),
            DropdownButtonFormField<String>(
              key: const Key('pr-f-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [DropdownMenuItem(value: '', child: Text(t.prAny)), for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) {
                setState(() => _district = v ?? '');
                _load();
              },
            ),
            DropdownButtonFormField<String>(
              key: const Key('pr-f-type'),
              initialValue: _type,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.prType),
              items: [DropdownMenuItem(value: '', child: Text(t.prAny)), for (final c in _types) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) {
                setState(() => _type = v ?? '');
                _load();
              },
            ),
            Wrap(spacing: 8, children: [
              for (final p in const ['', 'rent', 'lease'])
                ChoiceChip(
                  key: Key('pr-f-purpose-$p'),
                  label: Text(p == '' ? t.prAny : (p == 'rent' ? t.prRent : t.prLease)),
                  selected: _purpose == p,
                  onSelected: (_) {
                    setState(() => _purpose = p);
                    _load();
                  },
                ),
              FilterChip(key: const Key('pr-f-3ph'), label: Text(t.prThreePhase), selected: _threePhase, onSelected: (v) {
                setState(() => _threePhase = v);
                _load();
              }),
              FilterChip(key: const Key('pr-f-truck'), label: Text(t.prTruck), selected: _truck, onSelected: (v) {
                setState(() => _truck = v);
                _load();
              }),
              FilterChip(key: const Key('pr-f-fav'), avatar: const Icon(Icons.favorite_border, size: 18), label: Text(t.prFavorites), selected: _favoritesOnly, onSelected: (v) {
                setState(() => _favoritesOnly = v);
                _load();
              }),
            ]),
            const SizedBox(height: 8),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) Text(t.prNone),
            for (final l in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('pr-l-${l['id']}'),
                  title: Text(l['title'] as String? ?? ''),
                  subtitle: Text('${(l['category'] as Map?)?['title'] ?? ''} · ${purposeLine(t, l)}\n'
                      '${l['town']}, ${(l['district'] as Map?)?['name'] ?? ''} · ${areaLine(l)} · ${priceLine(t, l)}'),
                  isThreeLine: true,
                  trailing: (l['owner'] as Map?)?['verification'] != null ? Tooltip(message: t.prVerified, child: const Icon(Icons.verified_outlined)) : null,
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => PropertyDetailScreen(actorId: widget.actorId, listingId: l['id'] as String)));
                    if (_favoritesOnly) {
                      await _load();
                    }
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}
