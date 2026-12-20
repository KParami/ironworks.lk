import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'property_common.dart';
import '../../ui/empty_note.dart';

/// Saved property searches (IW-097). Tapping one returns its filters to the search screen.
class SavedSearchesScreen extends StatefulWidget {
  const SavedSearchesScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<SavedSearchesScreen> createState() => _SavedSearchesScreenState();
}

class _SavedSearchesScreenState extends State<SavedSearchesScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).property.savedSearches(widget.actorId);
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

  Future<void> _run(Future<void> Function() action) async {
    try {
      await action();
      await _load();
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).property;
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(t.prSavedSearches)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.prSavedHelp),
            if (_error != null) ErrorBanner(message: _error!),
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.prSavedNone, key: const Key('ps-none'), icon: Icons.bookmark_border),
            for (final s in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('ps-${s['id']}'),
                  title: Text(s['name'] as String? ?? ''),
                  subtitle: Text((s['alerts'] as bool? ?? false) ? t.prAlertsOn : t.prAlertsOff),
                  onTap: () => Navigator.of(context).pop(((s['filters'] as Map?) ?? const {}).map((k, v) => MapEntry(k.toString(), v.toString()))),
                  trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                    Switch(
                      key: Key('ps-alerts-${s['id']}'),
                      value: s['alerts'] as bool? ?? false,
                      onChanged: (v) => _run(() async {
                        await repo.updateSearch(widget.actorId, s['id'] as String, alerts: v);
                      }),
                    ),
                    IconButton(
                      key: Key('ps-del-${s['id']}'),
                      tooltip: t.prDeleteSearch,
                      icon: const Icon(Icons.delete_outline),
                      onPressed: () => _run(() => repo.deleteSearch(widget.actorId, s['id'] as String)),
                    ),
                  ]),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Up to four listings side by side (WH-04). Approximate place only.
class PropertyCompareScreen extends StatefulWidget {
  const PropertyCompareScreen({super.key, required this.ids});

  final List<String> ids;

  @override
  State<PropertyCompareScreen> createState() => _PropertyCompareScreenState();
}

class _PropertyCompareScreenState extends State<PropertyCompareScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).property.compare(widget.ids);
      if (mounted) {
        setState(() => _list = l);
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
    final list = _list;
    String yes(Object? b) => b == null ? '—' : (b == true ? t.prYes : t.prNo);
    String money(Object? v) => v == null ? t.prAskOwner : 'LKR ${formatLkr(v as String)}';
    final rows = <(String, String Function(Map<String, dynamic>))>[
      (t.prType, (l) => (l['category'] as Map?)?['title'] as String? ?? ''),
      (t.district, (l) => '${l['town']}, ${(l['district'] as Map?)?['name'] ?? ''}'),
      (t.prPurpose, (l) => purposeLine(t, l)),
      (t.prPrice, (l) => priceLine(t, l)),
      (t.prDeposit, (l) => money((l['price'] as Map?)?['deposit'])),
      (t.prAdvance, (l) => money((l['price'] as Map?)?['advance'])),
      (t.prFloorArea, areaLine),
      (t.prThreePhase, (l) => yes(l['three_phase'])),
      (t.prTruck, (l) => yes(l['truck_access'])),
      (t.prAvailableFrom, (l) => l['available_from'] as String? ?? ''),
      (t.prOwner, (l) => '${(l['owner'] as Map?)?['name'] ?? ''}${(l['owner'] as Map?)?['verification'] != null ? ' ✓' : ''}'),
    ];
    return Scaffold(
      appBar: AppBar(title: Text(t.prCompare)),
      body: _error != null
          ? ErrorBanner(message: _error!)
          : list == null
              ? const Center(child: CircularProgressIndicator())
              : SingleChildScrollView(
                  key: const Key('pc-table'),
                  scrollDirection: Axis.horizontal,
                  child: SingleChildScrollView(
                    child: DataTable(
                      columns: [const DataColumn(label: SizedBox.shrink()), for (final l in list) DataColumn(label: SizedBox(width: 160, child: Text(l['title'] as String? ?? '', maxLines: 2)))],
                      rows: [
                        for (final (label, value) in rows)
                          DataRow(cells: [DataCell(Text(label, style: const TextStyle(fontWeight: FontWeight.w600))), for (final l in list) DataCell(SizedBox(width: 160, child: Text(value(l))))]),
                      ],
                    ),
                  ),
                ),
    );
  }
}
