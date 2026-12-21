import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app.dart';
import 'core/api_client.dart';
import 'core/app_state.dart';
import 'core/push.dart';
import 'core/token_store.dart';
import 'demo/demo_backend.dart';
import 'ui/brand.dart';
import 'ui/theme.dart';

/// Demo APK (IW-144): the real app on demo data, with no server. Build with
///   flutter build apk --release -t lib/main_demo.dart
/// (CI adds the demo data to the assets only for this build.) Every launch starts at "choose a demo person" and then
/// the normal sign-in: any mobile number and any 6-digit code work. Nothing leaves the phone.
Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const DemoRoot());
}

class DemoPersona {
  const DemoPersona(this.file, this.icon, this.en, this.si, this.ta, {this.provider = false});

  final String file;
  final IconData icon;
  final String en;
  final String si;
  final String ta;
  final bool provider;
}

const demoPersonas = <DemoPersona>[
  DemoPersona('customer', Icons.person_outline_rounded, 'Customer — post a job, buy, rent, hire', 'පාරිභෝගිකයා — වැඩක් දාන්න, ගන්න, කුලියට ගන්න',
      'வாடிக்கையாளர் — வேலை பதிவு, வாங்க, வாடகை'),
  DemoPersona('services', Icons.construction_rounded, 'Steel works — get jobs, send quotes', 'වානේ වැඩපොළ — වැඩ ගන්න, මිල යවන්න',
      'எஃகு பணிமனை — வேலை, விலைமனு',
      provider: true),
  DemoPersona('hardware', Icons.storefront_rounded, 'Hardware shop — sell materials', 'හාඩ්වෙයාර් කඩය — බඩු විකුණන්න', 'வன்பொருள் கடை — பொருள் விற்பனை',
      provider: true),
  DemoPersona('machines', Icons.precision_manufacturing_outlined, 'Machine hire — rent out equipment', 'යන්ත්‍ර කුලියට — උපකරණ කුලියට දෙන්න',
      'இயந்திர வாடகை — உபகரண வாடகை',
      provider: true),
  DemoPersona('warehouses', Icons.warehouse_outlined, 'Warehouse owner — rent out places', 'ගබඩා හිමියා — ස්ථාන කුලියට දෙන්න', 'கிடங்கு உரிமையாளர் — இட வாடகை',
      provider: true),
  DemoPersona('employer', Icons.work_outline_rounded, 'Employer — post jobs, see applicants', 'සේවා යෝජකයා — රැකියා දාන්න', 'முதலாளி — வேலை பதிவு',
      provider: true),
  DemoPersona('labour', Icons.groups_outlined, 'Labour supplier — supply workers', 'කම්කරු සැපයුම්කරු — සේවකයින් සපයන්න', 'தொழிலாளர் வழங்குநர்',
      provider: true),
];

class DemoRoot extends StatefulWidget {
  const DemoRoot({super.key});

  @override
  State<DemoRoot> createState() => _DemoRootState();
}

class _DemoRootState extends State<DemoRoot> {
  AppState? _state;
  bool _loading = false;

  Future<void> _start(DemoPersona p) async {
    setState(() => _loading = true);
    final backend = await DemoBackend.load(p.file);
    final prefs = await SharedPreferences.getInstance();
    final actor = backend.actorFor('en');
    if (p.provider && actor != null) {
      await prefs.setString('iw_actor', actor);
      await prefs.setString('iw_mode', 'provider');
    } else {
      await prefs.remove('iw_actor');
      await prefs.setString('iw_mode', 'customer');
    }
    final tokens = MemoryTokenStore(); // every launch signs in again, so the sign-in steps can be shown
    final api = ApiClient(baseUrl: 'https://demo.ironworks.invalid/api/v1', tokens: tokens, httpClient: backend.client());
    final state = await AppState.create(tokens: tokens, api: api, push: const NoPush());
    if (mounted) {
      setState(() => _state = state);
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = _state;
    if (state == null) {
      return MaterialApp(
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light(),
        home: _Picker(loading: _loading, onPick: _start),
      );
    }
    // A corner ribbon on every screen: nobody mistakes the demo for the live service.
    return Directionality(
      textDirection: TextDirection.ltr,
      child: Banner(
        message: 'DEMO',
        location: BannerLocation.topEnd,
        color: Brand.action,
        child: IronworksApp(state: state),
      ),
    );
  }
}

class _Picker extends StatelessWidget {
  const _Picker({required this.loading, required this.onPick});

  final bool loading;
  final void Function(DemoPersona p) onPick;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      body: SafeArea(
        child: loading
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                padding: const EdgeInsets.fromLTRB(20, 28, 20, 28),
                children: [
                  const BrandWordmark(size: 30, align: TextAlign.start),
                  const SizedBox(height: 18),
                  Text('Demo app', style: theme.textTheme.headlineSmall),
                  const SizedBox(height: 6),
                  Text(
                    'Try the app with sample data. Choose who you are, then sign in with any mobile number and any 6-digit code.\n'
                    'නියැදි දත්ත සමඟ app එක බලන්න. ඔබ කවුද කියා තෝරා, ඕනෑම අංකයක් සහ ඕනෑම ඉලක්කම් 6ක කේතයකින් ඇතුළු වන්න.',
                    style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.4),
                  ),
                  const SizedBox(height: 20),
                  for (final p in demoPersonas)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 10),
                      child: Material(
                        color: Colors.white,
                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18), side: const BorderSide(color: Brand.line)),
                        child: InkWell(
                          key: Key('demo-${p.file}'),
                          borderRadius: BorderRadius.circular(18),
                          onTap: () => onPick(p),
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Row(children: [
                              Container(
                                width: 46,
                                height: 46,
                                decoration: const BoxDecoration(color: Brand.tint, shape: BoxShape.circle),
                                child: Icon(p.icon, color: Brand.action),
                              ),
                              const SizedBox(width: 14),
                              Expanded(
                                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                                  Text(p.en, style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                                  const SizedBox(height: 2),
                                  Text(p.si, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                                  Text(p.ta, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                                ]),
                              ),
                              const Icon(Icons.chevron_right_rounded),
                            ]),
                          ),
                        ),
                      ),
                    ),
                  const SizedBox(height: 8),
                  Text(
                    'Everything here is sample data ("Demo …" names, sample pictures). Nothing you do is sent anywhere. '
                    'To try another person, close the app and open it again.',
                    style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                  ),
                ],
              ),
      ),
    );
  }
}
