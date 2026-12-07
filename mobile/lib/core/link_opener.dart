import 'package:flutter/services.dart' show MethodChannel, MissingPluginException, PlatformException;

/// Opens an advertiser's web link in the phone's browser (Android: MainActivity.kt). Only https links are
/// ever opened; the server also accepts only https. Tests replace it with a fake.
abstract class LinkOpener {
  Future<bool> open(String url);

  static bool isSafe(String url) {
    final uri = Uri.tryParse(url);
    return uri != null && uri.scheme == 'https' && uri.host.isNotEmpty;
  }
}

class NativeLinkOpener implements LinkOpener {
  static const _channel = MethodChannel('lk.ironworks/files');

  @override
  Future<bool> open(String url) async {
    if (!LinkOpener.isSafe(url)) {
      return false;
    }
    try {
      return await _channel.invokeMethod<bool>('openLink', {'url': url}) ?? false;
    } on PlatformException {
      return false;
    } on MissingPluginException {
      return false;
    }
  }
}
