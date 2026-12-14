import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/config.dart';
import '../../core/dev_server.dart';
import '../../l10n/app_localizations.dart';

/// Test builds only: type the laptop server address so a debug APK on a real phone can reach `php artisan serve`
/// (IW-110a). The change is used after the app is closed and opened again.
class DevServerScreen extends StatefulWidget {
  const DevServerScreen({super.key});

  @override
  State<DevServerScreen> createState() => _DevServerScreenState();
}

class _DevServerScreenState extends State<DevServerScreen> {
  final _controller = TextEditingController();
  SharedPreferences? _prefs;
  String? _error;

  @override
  void initState() {
    super.initState();
    SharedPreferences.getInstance().then((p) {
      if (mounted) {
        setState(() {
          _prefs = p;
          _controller.text = DevServer.baseUrl(p);
        });
      }
    });
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final t = AppLocalizations.of(context);
    final messenger = ScaffoldMessenger.of(context);
    if (!DevServer.isValid(_controller.text)) {
      setState(() => _error = t.devServerInvalid);
      return;
    }
    await DevServer.save(_prefs!, _controller.text);
    setState(() => _error = null);
    messenger.showSnackBar(SnackBar(content: Text(t.devServerSaved)));
  }

  Future<void> _reset() async {
    final t = AppLocalizations.of(context);
    final messenger = ScaffoldMessenger.of(context);
    await DevServer.reset(_prefs!);
    setState(() {
      _controller.text = AppConfig.apiBaseUrl;
      _error = null;
    });
    messenger.showSnackBar(SnackBar(content: Text(t.devServerSaved)));
  }

  @override
  Widget build(BuildContext context) {
    final t = AppLocalizations.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(t.devServerTitle)),
      body: SafeArea(
        child: _prefs == null
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  Text(t.devServerHelp),
                  const SizedBox(height: 16),
                  TextField(
                    key: const Key('dev-server-field'),
                    controller: _controller,
                    keyboardType: TextInputType.url,
                    autocorrect: false,
                    decoration: InputDecoration(labelText: t.devServerLabel, hintText: 'http://192.168.1.20:8000/api/v1', errorText: _error),
                  ),
                  const SizedBox(height: 16),
                  FilledButton(key: const Key('dev-server-save'), onPressed: _save, child: Text(t.save)),
                  const SizedBox(height: 8),
                  OutlinedButton(key: const Key('dev-server-reset'), onPressed: _reset, child: Text(t.devServerReset)),
                ],
              ),
      ),
    );
  }
}
