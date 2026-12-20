import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/employment_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'application_screen.dart';
import 'job_common.dart';
import '../../ui/empty_note.dart';

/// Employer: own vacancies (drafts, published, paused…), publish with the no-fee confirmation, applications.
class MyVacanciesScreen extends StatefulWidget {
  const MyVacanciesScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyVacanciesScreen> createState() => _MyVacanciesScreenState();
}

class _MyVacanciesScreenState extends State<MyVacanciesScreen> {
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
      final l = await AppScope.of(context).employment.myVacancies(widget.actorId);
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

  Future<void> _action(Map<String, dynamic> v, String action) async {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    if (action == 'publish') {
      var confirmed = false;
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => StatefulBuilder(
          builder: (ctx, setLocal) => AlertDialog(
            title: Text(t.jbPublish),
            content: CheckboxListTile(
              key: const Key('jv-nofee'),
              value: confirmed,
              title: Text(t.jbNoFeeConfirm),
              onChanged: (on) => setLocal(() => confirmed = on == true),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.of(ctx).pop(false), child: Text(t.cancel)),
              FilledButton(key: const Key('jv-publish-ok'), onPressed: confirmed ? () => Navigator.of(ctx).pop(true) : null, child: Text(t.jbPublish)),
            ],
          ),
        ),
      );
      if (ok != true) {
        return;
      }
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.employment.vacancyAction(widget.actorId, v['id'] as String, action, noFee: action == 'publish');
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

  Future<void> _open(Widget page) async {
    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page));
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(t.jbMyVacancies)),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('jv-new'),
        icon: const Icon(Icons.add),
        label: Text(t.jbNewVacancy),
        onPressed: () => _open(VacancyFormScreen(actorId: widget.actorId)),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
          children: [
            const NoFeeBanner(),
            if (_error != null) ErrorBanner(message: _error!),
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.jbNone, icon: Icons.work_outline),
            for (final v in list ?? const <Map<String, dynamic>>[])
              Card(
                key: Key('jv-${v['id']}'),
                child: Padding(
                  padding: const EdgeInsets.all(12),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(v['title'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium),
                    Text('${v['number']} · ${vacancyStatus(t, v['status'] as String?)} · ${payLine(t, v)}', key: Key('jv-status-${v['id']}')),
                    if (v['staff_note'] != null) ErrorBanner(message: t.jbStaffPaused(v['staff_note'] as String)),
                    if (v['applications'] is Map)
                      Text(t.jbApplicationsCount(((v['applications'] as Map).values).fold<int>(0, (s, n) => s + ((n as num?)?.toInt() ?? 0)))),
                    Wrap(spacing: 8, children: [
                      if (v['status'] == 'draft') FilledButton(key: Key('jv-publish-${v['id']}'), onPressed: _busy ? null : () => _action(v, 'publish'), child: Text(t.jbPublish)),
                      if (v['status'] == 'published') OutlinedButton(key: Key('jv-pause-${v['id']}'), onPressed: _busy ? null : () => _action(v, 'pause'), child: Text(t.jbPause)),
                      if (v['status'] == 'paused' && v['staff_note'] == null)
                        OutlinedButton(key: Key('jv-resume-${v['id']}'), onPressed: _busy ? null : () => _action(v, 'resume'), child: Text(t.jbResume)),
                      if (!['closed', 'expired'].contains(v['status']) && v['staff_note'] == null)
                        TextButton(key: Key('jv-edit-${v['id']}'), onPressed: () => _open(VacancyFormScreen(actorId: widget.actorId, vacancy: v)), child: Text(t.jbEditVacancy)),
                      if (v['status'] != 'draft')
                        TextButton(
                          key: Key('jv-apps-${v['id']}'),
                          onPressed: () => _open(VacancyApplicationsScreen(actorId: widget.actorId, vacancy: v)),
                          child: Text(t.jbApplications),
                        ),
                      if (v['status'] == 'published' || v['status'] == 'paused')
                        TextButton(key: Key('jv-close-${v['id']}'), onPressed: _busy ? null : () => _action(v, 'close'), child: Text(t.jbClose)),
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

/// Create or edit a vacancy. Pay is required unless negotiable; the exact workplace is never asked for.
class VacancyFormScreen extends StatefulWidget {
  const VacancyFormScreen({super.key, required this.actorId, this.vacancy});

  final String actorId;
  final Map<String, dynamic>? vacancy;

  @override
  State<VacancyFormScreen> createState() => _VacancyFormScreenState();
}

class _VacancyFormScreenState extends State<VacancyFormScreen> {
  static const _fields = ['title', 'duties', 'town', 'pay_min', 'pay_max', 'openings', 'requirements', 'safety', 'benefits'];
  final Map<String, TextEditingController> _c = {for (final f in _fields) f: TextEditingController()};
  List<Map<String, dynamic>> _skillList = [];
  List<Map<String, dynamic>> _districtList = [];
  final Set<String> _skills = {};
  String? _district;
  String _type = 'full_time';
  String _shift = 'day';
  String _work = 'on_site';
  String _basis = 'month';
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final v = widget.vacancy;
    if (v != null) {
      _c['title']!.text = v['title'] as String? ?? '';
      _c['duties']!.text = v['duties'] as String? ?? '';
      _c['town']!.text = v['town'] as String? ?? '';
      _c['pay_min']!.text = (v['pay'] as Map?)?['min'] as String? ?? '';
      _c['pay_max']!.text = (v['pay'] as Map?)?['max'] as String? ?? '';
      _c['openings']!.text = v['openings']?.toString() ?? '';
      for (final f in ['requirements', 'safety', 'benefits']) {
        _c[f]!.text = v[f] as String? ?? '';
      }
      _skills.addAll(((v['skills'] as List?) ?? const []).map((s) => (s as Map)['code'] as String));
      _district = (v['district'] as Map?)?['code'] as String?;
      _type = v['employment_type'] as String? ?? _type;
      _shift = v['shift'] as String? ?? _shift;
      _work = v['work_type'] as String? ?? _work;
      _basis = (v['pay'] as Map?)?['basis'] as String? ?? _basis;
    }
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadLists());
  }

  @override
  void dispose() {
    for (final c in _c.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _loadLists() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'labour');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _skillList = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districtList = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = errorText(context, e));
      }
    }
  }

  String? _opt(String f) => _c[f]!.text.trim().isEmpty ? null : _c[f]!.text.trim();

  Future<void> _save() async {
    final t = AppLocalizations.of(context);
    if ((_opt('title')?.length ?? 0) < 5 || (_opt('duties')?.length ?? 0) < 20 || _district == null || _opt('town') == null) {
      setState(() => _error = t.fieldRequired);
      return;
    }
    if (_basis != 'negotiable' && _opt('pay_min') == null) {
      setState(() => _error = t.jbPayRequired);
      return;
    }
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await state.employment.saveVacancy(widget.actorId, widget.vacancy?['id'] as String?, {
        'title': _opt('title'), 'duties': _opt('duties'), 'source_locale': locale, 'skills': _skills.toList(),
        'district': _district, 'town': _opt('town'), 'work_type': _work, 'shift': _shift, 'employment_type': _type, 'pay_basis': _basis,
        'pay_min': _basis == 'negotiable' ? null : _opt('pay_min'), 'pay_max': _basis == 'negotiable' ? null : _opt('pay_max'),
        'openings': int.tryParse(_c['openings']!.text.trim()), 'requirements': _opt('requirements'), 'safety': _opt('safety'), 'benefits': _opt('benefits'),
      });
      nav.pop();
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

  Widget _text(String f, String label, {int lines = 1, int max = 120, TextInputType? keyboard}) => TextField(
        key: Key('jf-$f'),
        controller: _c[f],
        maxLines: lines,
        maxLength: max,
        keyboardType: keyboard,
        decoration: InputDecoration(labelText: label),
      );

  Widget _choice(String prefix, String value, List<String> options, String Function(String) label, void Function(String) onPick) => Wrap(spacing: 8, children: [
        for (final o in options) ChoiceChip(key: Key('jf-$prefix-$o'), label: Text(label(o)), selected: value == o, onSelected: (_) => setState(() => onPick(o))),
      ]);

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    const money = TextInputType.numberWithOptions(decimal: true);
    return Scaffold(
      appBar: AppBar(title: Text(widget.vacancy == null ? t.jbNewVacancy : t.jbEditVacancy)),
      body: ListView(
        key: const Key('jf-page'),
        padding: const EdgeInsets.all(16),
        children: [
          const NoFeeBanner(),
          _text('title', t.jbTitle),
          _text('duties', t.jbDuties, lines: 5, max: 5000),
          Text(t.jbSkill, style: Theme.of(context).textTheme.titleSmall),
          Wrap(spacing: 8, children: [
            for (final s in _skillList)
              FilterChip(
                key: Key('jf-skill-${s['code']}'),
                label: Text(s['title'] as String? ?? ''),
                selected: _skills.contains(s['code']),
                onSelected: (on) => setState(() {
                  if (on) {
                    _skills.add(s['code'] as String);
                  } else {
                    _skills.remove(s['code']);
                  }
                }),
              ),
          ]),
          DropdownButtonFormField<String>(
            key: const Key('jf-district'),
            initialValue: _district,
            isExpanded: true,
            decoration: InputDecoration(labelText: t.district),
            items: [for (final d in _districtList) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
            onChanged: (v) => setState(() => _district = v),
          ),
          _text('town', t.jbTown, max: 60),
          Text(t.jbType, style: Theme.of(context).textTheme.titleSmall),
          _choice('type', _type, EmploymentRepository.employmentTypes, (o) => jobTypeName(t, o), (o) => _type = o),
          Text(t.jbShift, style: Theme.of(context).textTheme.titleSmall),
          _choice('shift', _shift, EmploymentRepository.shifts, (o) => shiftName(t, o), (o) => _shift = o),
          Text(t.jbWorkType, style: Theme.of(context).textTheme.titleSmall),
          _choice('work', _work, EmploymentRepository.workTypes, (o) => workTypeName(t, o), (o) => _work = o),
          Text(t.jbPayBasis, style: Theme.of(context).textTheme.titleSmall),
          _choice('basis', _basis, EmploymentRepository.payBases, (o) => payBasisName(t, o), (o) => _basis = o),
          if (_basis != 'negotiable') ...[
            _text('pay_min', t.jbPayMin, max: 12, keyboard: money),
            _text('pay_max', t.jbPayMax, max: 12, keyboard: money),
          ],
          _text('openings', t.jbOpenings, max: 3, keyboard: TextInputType.number),
          _text('requirements', t.jbRequirements, lines: 3, max: 2000),
          _text('safety', t.jbSafety, lines: 3, max: 1000),
          _text('benefits', t.jbBenefits, lines: 3, max: 1000),
          if (_error != null) ErrorBanner(message: _error!),
          FilledButton(key: const Key('jf-save'), onPressed: _busy ? null : _save, child: Text(t.save)),
        ],
      ),
    );
  }
}

/// Applications to one vacancy (only what each worker chose to share).
class VacancyApplicationsScreen extends StatefulWidget {
  const VacancyApplicationsScreen({super.key, required this.actorId, required this.vacancy});

  final String actorId;
  final Map<String, dynamic> vacancy;

  @override
  State<VacancyApplicationsScreen> createState() => _VacancyApplicationsScreenState();
}

class _VacancyApplicationsScreenState extends State<VacancyApplicationsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).employment.applicationsFor(widget.actorId, widget.vacancy['id'] as String);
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
    final list = _list;
    return Scaffold(
      appBar: AppBar(title: Text(widget.vacancy['title'] as String? ?? t.jbApplications)),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) Text(t.jbNoApplications),
            for (final a in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('jva-${a['id']}'),
                  title: Text('${a['applicant'] ?? ''} · ${(a['shared'] as Map?)?['headline'] ?? ''}'),
                  subtitle: Text(applicationStatus(t, a['status'] as String?)),
                  onTap: () async {
                    await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => ApplicationScreen(actorId: widget.actorId, applicationId: a['id'] as String)));
                    await _load();
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }
}
