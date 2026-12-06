import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';

import '../../core/app_state.dart';
import '../../core/auth_repository.dart';
import '../../core/phone.dart';
import '../../l10n/app_localizations.dart';
import '../../ui/messages.dart';

/// Step 2 of sign-in: the 6-digit code, with resend timer (FR-ID-01).
class OtpScreen extends StatefulWidget {
  const OtpScreen({super.key, required this.challenge});

  final OtpChallenge challenge;

  @override
  State<OtpScreen> createState() => _OtpScreenState();
}

class _OtpScreenState extends State<OtpScreen> {
  final _controller = TextEditingController();
  late OtpChallenge _challenge = widget.challenge;
  Timer? _timer;
  int _secondsLeft = 0;
  bool _busy = false;
  String? _fieldError;
  String? _error;

  @override
  void initState() {
    super.initState();
    _startTimer(_challenge.resendAfterSeconds);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  void _startTimer(int seconds) {
    _timer?.cancel();
    setState(() => _secondsLeft = seconds);
    _timer = Timer.periodic(const Duration(seconds: 1), (timer) {
      if (!mounted || _secondsLeft <= 1) {
        timer.cancel();
      }
      if (mounted) {
        setState(() => _secondsLeft = _secondsLeft > 0 ? _secondsLeft - 1 : 0);
      }
    });
  }

  Future<void> _verify() async {
    final t = AppLocalizations.of(context);
    final code = _controller.text.trim();
    if (!RegExp(r'^\d{6}$').hasMatch(code)) {
      setState(() => _fieldError = t.otpInvalidFormat);
      return;
    }
    final state = AppScope.of(context);
    setState(() {
      _busy = true;
      _fieldError = null;
      _error = null;
    });
    try {
      await state.auth.verify(_challenge, code, locale: state.locale?.languageCode ?? 'en');
      await state.onSignedIn();
      if (mounted) {
        Navigator.of(context).popUntil((route) => route.isFirst);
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

  Future<void> _resend() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      _challenge = await AppScope.of(context).auth.requestCode(_challenge.phoneE164);
      _controller.clear();
      _startTimer(_challenge.resendAfterSeconds);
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
      appBar: AppBar(title: Text(t.otpTitle)),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            Text(t.otpSentTo(PhoneNumbers.display(_challenge.phoneE164))),
            const SizedBox(height: 24),
            TextField(
              key: const Key('otp-field'),
              controller: _controller,
              autofocus: true,
              keyboardType: TextInputType.number,
              autofillHints: const [AutofillHints.oneTimeCode],
              inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(6)],
              style: const TextStyle(fontSize: 24, letterSpacing: 8),
              decoration: InputDecoration(labelText: t.otpLabel, errorText: _fieldError),
              onSubmitted: (_) => _busy ? null : _verify(),
            ),
            const SizedBox(height: 16),
            if (_error != null) ...[ErrorBanner(message: _error!), const SizedBox(height: 16)],
            FilledButton(
              key: const Key('verify-code'),
              onPressed: _busy ? null : _verify,
              child: _busy ? const SizedBox.square(dimension: 22, child: CircularProgressIndicator(strokeWidth: 2)) : Text(t.verify),
            ),
            const SizedBox(height: 12),
            if (_secondsLeft > 0)
              Text(t.resendIn(_secondsLeft), textAlign: TextAlign.center)
            else
              TextButton(onPressed: _busy ? null : _resend, child: Text(t.resendCode)),
            TextButton(onPressed: _busy ? null : () => Navigator.of(context).pop(), child: Text(t.changeNumber)),
          ],
        ),
      ),
    );
  }
}
