import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../core/remote_config.dart';
import '../../l10n/app_localizations.dart';

/// Shown while the server says maintenance is on (CFG-06, MOB-C05). Retry re-reads /config.
class MaintenanceScreen extends StatefulWidget {
  const MaintenanceScreen({super.key});

  @override
  State<MaintenanceScreen> createState() => _MaintenanceScreenState();
}

class _MaintenanceScreenState extends State<MaintenanceScreen> {
  bool _busy = false;

  Future<void> _retry() async {
    setState(() => _busy = true);
    await AppScope.of(context).refreshConfig();
    if (mounted) {
      setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final message = RemoteConfig.pick(state.config.maintenanceMessage, state.locale?.languageCode ?? 'en');
    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            key: const Key('maintenance-screen'),
            mainAxisAlignment: MainAxisAlignment.center,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Icon(Icons.construction, size: 56),
              const SizedBox(height: 16),
              Text(t.maintenanceTitle, textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 12),
              if (message.isNotEmpty) Text(message, key: const Key('maintenance-message'), textAlign: TextAlign.center),
              const SizedBox(height: 24),
              FilledButton(
                key: const Key('maintenance-retry'),
                onPressed: _busy ? null : _retry,
                child: _busy ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t.retry),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
