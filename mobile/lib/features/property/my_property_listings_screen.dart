import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/property_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../rentals/rental_common.dart';
import 'lease_screens.dart';
import 'property_common.dart';
import 'property_inquiries_screen.dart';
import '../../ui/empty_note.dart';

/// Owner/agent: my property listings with status, submit / withdraw / reconfirm, occupancy and received inquiries (WH-02/03).
class MyPropertyListingsScreen extends StatefulWidget {
  const MyPropertyListingsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyPropertyListingsScreen> createState() => _MyPropertyListingsScreenState();
}

class _MyPropertyListingsScreenState extends State<MyPropertyListingsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).property.myListings(widget.actorId);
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

  Future<void> _run(Future<Object?> Function() op) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await op();
      await _load();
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

  Future<void> _edit([Map<String, dynamic>? l]) async {
    final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => PropertyListingFormScreen(actorId: widget.actorId, listing: l)));
    if (saved == true) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final repo = AppScope.of(context).property;
    final list = _list;
    return Scaffold(
      appBar: AppBar(
        title: Text(t.prMyListings),
        actions: [
          if (AppScope.of(context).config.moduleOn('lease', 'provider', fallback: false))
            IconButton(
              key: const Key('pr-leases'),
              tooltip: t.lsMyLeases,
              icon: const Icon(Icons.description_outlined),
              onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyLeasesScreen(actorId: widget.actorId))),
            ),
          IconButton(
            key: const Key('pr-received'),
            tooltip: t.prReceived,
            icon: const Icon(Icons.inbox_outlined),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => PropertyInquiriesScreen(actorId: widget.actorId, owner: true))),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(key: const Key('pr-new'), icon: const Icon(Icons.add_business_outlined), label: Text(t.prNewListing), onPressed: _edit),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('pr-mine'),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            Text(t.prOwnerIntro),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.prNoListings, icon: Icons.warehouse_outlined),
            for (final l in list ?? const <Map<String, dynamic>>[])
              Card(
                key: Key('pr-m-${l['id']}'),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(l['title'] as String? ?? '', style: Theme.of(context).textTheme.titleSmall),
                    Text('${l['number']} · ${listingStatus(t, l['status'] as String?)} · ${occupancyName(t, l['occupancy'] as String?)}'),
                    Text('${priceLine(t, l)} · ${areaLine(l)}'),
                    if (l['staff_note'] != null) ErrorBanner(message: t.prStaffNote(l['staff_note'] as String)),
                    if (l['status'] == 'published' && l['expires_at'] != null) Text(t.prExpiresOn((l['expires_at'] as String).substring(0, 10))),
                    Wrap(spacing: 8, children: [
                      OutlinedButton(key: Key('pr-edit-${l['id']}'), onPressed: _busy ? null : () => _edit(l), child: Text(t.prEdit)),
                      if (['draft', 'changes_requested', 'withdrawn', 'expired'].contains(l['status']))
                        FilledButton(
                          key: Key('pr-submit-${l['id']}'),
                          onPressed: _busy ? null : () => _run(() => repo.listingAction(widget.actorId, l['id'] as String, 'submit')),
                          child: Text(t.prSubmit),
                        ),
                      if (l['status'] == 'published')
                        FilledButton(
                          key: Key('pr-reconfirm-${l['id']}'),
                          onPressed: _busy ? null : () => _run(() => repo.listingAction(widget.actorId, l['id'] as String, 'reconfirm')),
                          child: Text(t.prReconfirm),
                        ),
                      PopupMenuButton<String>(
                        key: Key('pr-occ-${l['id']}'),
                        tooltip: t.prOccupancy,
                        onSelected: (o) => _run(() => repo.setOccupancy(widget.actorId, l['id'] as String, o)),
                        itemBuilder: (_) => [for (final o in PropertyRepository.occupancies) PopupMenuItem(value: o, child: Text(occupancyName(t, o)))],
                        child: Padding(padding: const EdgeInsets.all(8), child: Text(t.prOccupancy)),
                      ),
                      TextButton(
                        key: Key('pr-inq-${l['id']}'),
                        onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(
                          builder: (_) => PropertyInquiriesScreen(actorId: widget.actorId, owner: true, listingId: l['id'] as String),
                        )),
                        child: Text(t.prInquiriesCount(l['open_inquiries'] as int? ?? 0)),
                      ),
                      if (['draft', 'submitted', 'changes_requested', 'published', 'expired'].contains(l['status']))
                        TextButton(
                          key: Key('pr-withdraw-${l['id']}'),
                          onPressed: _busy ? null : () => _run(() => repo.listingAction(widget.actorId, l['id'] as String, 'withdraw')),
                          child: Text(t.prWithdraw),
                        ),
                    ]),
                  ]),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Create or edit a listing. The exact address is private: only shown to a seeker the owner chooses, or after a
/// confirmed viewing. Unknown costs are left empty (shown as "ask the owner").
class PropertyListingFormScreen extends StatefulWidget {
  const PropertyListingFormScreen({super.key, required this.actorId, this.listing});

  final String actorId;
  final Map<String, dynamic>? listing;

  @override
  State<PropertyListingFormScreen> createState() => _PropertyListingFormScreenState();
}

class _PropertyListingFormScreenState extends State<PropertyListingFormScreen> {
  final _form = GlobalKey<FormState>();
  late final Map<String, String> _v;
  late final Map<String, bool> _b;
  String? _category;
  String? _district;
  String _areaUnit = 'sqft';
  String _period = 'month';
  String _lister = 'owner';
  String? _availableFrom;
  List<Map<String, dynamic>> _types = [];
  List<Map<String, dynamic>> _districts = [];
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,11}(\.\d{1,2})?$');
  static final _num = RegExp(r'^\d{1,7}(\.\d{1,2})?$');
  static final _int = RegExp(r'^\d{1,5}$');

  @override
  void initState() {
    super.initState();
    final l = widget.listing ?? const <String, dynamic>{};
    final p = (l['price'] as Map?)?.cast<String, dynamic>() ?? const <String, dynamic>{};
    String s(Object? x) => x?.toString() ?? '';
    _v = {
      'title': s(l['title']), 'description': s(l['description']), 'town': s(l['town']), 'exact_address': s(l['exact_address']),
      'floor_area': s(l['floor_area']), 'clear_height_m': s(l['clear_height_m']), 'road_width_ft': s(l['road_width_ft']),
      'loading_docks': s(l['loading_docks']), 'power_kva': s(l['power_kva']), 'parking': s(l['parking']), 'fire_safety': s(l['fire_safety']),
      'permitted_uses': s(l['permitted_uses']), 'floor_capacity': s(l['floor_capacity']),
      'rent': s(p['rent']), 'deposit': s(p['deposit']), 'advance': s(p['advance']), 'service_charge': s(p['service_charge']),
      'utilities': s(p['utilities']), 'min_lease_months': s(p['min_lease_months']), 'notice_days': s(p['notice_days']),
    };
    _b = {
      'for_rent': l['for_rent'] as bool? ?? true, 'for_lease': l['for_lease'] as bool? ?? false, 'truck_access': l['truck_access'] as bool? ?? false,
      'three_phase': l['three_phase'] as bool? ?? false, 'water': l['water'] as bool? ?? false, 'security': l['security'] as bool? ?? false,
      'office': l['office'] as bool? ?? false,
    };
    _category = (l['category'] as Map?)?['code'] as String?;
    _district = (l['district'] as Map?)?['code'] as String?;
    _areaUnit = l['area_unit'] as String? ?? 'sqft';
    _period = p['period'] as String? ?? 'month';
    _lister = l['lister'] as String? ?? 'owner';
    _availableFrom = l['available_from'] as String?;
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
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
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _save() async {
    final t = AppLocalizations.of(context);
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    if (_b['for_rent'] != true && _b['for_lease'] != true) {
      setState(() => _error = t.prPurposeRequired);
      return;
    }
    if (_availableFrom == null) {
      setState(() => _error = t.prAvailableFromRequired);
      return;
    }
    if (_period != 'negotiable' && _v['rent']!.trim().isEmpty) {
      setState(() => _error = t.prRentRequired);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    int? optInt(String k) => int.tryParse(_v[k]!.trim());
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.property.saveListing(widget.actorId, widget.listing?['id'] as String?, {
        'category': _category, 'for_rent': _b['for_rent'], 'for_lease': _b['for_lease'], 'lister': _lister, 'title': _v['title']!.trim(),
        'description': _v['description']!.trim(), 'source_locale': locale, 'district': _district, 'town': _v['town']!.trim(),
        'exact_address': opt('exact_address'), 'floor_area': _v['floor_area']!.trim(), 'area_unit': _areaUnit,
        'clear_height_m': opt('clear_height_m'), 'road_width_ft': opt('road_width_ft'), 'truck_access': _b['truck_access'],
        'loading_docks': optInt('loading_docks') ?? 0, 'three_phase': _b['three_phase'], 'power_kva': optInt('power_kva'), 'water': _b['water'],
        'security': _b['security'], 'office': _b['office'], 'parking': optInt('parking') ?? 0, 'fire_safety': opt('fire_safety'),
        'permitted_uses': opt('permitted_uses'), 'floor_capacity': opt('floor_capacity'), 'available_from': _availableFrom,
        'price_period': _period, 'rent': opt('rent'), 'deposit': opt('deposit'), 'advance': opt('advance'), 'service_charge': opt('service_charge'),
        'utilities': opt('utilities'), 'min_lease_months': optInt('min_lease_months'), 'notice_days': optInt('notice_days'),
      });
      nav.pop(true);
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
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    String? check(String? x, {bool required = false, int min = 1, RegExp? re}) {
      final s = (x ?? '').trim();
      if (required && s.length < min) {
        return t.fieldRequired;
      }
      if (s.contains(RegExp('[<>]'))) {
        return t.adNoMarkup;
      }
      if (re != null && s.isNotEmpty && !re.hasMatch(s)) {
        return t.prNumberInvalid;
      }
      return null;
    }

    Widget field(String k, String label, {int max = 120, int lines = 1, bool required = false, int min = 1, RegExp? re}) => TextFormField(
          key: Key('pf-$k'),
          initialValue: _v[k],
          maxLength: max,
          maxLines: lines,
          keyboardType: re != null ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) => check(x, required: required, min: min, re: re),
        );
    Widget flag(String k, String label) => SwitchListTile(key: Key('pf-$k'), contentPadding: EdgeInsets.zero, title: Text(label), value: _b[k]!, onChanged: (v) => setState(() => _b[k] = v));
    return Scaffold(
      appBar: AppBar(title: Text(widget.listing == null ? t.prNewListing : t.prEdit)),
      body: Form(
        key: _form,
        child: ListView(
          key: const Key('pf-form'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            if (widget.listing?['status'] == 'published') Text(t.prEditReview, style: Theme.of(context).textTheme.bodySmall),
            DropdownButtonFormField<String>(
              key: const Key('pf-category'),
              initialValue: _types.any((c) => c['code'] == _category) ? _category : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.prType),
              items: [for (final c in _types) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) => setState(() => _category = v),
              validator: (v) => v == null ? t.fieldRequired : null,
            ),
            flag('for_rent', t.prRent),
            flag('for_lease', t.prLease),
            Wrap(spacing: 8, children: [
              ChoiceChip(key: const Key('pf-owner'), label: Text(t.prOwner), selected: _lister == 'owner', onSelected: (_) => setState(() => _lister = 'owner')),
              ChoiceChip(key: const Key('pf-agent'), label: Text(t.prAgent), selected: _lister == 'agent', onSelected: (_) => setState(() => _lister = 'agent')),
            ]),
            field('title', t.requestTitle, required: true, min: 5),
            field('description', t.prDescription, max: 5000, lines: 4, required: true, min: 20),
            DropdownButtonFormField<String>(
              key: const Key('pf-district'),
              initialValue: _districts.any((d) => d['code'] == _district) ? _district : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            field('town', t.prTown, max: 60, required: true, min: 2),
            field('exact_address', t.prExactAddress, max: 300),
            Text(t.prExactAddressHelp, style: Theme.of(context).textTheme.bodySmall),
            Row(children: [
              Expanded(child: field('floor_area', t.prFloorArea, max: 10, required: true, re: _num)),
              const SizedBox(width: 8),
              DropdownButton<String>(
                key: const Key('pf-unit'),
                value: _areaUnit,
                items: const [DropdownMenuItem(value: 'sqft', child: Text('sqft')), DropdownMenuItem(value: 'sqm', child: Text('sqm'))],
                onChanged: (v) => setState(() => _areaUnit = v ?? 'sqft'),
              ),
            ]),
            field('clear_height_m', t.prClearHeightField, max: 6, re: _num),
            field('road_width_ft', t.prRoadWidthField, max: 6, re: _num),
            flag('truck_access', t.prTruck),
            field('loading_docks', t.prDocks, max: 3, re: _int),
            flag('three_phase', t.prThreePhase),
            field('power_kva', t.prKva, max: 5, re: _int),
            flag('water', t.prWater),
            flag('security', t.prSecurity),
            flag('office', t.prOffice),
            field('parking', t.prParking, max: 4, re: _int),
            field('floor_capacity', t.prFloorCapacityField, max: 120),
            field('fire_safety', t.prFireSafety, max: 300),
            field('permitted_uses', t.prPermittedUses, max: 500, lines: 2),
            ListTile(
              key: const Key('pf-available'),
              contentPadding: EdgeInsets.zero,
              title: Text(t.prAvailableFrom),
              subtitle: Text(_availableFrom ?? '—'),
              trailing: const Icon(Icons.calendar_today),
              onTap: () async {
                final d = await pickDate(context, _availableFrom);
                if (d != null) {
                  setState(() => _availableFrom = d);
                }
              },
            ),
            const Divider(height: 24),
            Text(t.prPrice, style: Theme.of(context).textTheme.titleMedium),
            DropdownButtonFormField<String>(
              key: const Key('pf-period'),
              initialValue: _period,
              decoration: InputDecoration(labelText: t.prPricePeriod),
              items: [
                DropdownMenuItem(value: 'day', child: Text(t.prPerDay)),
                DropdownMenuItem(value: 'month', child: Text(t.prPerMonth)),
                DropdownMenuItem(value: 'year', child: Text(t.prPerYear)),
                DropdownMenuItem(value: 'negotiable', child: Text(t.prNegotiable)),
              ],
              onChanged: (v) => setState(() => _period = v ?? 'month'),
            ),
            field('rent', t.prRentField, max: 14, re: _money),
            field('deposit', t.prDeposit, max: 14, re: _money),
            field('advance', t.prAdvance, max: 14, re: _money),
            field('service_charge', t.prServiceCharge, max: 14, re: _money),
            field('utilities', t.prUtilities, max: 300),
            field('min_lease_months', t.prMinLease, max: 3, re: _int),
            field('notice_days', t.prNoticeField, max: 3, re: _int),
            Text(t.prUnknownCostsOwner, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 16),
            FilledButton(key: const Key('pf-save'), onPressed: _busy ? null : _save, child: Text(t.save)),
          ],
        ),
      ),
    );
  }
}
