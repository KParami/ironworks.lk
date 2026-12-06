import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Where sign-in tokens live (SEC-08): the operating system's secure storage
/// (Android Keystore-backed). Never in plain preferences, files or logs.
abstract class TokenStore {
  Future<String?> accessToken();
  Future<String?> refreshToken();
  Future<void> save({required String accessToken, required String refreshToken});
  Future<void> clear();
}

class SecureTokenStore implements TokenStore {
  SecureTokenStore([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;
  static const _access = 'iw_access_token';
  static const _refresh = 'iw_refresh_token';

  @override
  Future<String?> accessToken() => _storage.read(key: _access);

  @override
  Future<String?> refreshToken() => _storage.read(key: _refresh);

  @override
  Future<void> save({required String accessToken, required String refreshToken}) async {
    await _storage.write(key: _access, value: accessToken);
    await _storage.write(key: _refresh, value: refreshToken);
  }

  @override
  Future<void> clear() async {
    await _storage.delete(key: _access);
    await _storage.delete(key: _refresh);
  }
}

/// In-memory store for automated tests only.
class MemoryTokenStore implements TokenStore {
  String? _accessToken;
  String? _refreshToken;

  @override
  Future<String?> accessToken() async => _accessToken;

  @override
  Future<String?> refreshToken() async => _refreshToken;

  @override
  Future<void> save({required String accessToken, required String refreshToken}) async {
    _accessToken = accessToken;
    _refreshToken = refreshToken;
  }

  @override
  Future<void> clear() async {
    _accessToken = null;
    _refreshToken = null;
  }
}
