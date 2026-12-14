import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';

import '../../core/app_state.dart';
import '../../core/phone.dart';
import '../../core/dev_server.dart';
import '../../l10n/app_localizations.dart';
import '../system/dev_server_screen.dart';
import '../../ui/brand.dart';
import '../../ui/illustrations.dart';
import '../../ui/messages.dart';
import 'otp_screen.dart';

/// Step 1 of sign-in: Sri Lankan mobile number (FR-ID-01).
class PhoneScreen extends StatefulWidget {
  const PhoneScreen({super.key});

  @override
  State<PhoneScreen> createState() => _PhoneScreenState();
}

class _PhoneScreenState extends State<PhoneScreen> {
  final _controller = TextEditingController();
  bool _busy = false;
  String? _fieldError;
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final t = AppLocalizations.of(context);
    final phone = PhoneNumbers.normalize(_controller.text);
    if (phone == null) {
      setState(() => _fieldError = t.phoneInvalid);
      return;
    }
    setState(() {
      _busy = true;
      _fieldError = null;
      _error = null;
    });
    try {
      final challenge = await AppScope.of(context).auth.requestCode(phone);
      if (!mounted) {
        return;
      }
      await Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => OtpScreen(challenge: challenge)));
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
    return Scaffold(
      appBar: AppBar(title: const BrandWordmark(size: 22), centerTitle: true),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 8),
            const WelcomeArt(),
            const SizedBox(height: 24),
            Text(t.phoneTitle, style: Theme.of(context).textTheme.headlineSmall),
            const SizedBox(height: 8),
            Text(t.phoneHelp),
            const SizedBox(height: 24),
            TextField(
              key: const Key('phone-field'),
              controller: _controller,
              keyboardType: TextInputType.phone,
              autofillHints: const [AutofillHints.telephoneNumber],
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9+\s\-]')), LengthLimitingTextInputFormatter(17)],
              decoration: InputDecoration(labelText: t.phoneLabel, hintText: t.phoneHint, errorText: _fieldError),
              onSubmitted: (_) => _busy ? null : _submit(),
            ),
            const SizedBox(height: 16),
            if (_error != null) ...[ErrorBanner(message: _error!), const SizedBox(height: 16)],
            FilledButton(
              key: const Key('send-code'),
              onPressed: _busy ? null : _submit,
              child: _busy ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t.sendCode),
            ),
            const SizedBox(height: 24),
            Text(t.safetyNote, style: Theme.of(context).textTheme.bodySmall),
            if (DevServer.available) ...[
              const SizedBox(height: 16),
              TextButton.icon(
                key: const Key('dev-server'),
                onPressed: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => const DevServerScreen())),
                icon: const Icon(Icons.dns_outlined),
                label: Text(t.devServerTitle),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
