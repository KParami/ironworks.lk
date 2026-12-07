import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/billing_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// My workers (provider). Workers have no login; no NIC, phone or address is asked for (FR-LAB-01/02).
class LabourWorkersScreen extends StatefulWidget {
  const LabourWorkersScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<LabourWorkersScreen> createState() => _LabourWorkersScreenState();
}

class _LabourWorkersScreenState extends State<LabourWorkersScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).labour.workers(widget.actorId);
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

  Future<void> _edit([Map<String, dynamic>? w]) async {
    final saved = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => LabourWorkerFormScreen(actorId: widget.actorId, worker: w)));
    if (saved == true) {
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(t.labMyWorkers)),
      floatingActionButton: FloatingActionButton.extended(key: const Key('lab-add-worker'), icon: const Icon(Icons.person_add_alt), label: Text(t.labAddWorker), onPressed: _edit),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('lab-workers'),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            Text(t.labWorkersPrivacy),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) Text(t.labNoWorkers),
            for (final w in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('lab-w-${w['id']}'),
                  title: Text(w['name'] as String? ?? ''),
                  subtitle: Text('${((w['skills'] as List?) ?? const []).map((s) => (s as Map)['title'] ?? s['code']).join(', ')}\n'
                      'LKR ${formatLkr(w['day_rate'] as String?)} · ${w['active'] == true ? t.labActive : t.labInactive}'),
                  isThreeLine: true,
                  trailing: const Icon(Icons.edit_outlined),
                  onTap: () => _edit(w),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class LabourWorkerFormScreen extends StatefulWidget {
  const LabourWorkerFormScreen({super.key, required this.actorId, this.worker});

  final String actorId;
  final Map<String, dynamic>? worker;

  @override
  State<LabourWorkerFormScreen> createState() => _LabourWorkerFormScreenState();
}

class _LabourWorkerFormScreenState extends State<LabourWorkerFormScreen> {
  final _form = GlobalKey<FormState>();
  late final Map<String, String> _v;
  late Set<String> _skillCodes;
  String? _district;
  bool _active = true;
  List<Map<String, dynamic>> _skills = [];
  List<Map<String, dynamic>> _districts = [];
  String? _error;
  bool _busy = false;

  static final _money = RegExp(r'^\d{1,9}(\.\d{1,2})?$');
  static final _markup = RegExp('[<>]');

  @override
  void initState() {
    super.initState();
    final w = widget.worker ?? const {};
    _v = {
      'name': w['name'] as String? ?? '', 'experience_years': w['experience_years']?.toString() ?? '', 'day_rate': w['day_rate'] as String? ?? '',
      'overtime_rate': w['overtime_rate'] as String? ?? '', 'notes': w['notes'] as String? ?? '',
    };
    _skillCodes = {for (final s in (w['skills'] as List?) ?? const []) (s as Map)['code'] as String};
    _district = w['district'] as String?;
    _active = w['active'] as bool? ?? true;
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'labour');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _skills = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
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
    if (_skillCodes.isEmpty) {
      setState(() => _error = t.labPickSkill);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    String? opt(String k) => _v[k]!.trim().isEmpty ? null : _v[k]!.trim();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.labour.saveWorker(widget.actorId, widget.worker?['id'] as String?, {
        'name': _v['name']!.trim(), 'skills': _skillCodes.toList(), 'experience_years': int.tryParse(_v['experience_years']!.trim()),
        'district': _district, 'day_rate': _v['day_rate']!.trim(), 'overtime_rate': opt('overtime_rate'), 'notes': opt('notes'), 'active': _active,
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
    String? check(String? x, {bool required = false, int min = 1, RegExp? re, bool years = false}) {
      final s = (x ?? '').trim();
      if (required && s.length < min) {
        return t.fieldRequired;
      }
      if (_markup.hasMatch(s)) {
        return t.adNoMarkup;
      }
      if (years && s.isNotEmpty && ((int.tryParse(s) ?? -1) < 0 || int.parse(s) > 60)) {
        return t.labYearsInvalid;
      }
      if (re != null && s.isNotEmpty && !re.hasMatch(s)) {
        return t.enterPrice;
      }
      return null;
    }

    Widget field(String k, String label, {int max = 80, int lines = 1, bool required = false, int min = 1, RegExp? re, bool years = false}) => TextFormField(
          key: Key('lw-$k'),
          initialValue: _v[k],
          maxLength: max,
          maxLines: lines,
          keyboardType: re != null || years ? const TextInputType.numberWithOptions(decimal: true) : null,
          decoration: InputDecoration(labelText: label),
          onChanged: (x) => _v[k] = x,
          validator: (x) => check(x, required: required, min: min, re: re, years: years),
        );
    return Scaffold(
      appBar: AppBar(title: Text(widget.worker == null ? t.labAddWorker : t.labEditWorker)),
      body: Form(
        key: _form,
        child: ListView(
          key: const Key('lab-worker-form'),
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ErrorBanner(message: _error!),
            Text(t.labWorkersPrivacy, style: Theme.of(context).textTheme.bodySmall),
            field('name', t.labWorkerName, required: true, min: 2),
            Text(t.labSkills, style: Theme.of(context).textTheme.titleSmall),
            Wrap(spacing: 6, children: [
              for (final s in _skills)
                FilterChip(
                  key: Key('lw-skill-${s['code']}'),
                  label: Text(s['title'] as String? ?? ''),
                  selected: _skillCodes.contains(s['code']),
                  onSelected: (on) => setState(() => on ? _skillCodes.add(s['code'] as String) : _skillCodes.remove(s['code'])),
                ),
            ]),
            field('experience_years', t.labExperience, max: 2, years: true),
            DropdownButtonFormField<String>(
              key: const Key('lw-district'),
              initialValue: _districts.any((d) => d['code'] == _district) ? _district : null,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) => setState(() => _district = v),
              validator: (v) => v == null ? t.chooseDistrict : null,
            ),
            field('day_rate', t.labDayRate, max: 12, required: true, re: _money),
            field('overtime_rate', t.labOvertimeRateField, max: 12, re: _money),
            field('notes', t.labWorkerNotes, max: 500, lines: 2),
            SwitchListTile(key: const Key('lw-active'), title: Text(t.labActive), value: _active, onChanged: (v) => setState(() => _active = v)),
            const SizedBox(height: 16),
            FilledButton(key: const Key('lw-save'), onPressed: _busy ? null : _save, child: Text(t.save)),
          ],
        ),
      ),
    );
  }
}
