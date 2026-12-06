import 'package:material_ui/material_ui.dart';

import '../../l10n/app_localizations.dart';

/// Forced update only when the server's minimum version is above this build (MOB-C05).
class UpdateRequiredScreen extends StatelessWidget {
  const UpdateRequiredScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            key: const Key('update-required-screen'),
            mainAxisAlignment: MainAxisAlignment.center,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Icon(Icons.system_update, size: 56),
              const SizedBox(height: 16),
              Text(t.updateRequiredTitle, textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 12),
              Text(t.updateRequiredBody, textAlign: TextAlign.center),
            ],
          ),
        ),
      ),
    );
  }
}
