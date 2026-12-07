import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/providers_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'price_text.dart';

/// The provider's own public profile (IW-030): details, services with price basis, districts, and why it is not shown
/// yet. Nothing here is a phone number or address: customers contact providers through IRONWORKS.LK.
class MyProviderProfileScreen extends StatefulWidget {
  const MyProviderProfileScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyProviderProfileScreen> createState() => _MyProviderProfileScreenState();
}

class _MyProviderProfileScreenState extends State<MyProviderProfileScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _bio = TextEditingController();
  final _years = TextEditingController();
  final _team = TextEditingController();
  String? _base;
  bool _published = false;
  List<Map<String, dynamic>> _services = [];
  Set<String> _districts = {};
  List<String> _missingCodes = [];
  String? _hiddenReason;
  bool _hasProfile = false;
  bool _loaded = false;
  bool _busy = false;
  String? _error;
  List<Map<String, dynamic>> _allDistricts = [];
  List<Map<String, dynamic>> _families = [];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final c in [_name, _bio, _years, _team]) {
      c.dispose();
    }
    super.dispose();
  }

  void _apply(Map<String, dynamic> r) {
    final p = r['profile'] as Map<String, dynamic>?;
    _hasProfile = p != null;
    if (p != null) {
      _name.text = p['public_name'] as String? ?? '';
      _bio.text = p['bio'] as String? ?? '';
      _years.text = p['years_experience']?.toString() ?? '';
      _team.text = p['team_size']?.toString() ?? '';
      _base = p['base_district'] as String?;
      _published = p['published'] == true;
      _hiddenReason = p['hidden_reason'] as String?;
    }
    _services = (r['services'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>().map((s) => Map<String, dynamic>.of(s)).toList();
    _districts = (r['districts'] as List<dynamic>? ?? const []).cast<String>().toSet();
    _missingCodes = (r['missing'] as List<dynamic>? ?? const []).cast<String>();
  }

  Future<void> _load() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final r = await state.providers.mine(widget.actorId);
      final geo = await state.providers.districts();
      final fams = await state.catalog.categories(locale, module: 'service_request');
      if (!mounted) {
        return;
      }
      setState(() {
        _apply(r);
        _allDistricts = [for (final p in geo) ...(p['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        _families = fams;
        _loaded = true;
        _error = null;
      });
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  Future<void> _run(Future<Map<String, dynamic>> Function() action) async {
    final t = AppLocalizations.of(context);
    final messenger = ScaffoldMessenger.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final r = await action();
      if (mounted) {
        setState(() => _apply(r));
        messenger.showSnackBar(SnackBar(content: Text(t.saved)));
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

  Future<void> _saveDetails() async {
    if (!(_form.currentState?.validate() ?? false)) {
      return;
    }
    final repo = AppScope.of(context).providers;
    final locale = Localizations.localeOf(context).languageCode;
    await _run(() => repo.saveProfile(widget.actorId, {
          'public_name': _name.text.trim(),
          'bio': _bio.text.trim().isEmpty ? null : _bio.text.trim(),
          'bio_locale': locale,
          'years_experience': int.tryParse(_years.text.trim()),
          'team_size': int.tryParse(_team.text.trim()),
          'base_district': _base,
          'published': _published,
        }));
  }

  Future<void> _saveServices(List<Map<String, dynamic>> list) async {
    final repo = AppScope.of(context).providers;
    await _run(() => repo.saveServices(widget.actorId, [
          for (final s in list)
            {'category': s['category'], 'price_basis': s['price_basis'], 'price_amount': s['price_amount'], 'unit': s['unit'], 'note': s['note']},
        ]));
  }

  Future<void> _addService() async {
    final added = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _ServiceSheet(families: _families, taken: _services.map((s) => s['category'] as String).toSet()),
    );
    if (added != null && mounted) {
      await _saveServices([..._services, added]);
    }
  }

  String _districtName(String code, String locale) {
    final d = _allDistricts.where((x) => x['code'] == code).firstOrNull;
    final names = d?['name'] as Map<String, dynamic>?;
    return names?[locale] as String? ?? names?['en'] as String? ?? code;
  }

  String _missingText(AppLocalizations t, String code) => switch (code) {
        'profile' => t.missingProfile,
        'not_published' => t.missingNotPublished,
        'no_services' => t.missingNoServices,
        'no_areas' => t.missingNoAreas,
        'role_not_active' => t.missingRoleNotActive,
        'suspended' => t.missingSuspended,
        'hidden_by_staff' => t.missingHidden,
        _ => code,
      };

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    if (!_loaded) {
      return Scaffold(
        appBar: AppBar(title: Text(t.myPublicProfile)),
        body: _error == null
            ? const Center(child: CircularProgressIndicator())
            : ListView(padding: const EdgeInsets.all(16), children: [ErrorBanner(message: _error!), OutlinedButton(onPressed: _load, child: Text(t.retry))]),
      );
    }
    final sortedDistricts = [..._allDistricts]..sort((a, b) => _districtName(a['code'] as String, locale).compareTo(_districtName(b['code'] as String, locale)));
    return Scaffold(
      appBar: AppBar(title: Text(t.myPublicProfile)),
      body: SingleChildScrollView(
        key: const Key('my-provider-profile'),
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            Card(
              key: const Key('profile-status'),
              color: _missingCodes.isEmpty ? Theme.of(context).colorScheme.primaryContainer : Theme.of(context).colorScheme.secondaryContainer,
              child: ListTile(
                title: Text(_missingCodes.isEmpty ? t.profileListed : t.profileNotListed),
                subtitle: _missingCodes.isEmpty
                    ? null
                    : Text([for (final m in _missingCodes) '• ${_missingText(t, m)}', if (_hiddenReason != null) _hiddenReason!].join('\n')),
              ),
            ),
            Text(t.profileDetails, style: Theme.of(context).textTheme.titleMedium),
            Form(
              key: _form,
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                TextFormField(
                  key: const Key('pp-name'),
                  controller: _name,
                  maxLength: 80,
                  decoration: InputDecoration(labelText: t.publicName, helperText: t.publicNameHelp),
                  validator: (v) => (v ?? '').trim().length < 2 ? t.publicNameRequired : ((v ?? '').contains(RegExp('[<>]')) ? t.adNoMarkup : null),
                ),
                TextFormField(
                  key: const Key('pp-bio'),
                  controller: _bio,
                  maxLength: 1000,
                  maxLines: 4,
                  decoration: InputDecoration(labelText: t.aboutYourWork),
                  validator: (v) => (v ?? '').contains(RegExp('[<>]')) ? t.adNoMarkup : null,
                ),
                Row(children: [
                  Expanded(
                    child: TextFormField(key: const Key('pp-years'), controller: _years, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: t.yearsLabel)),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: TextFormField(key: const Key('pp-team'), controller: _team, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: t.teamLabel)),
                  ),
                ]),
                DropdownButtonFormField<String>(
                  key: const Key('pp-base'),
                  initialValue: _base,
                  decoration: InputDecoration(labelText: t.baseDistrict),
                  items: [for (final d in sortedDistricts) DropdownMenuItem(value: d['code'] as String, child: Text(_districtName(d['code'] as String, locale)))],
                  onChanged: (v) => setState(() => _base = v),
                ),
                SwitchListTile(
                  key: const Key('pp-published'),
                  contentPadding: EdgeInsets.zero,
                  title: Text(t.showInDirectory),
                  value: _published,
                  onChanged: (v) => setState(() => _published = v),
                ),
                FilledButton(key: const Key('pp-save'), onPressed: _busy ? null : _saveDetails, child: Text(t.saveDetails)),
              ]),
            ),
            const Divider(height: 32),
            Text(t.servicesOffered, style: Theme.of(context).textTheme.titleMedium),
            if (_services.isEmpty) Text(t.noServicesYet),
            for (final s in _services)
              ListTile(
                key: Key('pp-service-${s['category']}'),
                contentPadding: EdgeInsets.zero,
                title: Text(s['title'] as String? ?? s['category'] as String),
                subtitle: Text(priceText(t, s)),
                trailing: IconButton(
                  key: Key('pp-remove-${s['category']}'),
                  tooltip: t.remove,
                  icon: const Icon(Icons.delete_outline),
                  onPressed: _busy ? null : () => _saveServices(_services.where((x) => x['category'] != s['category']).toList()),
                ),
              ),
            OutlinedButton.icon(
              key: const Key('pp-add-service'),
              icon: const Icon(Icons.add),
              label: Text(t.addService),
              onPressed: _busy || !_hasProfile ? null : _addService,
            ),
            if (!_hasProfile) Text(t.saveDetailsFirst, style: Theme.of(context).textTheme.bodySmall),
            const Divider(height: 32),
            Text(t.districtsServed, style: Theme.of(context).textTheme.titleMedium),
            Wrap(spacing: 6, runSpacing: 6, children: [
              for (final d in sortedDistricts)
                FilterChip(
                  key: Key('pp-district-${d['code']}'),
                  label: Text(_districtName(d['code'] as String, locale)),
                  selected: _districts.contains(d['code']),
                  onSelected: (on) => setState(() => on ? _districts.add(d['code'] as String) : _districts.remove(d['code'])),
                ),
            ]),
            const SizedBox(height: 8),
            FilledButton(
              key: const Key('pp-save-areas'),
              onPressed: _busy || !_hasProfile ? null : () => _run(() => AppScope.of(context).providers.saveAreas(widget.actorId, _districts.toList()..sort())),
              child: Text(t.saveDistricts),
            ),
          ],
        ),
      ),
    );
  }
}

/// Choose a service, then how it is priced.
class _ServiceSheet extends StatefulWidget {
  const _ServiceSheet({required this.families, required this.taken});

  final List<Map<String, dynamic>> families;
  final Set<String> taken;

  @override
  State<_ServiceSheet> createState() => _ServiceSheetState();
}

class _ServiceSheetState extends State<_ServiceSheet> {
  String? _category;
  String? _title;
  String _basis = 'quote_only';
  final _amount = TextEditingController();
  final _unit = TextEditingController();
  String? _error;

  @override
  void dispose() {
    _amount.dispose();
    _unit.dispose();
    super.dispose();
  }

  void _done() {
    final t = AppLocalizations.of(context);
    final amount = _amount.text.trim().replaceAll(',', '');
    if (_category == null) {
      setState(() => _error = t.chooseService);
      return;
    }
    if (_basis != 'quote_only' && !RegExp(r'^\d{1,9}(\.\d{1,2})?$').hasMatch(amount)) {
      setState(() => _error = t.enterPrice);
      return;
    }
    if (_basis == 'per_unit' && _unit.text.trim().isEmpty) {
      setState(() => _error = t.enterUnit);
      return;
    }
    Navigator.of(context).pop({
      'category': _category,
      'title': _title,
      'price_basis': _basis,
      'price_amount': _basis == 'quote_only' ? null : amount,
      'unit': _basis == 'per_unit' ? _unit.text.trim() : null,
      'note': null,
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Padding(
      padding: EdgeInsets.only(left: 16, right: 16, top: 16, bottom: MediaQuery.of(context).viewInsets.bottom + 16),
      child: SingleChildScrollView(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(t.addService, style: Theme.of(context).textTheme.titleLarge),
            if (_error != null) ErrorBanner(message: _error!),
            DropdownButtonFormField<String>(
              key: const Key('svc-category'),
              isExpanded: true,
              decoration: InputDecoration(labelText: t.chooseService),
              items: [
                for (final f in widget.families)
                  for (final c in (f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>())
                    if (!widget.taken.contains(c['code']))
                      DropdownMenuItem(value: c['code'] as String, child: Text('${f['title']} › ${c['title']}', overflow: TextOverflow.ellipsis)),
              ],
              onChanged: (v) => setState(() {
                _category = v;
                for (final f in widget.families) {
                  for (final c in (f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()) {
                    if (c['code'] == v) {
                      _title = c['title'] as String?;
                    }
                  }
                }
              }),
            ),
            DropdownButtonFormField<String>(
              key: const Key('svc-basis'),
              initialValue: _basis,
              decoration: InputDecoration(labelText: t.priceBasis),
              items: [for (final b in ProvidersRepository.priceBases) DropdownMenuItem(value: b, child: Text(priceBasisName(t, b)))],
              onChanged: (v) => setState(() => _basis = v ?? 'quote_only'),
            ),
            if (_basis != 'quote_only')
              TextField(key: const Key('svc-amount'), controller: _amount, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: InputDecoration(labelText: t.priceLkr)),
            if (_basis == 'per_unit') TextField(key: const Key('svc-unit'), controller: _unit, maxLength: 30, decoration: InputDecoration(labelText: t.unitLabel)),
            const SizedBox(height: 12),
            FilledButton(key: const Key('svc-done'), onPressed: _done, child: Text(t.addService)),
          ],
        ),
      ),
    );
  }
}
