import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/employment_repository.dart';
import '../../core/idempotency.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import '../../ui/photos.dart';
import '../rentals/rental_common.dart';
import 'application_screen.dart';
import 'job_common.dart';
import 'worker_profile_screen.dart';
import '../safety/safety_menu.dart';
import '../../ui/empty_note.dart';

/// Vacancy board for workers (WORK5-01): verified employers only, district/town only, applying is free.
class JobSearchScreen extends StatefulWidget {
  const JobSearchScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<JobSearchScreen> createState() => _JobSearchScreenState();
}

class _JobSearchScreenState extends State<JobSearchScreen> {
  List<Map<String, dynamic>>? _list;
  List<Map<String, dynamic>> _skills = [];
  List<Map<String, dynamic>> _districts = [];
  String _district = '';
  String _skill = '';
  String _type = '';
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
      final cats = await state.catalog.categories(locale, module: 'labour');
      final geo = await state.providers.districts();
      if (mounted) {
        setState(() {
          _skills = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
          _districts = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        });
      }
    } catch (_) {
      // Filters stay empty; the list still loads.
    }
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).employment.search({'district': _district, 'skill': _skill, 'employment_type': _type});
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
        title: Text(t.jbFindJobs),
        actions: [
          IconButton(
            key: const Key('jb-my-profile'),
            tooltip: t.jbMyProfile,
            icon: const Icon(Icons.badge_outlined),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => WorkerProfileScreen(actorId: widget.actorId))),
          ),
          IconButton(
            key: const Key('jb-my-applications'),
            tooltip: t.jbMyApplications,
            icon: const Icon(Icons.assignment_outlined),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MyApplicationsScreen(actorId: widget.actorId))),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          key: const Key('jb-search'),
          padding: const EdgeInsets.all(16),
          children: [
            Text(t.jbIntro),
            DropdownButtonFormField<String>(
              key: const Key('jb-f-district'),
              initialValue: _district,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.district),
              items: [DropdownMenuItem(value: '', child: Text(t.jbAny)), for (final d in _districts) DropdownMenuItem(value: d['code'] as String, child: Text(dName(d)))],
              onChanged: (v) {
                setState(() => _district = v ?? '');
                _load();
              },
            ),
            DropdownButtonFormField<String>(
              key: const Key('jb-f-skill'),
              initialValue: _skill,
              isExpanded: true,
              decoration: InputDecoration(labelText: t.jbSkill),
              items: [DropdownMenuItem(value: '', child: Text(t.jbAny)), for (final c in _skills) DropdownMenuItem(value: c['code'] as String, child: Text(c['title'] as String? ?? ''))],
              onChanged: (v) {
                setState(() => _skill = v ?? '');
                _load();
              },
            ),
            Wrap(spacing: 8, children: [
              for (final ty in ['', ...EmploymentRepository.employmentTypes])
                ChoiceChip(
                  key: Key('jb-f-type-$ty'),
                  label: Text(ty == '' ? t.jbAny : jobTypeName(t, ty)),
                  selected: _type == ty,
                  onSelected: (_) {
                    setState(() => _type = ty);
                    _load();
                  },
                ),
            ]),
            const SizedBox(height: 8),
            if (_error != null) ...[ErrorBanner(message: _error!), TextButton(onPressed: _load, child: Text(t.retry))],
            if (list == null && _error == null) const Center(child: CircularProgressIndicator()),
            if (list != null && list.isEmpty) EmptyNote(t.jbNone, icon: Icons.work_outline),
            for (final v in list ?? const <Map<String, dynamic>>[])
              Card(
                child: ListTile(
                  key: Key('jb-v-${v['id']}'),
                  leading: SamplePhoto(samplePhotoFor('job', (list ?? const []).indexOf(v))),
                  title: Text(v['title'] as String? ?? '', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text('${(v['employer'] as Map?)?['name'] ?? ''} · ${v['town']}, ${(v['district'] as Map?)?['name'] ?? ''}\n'
                      '${jobTypeName(t, v['employment_type'] as String?)} · ${payLine(t, v)}'),
                  isThreeLine: true,
                  trailing: (v['employer'] as Map?)?['verification'] != null ? Tooltip(message: t.jbVerified, child: const Icon(Icons.verified_outlined)) : null,
                  onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => VacancyScreen(actorId: widget.actorId, vacancyId: v['id'] as String))),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// One vacancy with duties, pay, safety and the apply form (worker chooses what to share).
class VacancyScreen extends StatefulWidget {
  const VacancyScreen({super.key, required this.actorId, required this.vacancyId});

  final String actorId;
  final String vacancyId;

  @override
  State<VacancyScreen> createState() => _VacancyScreenState();
}

class _VacancyScreenState extends State<VacancyScreen> {
  Map<String, dynamic>? _v;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final v = await AppScope.of(context).employment.vacancy(widget.vacancyId);
      if (mounted) {
        setState(() {
          _v = v;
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
    final v = _v;
    return Scaffold(
      appBar: AppBar(title: Text(v?['number'] as String? ?? t.jbFindJobs), actions: [
        if (v != null)
          SafetyMenu(actorId: widget.actorId, targetType: 'job_vacancy', targetId: widget.vacancyId,
              ownerActorId: (v['employer'] as Map?)?['actor_id'] as String?, ownerName: (v['employer'] as Map?)?['name'] as String?),
      ]),
      body: ListView(
        key: const Key('jb-vacancy'),
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) ErrorBanner(message: _error!),
          if (v == null && _error == null) const Center(child: CircularProgressIndicator()),
          if (v != null) ...[
            Text(v['title'] as String? ?? '', style: Theme.of(context).textTheme.titleLarge),
            Text('${(v['employer'] as Map?)?['name'] ?? ''}${(v['employer'] as Map?)?['verification'] != null ? ' · ${t.jbVerified}' : ''}'),
            const NoFeeBanner(),
            LabeledLine(t.jbPay, payLine(t, v)),
            LabeledLine(t.district, '${v['town']}, ${(v['district'] as Map?)?['name'] ?? ''}'),
            LabeledLine(t.jbType, jobTypeName(t, v['employment_type'] as String?)),
            LabeledLine(t.jbShift, shiftName(t, v['shift'] as String?)),
            LabeledLine(t.jbWorkType, workTypeName(t, v['work_type'] as String?)),
            LabeledLine(t.jbOpenings, v['openings']?.toString()),
            LabeledLine(t.jbSkill, sharedValue(v['skills'])),
            const SizedBox(height: 8),
            Text(t.jbDuties, style: Theme.of(context).textTheme.titleMedium),
            Text(v['duties'] as String? ?? ''),
            if (v['requirements'] != null) ...[Text(t.jbRequirements, style: Theme.of(context).textTheme.titleMedium), Text(v['requirements'] as String)],
            if (v['safety'] != null) ...[Text(t.jbSafety, style: Theme.of(context).textTheme.titleMedium), Text(v['safety'] as String)],
            if (v['benefits'] != null) ...[Text(t.jbBenefits, style: Theme.of(context).textTheme.titleMedium), Text(v['benefits'] as String)],
            const SizedBox(height: 16),
            FilledButton.icon(
              key: const Key('jb-apply'),
              icon: const Icon(Icons.send_outlined),
              label: Text(t.jbApply),
              onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => ApplyScreen(actorId: widget.actorId, vacancy: v))),
            ),
          ],
        ],
      ),
    );
  }
}

/// Apply: headline is always shared; every other profile field only when ticked.
class ApplyScreen extends StatefulWidget {
  const ApplyScreen({super.key, required this.actorId, required this.vacancy});

  final String actorId;
  final Map<String, dynamic> vacancy;

  @override
  State<ApplyScreen> createState() => _ApplyScreenState();
}

class _ApplyScreenState extends State<ApplyScreen> {
  final _key = IdempotencyKey();
  final _note = TextEditingController();
  final Set<String> _share = {'skills', 'experience_years'};
  Map<String, dynamic>? _profile;
  bool _loaded = false;
  bool _busy = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final p = await AppScope.of(context).employment.profile(widget.actorId);
      if (mounted) {
        setState(() {
          _profile = p;
          _loaded = true;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = errorText(context, e);
          _loaded = true;
        });
      }
    }
  }

  Future<void> _send() async {
    final state = AppScope.of(context);
    final nav = Navigator.of(context);
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final note = _note.text.trim();
      final a = await state.employment.apply(widget.actorId, widget.vacancy['id'] as String,
          [for (final f in EmploymentRepository.shareable) if (_share.contains(f)) f], note.isEmpty ? null : note, _key);
      if (mounted) {
        await nav.pushReplacement(MaterialPageRoute<void>(builder: (_) => ApplicationScreen(actorId: widget.actorId, applicationId: a['id'] as String)));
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

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final p = _profile;
    return Scaffold(
      appBar: AppBar(title: Text(t.jbApplyTitle)),
      body: ListView(
        key: const Key('jb-apply-page'),
        padding: const EdgeInsets.all(16),
        children: [
          Text(widget.vacancy['title'] as String? ?? '', style: Theme.of(context).textTheme.titleMedium),
          const NoFeeBanner(),
          if (_error != null) ErrorBanner(message: _error!),
          if (!_loaded) const Center(child: CircularProgressIndicator()),
          if (_loaded && p == null) ...[
            Text(t.jbNeedProfile, key: const Key('jb-need-profile')),
            FilledButton(
              key: const Key('jb-create-profile'),
              onPressed: () async {
                await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => WorkerProfileScreen(actorId: widget.actorId)));
                if (mounted) {
                  await _load();
                }
              },
              child: Text(t.jbMyProfile),
            ),
          ],
          if (p != null) ...[
            Text(t.jbShareIntro),
            LabeledLine(t.jbHeadline, p['headline'] as String?),
            for (final f in EmploymentRepository.shareable)
              CheckboxListTile(
                key: Key('jb-share-$f'),
                value: _share.contains(f),
                title: Text(shareFieldName(t, f)),
                subtitle: Text(sharedValue(p[f]).isEmpty ? '—' : sharedValue(p[f]), maxLines: 2, overflow: TextOverflow.ellipsis),
                onChanged: (on) => setState(() {
                  if (on == true) {
                    _share.add(f);
                  } else {
                    _share.remove(f);
                  }
                }),
              ),
            TextField(key: const Key('jb-note'), controller: _note, maxLength: 2000, maxLines: 4, decoration: InputDecoration(labelText: t.jbNote)),
            FilledButton(key: const Key('jb-send'), onPressed: _busy ? null : _send, child: Text(t.jbSend)),
          ],
        ],
      ),
    );
  }
}

/// The worker's own applications with their status.
class MyApplicationsScreen extends StatefulWidget {
  const MyApplicationsScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<MyApplicationsScreen> createState() => _MyApplicationsScreenState();
}

class _MyApplicationsScreenState extends State<MyApplicationsScreen> {
  List<Map<String, dynamic>>? _list;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  Future<void> _load() async {
    try {
      final l = await AppScope.of(context).employment.myApplications(widget.actorId);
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
      appBar: AppBar(title: Text(t.jbMyApplications)),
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
                  key: Key('jb-a-${a['id']}'),
                  title: Text((a['vacancy'] as Map?)?['title'] as String? ?? ''),
                  subtitle: Text('${(a['vacancy'] as Map?)?['employer'] ?? ''} · ${applicationStatus(t, a['status'] as String?)}'),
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
