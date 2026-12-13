import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/employment_repository.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';
import 'job_common.dart';

/// Private worker profile (WORK5-02). Nothing here is public; employers see only what is ticked per application.
class WorkerProfileScreen extends StatefulWidget {
  const WorkerProfileScreen({super.key, required this.actorId});

  final String actorId;

  @override
  State<WorkerProfileScreen> createState() => _WorkerProfileScreenState();
}

class _WorkerProfileScreenState extends State<WorkerProfileScreen> {
  final _headline = TextEditingController();
  final _experience = TextEditingController();
  final _qualifications = TextEditingController();
  final _about = TextEditingController();
  List<Map<String, dynamic>> _skillList = [];
  List<Map<String, dynamic>> _districtList = [];
  final Set<String> _skills = {};
  final Set<String> _districts = {};
  final Set<String> _languages = {};
  final Set<String> _types = {};
  bool _alerts = true;
  bool _loaded = false;
  bool _busy = false;
  bool _saved = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final c in [_headline, _experience, _qualifications, _about]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    final state = AppScope.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    try {
      final cats = await state.catalog.categories(locale, module: 'labour');
      final geo = await state.providers.districts();
      final p = await state.employment.profile(widget.actorId);
      if (!mounted) {
        return;
      }
      setState(() {
        _skillList = [for (final f in cats) ...(f['children'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        _districtList = [for (final g in geo) ...(g['districts'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>()];
        if (p != null) {
          _headline.text = p['headline'] as String? ?? '';
          _experience.text = p['experience_years']?.toString() ?? '';
          _qualifications.text = p['qualifications'] as String? ?? '';
          _about.text = p['about'] as String? ?? '';
          _skills.addAll(((p['skills'] as List?) ?? const []).map((s) => (s as Map)['code'] as String));
          _districts.addAll(((p['districts'] as List?) ?? const []).cast<String>());
          _languages.addAll(((p['languages'] as List?) ?? const []).cast<String>());
          _types.addAll(((p['job_types'] as List?) ?? const []).cast<String>());
          _alerts = p['alerts'] as bool? ?? true;
        }
        _loaded = true;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = errorText(context, e);
          _loaded = true;
        });
      }
    }
  }

  String? _opt(TextEditingController c) => c.text.trim().isEmpty ? null : c.text.trim();

  Future<void> _save() async {
    final t = AppLocalizations.of(context);
    if (_headline.text.trim().length < 3) {
      setState(() => _error = t.fieldRequired);
      return;
    }
    final state = AppScope.of(context);
    setState(() {
      _busy = true;
      _error = null;
      _saved = false;
    });
    try {
      await state.employment.saveProfile(widget.actorId, {
        'headline': _headline.text.trim(),
        'skills': _skills.toList(),
        'experience_years': int.tryParse(_experience.text.trim()),
        'qualifications': _opt(_qualifications),
        'languages': _languages.toList(),
        'districts': _districts.toList(),
        'job_types': _types.toList(),
        'about': _opt(_about),
        'alerts': _alerts,
      });
      if (mounted) {
        setState(() => _saved = true);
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

  Widget _chips(Set<String> selected, List<(String, String)> options, String prefix) => Wrap(spacing: 8, children: [
        for (final (code, label) in options)
          FilterChip(
            key: Key('$prefix-$code'),
            label: Text(label),
            selected: selected.contains(code),
            onSelected: (on) => setState(() {
              if (on) {
                selected.add(code);
              } else {
                selected.remove(code);
              }
            }),
          ),
      ]);

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final locale = Localizations.localeOf(context).languageCode;
    String dName(Map<String, dynamic> d) => ((d['name'] as Map?)?[locale] ?? (d['name'] as Map?)?['en'] ?? d['code']) as String;
    return Scaffold(
      appBar: AppBar(title: Text(t.jbMyProfile)),
      body: ListView(
        key: const Key('jb-profile'),
        padding: const EdgeInsets.all(16),
        children: [
          Text(t.jbProfilePrivate),
          if (!_loaded) const Center(child: CircularProgressIndicator()),
          if (_loaded) ...[
            TextField(key: const Key('wp-headline'), controller: _headline, maxLength: 120, decoration: InputDecoration(labelText: t.jbHeadline)),
            Text(t.jbFSkills, style: Theme.of(context).textTheme.titleSmall),
            _chips(_skills, [for (final s in _skillList) (s['code'] as String, s['title'] as String? ?? '')], 'wp-skill'),
            TextField(key: const Key('wp-experience'), controller: _experience, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: t.jbFExperience)),
            TextField(key: const Key('wp-qualifications'), controller: _qualifications, maxLength: 1000, maxLines: 3, decoration: InputDecoration(labelText: t.jbFQualifications)),
            Text(t.jbFLanguages, style: Theme.of(context).textTheme.titleSmall),
            _chips(_languages, const [('si', 'සිංහල'), ('ta', 'தமிழ்'), ('en', 'English')], 'wp-lang'),
            Text(t.jbDistricts, style: Theme.of(context).textTheme.titleSmall),
            _chips(_districts, [for (final d in _districtList) (d['code'] as String, dName(d))], 'wp-district'),
            Text(t.jbJobTypes, style: Theme.of(context).textTheme.titleSmall),
            _chips(_types, [for (final ty in EmploymentRepository.employmentTypes) (ty, jobTypeName(t, ty))], 'wp-type'),
            TextField(key: const Key('wp-about'), controller: _about, maxLength: 1000, maxLines: 4, decoration: InputDecoration(labelText: t.jbFAbout)),
            SwitchListTile(key: const Key('wp-alerts'), value: _alerts, title: Text(t.jbAlerts), onChanged: (v) => setState(() => _alerts = v)),
            if (_error != null) ErrorBanner(message: _error!),
            if (_saved) Text(t.jbSaved, key: const Key('wp-saved')),
            FilledButton(key: const Key('wp-save'), onPressed: _busy ? null : _save, child: Text(t.save)),
          ],
        ],
      ),
    );
  }
}
