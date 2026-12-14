import 'package:material_ui/material_ui.dart';

import '../../core/app_state.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/brand.dart';
import '../../ui/illustrations.dart';

/// First screen: choose English, Sinhala or Tamil before anything else (UX5-01, LOC-01).
/// Language names are always shown in their own script so everyone can find theirs.
class LanguageScreen extends StatelessWidget {
  const LanguageScreen({super.key, this.popOnSelect = false});

  /// true when opened from Home to change language later.
  final bool popOnSelect;

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    final state = AppScope.of(context);
    final current = state.locale?.languageCode;

    Future<void> choose(String code) async {
      await state.setLocale(code);
      if (popOnSelect && context.mounted) {
        Navigator.of(context).pop();
      }
    }

    Widget option(String code, String label) {
      final selected = current == code;
      return Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: selected
            ? FilledButton(key: Key('lang-$code'), onPressed: () => choose(code), child: Text(label))
            : OutlinedButton(key: Key('lang-$code'), onPressed: () => choose(code), child: Text(label)),
      );
    }

    return Scaffold(
      appBar: popOnSelect ? AppBar(title: Text(t.language)) : null,
      body: SafeArea(
        // Scrolls when large system text makes it taller than the screen.
        child: LayoutBuilder(
          builder: (context, box) => SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: box.maxHeight > 48 ? box.maxHeight - 48 : 0),
              child: IntrinsicHeight(
                child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Spacer(),
              const BrandWordmark(size: 32),
              const SizedBox(height: 20),
              const WelcomeArt(),
              const SizedBox(height: 28),
              Text(t.chooseLanguageTitle, textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 24),
              option('si', 'සිංහල'),
              option('ta', 'தமிழ்'),
              option('en', 'English'),
              const SizedBox(height: 8),
              Text(t.chooseLanguageHint, textAlign: TextAlign.center),
              const Spacer(),
            ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
