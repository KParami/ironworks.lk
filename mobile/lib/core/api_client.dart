import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import 'config.dart';
import 'net/socket.dart';
import 'token_store.dart';

/// An API failure in the server's standard envelope:
/// {"error": {"code", "message", "request_id", "fields"}}.
/// `message` is already translated by the server (Accept-Language).
class ApiException implements Exception {
  ApiException({
    required this.status,
    required this.code,
    required this.message,
    this.requestId,
    this.fields = const {},
  });

  /// 0 means the server could not be reached (offline, timeout).
  final int status;
  final String code;
  final String message;
  final String? requestId;
  final Map<String, List<String>> fields;

  bool get isOffline => status == 0;

  @override
  String toString() => 'ApiException($status, $code)';
}

/// Thin JSON client for /api/v1. Adds language and bearer token, refreshes an expired
/// access token once (single-flight), and turns every failure into an [ApiException].
class ApiClient {
  ApiClient({
    required this.baseUrl,
    required this.tokens,
    http.Client? httpClient,
    this.localeCode = 'en',
    this.timeout = const Duration(seconds: 20),
  }) : _http = httpClient ?? http.Client();

  final String baseUrl;
  final TokenStore tokens;
  final http.Client _http;
  final Duration timeout;
  String localeCode;

  /// Called when the session can no longer be renewed (signed out elsewhere, token reuse).
  Future<void> Function()? onSessionExpired;

  Future<bool>? _refreshing;

  Future<Map<String, dynamic>> get(String path, {bool auth = true, Map<String, String>? headers}) =>
      _send('GET', path, auth: auth, extraHeaders: headers);

  Future<Map<String, dynamic>> post(String path, {Object? body, bool auth = true, Map<String, String>? headers}) =>
      _send('POST', path, body: body, auth: auth, extraHeaders: headers);

  Future<Map<String, dynamic>> patch(String path, {Object? body, Map<String, String>? headers}) => _send('PATCH', path, body: body, extraHeaders: headers);

  Future<Map<String, dynamic>> put(String path, {Object? body, Map<String, String>? headers}) => _send('PUT', path, body: body, extraHeaders: headers);

  /// Public GET with HTTP caching (If-None-Match / 304), for GET /config (MOB-C01). No auth header.
  Future<({int status, Map<String, dynamic>? body, String? etag})> getConditional(String path, {String? etag}) async {
    final headers = <String, String>{
      'Accept': 'application/json',
      'Accept-Language': localeCode,
      'If-None-Match': ?etag,
    };
    final http.Response res;
    try {
      res = await _http.get(Uri.parse('$baseUrl$path'), headers: headers).timeout(timeout);
    } on SocketException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on TimeoutException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on http.ClientException {
      throw ApiException(status: 0, code: 'offline', message: '');
    }
    if (res.statusCode == 304) {
      return (status: 304, body: null, etag: etag);
    }
    final decoded = _decode(res.body);
    if (res.statusCode >= 200 && res.statusCode < 300) {
      return (status: res.statusCode, body: decoded, etag: res.headers['etag']);
    }
    throw _toException(res.statusCode, decoded);
  }

  Future<Map<String, dynamic>> delete(String path, {Map<String, String>? headers}) => _send('DELETE', path, extraHeaders: headers);

  /// Downloads bytes (e.g. the LankaQR image) from an authenticated API path.
  Future<Uint8List> getBytes(String path, {Map<String, String>? headers}) async {
    final token = await tokens.accessToken();
    final http.Response res;
    try {
      res = await _http.get(Uri.parse('$baseUrl$path'), headers: {
        'Accept-Language': localeCode,
        'X-App-Version': AppConfig.appVersion,
        if (token != null) 'Authorization': 'Bearer $token',
        ...?headers,
      }).timeout(const Duration(seconds: 30));
    } on SocketException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on TimeoutException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on http.ClientException {
      throw ApiException(status: 0, code: 'offline', message: '');
    }
    if (res.statusCode == 200) {
      return res.bodyBytes;
    }
    throw ApiException(status: res.statusCode, code: res.statusCode == 404 ? 'not_found' : 'http_${res.statusCode}', message: '');
  }

  /// Sends raw file bytes to a signed upload link from POST /files/upload-intents (IW-016).
  /// The link is absolute; it is only ever one returned by our own API.
  Future<Map<String, dynamic>> putBytes(String url, List<int> bytes, String mime) async {
    final token = await tokens.accessToken();
    final http.Response res;
    try {
      final request = http.Request('PUT', Uri.parse(url))
        ..headers.addAll({
          'Accept': 'application/json',
          'Accept-Language': localeCode,
          'X-App-Version': AppConfig.appVersion,
          'Content-Type': mime,
          if (token != null) 'Authorization': 'Bearer $token',
        })
        ..bodyBytes = bytes;
      res = await http.Response.fromStream(await _http.send(request).timeout(const Duration(seconds: 120)));
    } on SocketException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on TimeoutException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on http.ClientException {
      throw ApiException(status: 0, code: 'offline', message: '');
    }
    final decoded = _decode(res.body);
    if (res.statusCode >= 200 && res.statusCode < 300) {
      return decoded;
    }
    throw _toException(res.statusCode, decoded);
  }

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Object? body,
    bool auth = true,
    bool retried = false,
    Map<String, String>? extraHeaders,
  }) async {
    final headers = <String, String>{
      'Accept': 'application/json',
      'Accept-Language': localeCode,
      // Lets the server ask old builds to update for a module (IW-026, HTTP 426).
      'X-App-Version': AppConfig.appVersion,
      if (body != null) 'Content-Type': 'application/json',
      ...?extraHeaders,
    };
    if (auth) {
      final token = await tokens.accessToken();
      if (token != null) {
        headers['Authorization'] = 'Bearer $token';
      }
    }

    final http.Response res;
    try {
      final request = http.Request(method, Uri.parse('$baseUrl$path'))..headers.addAll(headers);
      if (body != null) {
        request.body = jsonEncode(body);
      }
      res = await http.Response.fromStream(await _http.send(request).timeout(timeout));
    } on SocketException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on TimeoutException {
      throw ApiException(status: 0, code: 'offline', message: '');
    } on http.ClientException {
      throw ApiException(status: 0, code: 'offline', message: '');
    }

    if (res.statusCode == 401 && auth && !retried && await _refreshOnce()) {
      return _send(method, path, body: body, auth: auth, retried: true, extraHeaders: extraHeaders);
    }

    final decoded = _decode(res.body);
    if (res.statusCode >= 200 && res.statusCode < 300) {
      return decoded;
    }

    if (res.statusCode == 401 && auth) {
      await tokens.clear();
      await onSessionExpired?.call();
    }
    throw _toException(res.statusCode, decoded);
  }

  Future<bool> _refreshOnce() {
    return _refreshing ??= _doRefresh().whenComplete(() => _refreshing = null);
  }

  Future<bool> _doRefresh() async {
    final refresh = await tokens.refreshToken();
    if (refresh == null) {
      return false;
    }
    try {
      final pair = await _send('POST', '/auth/refresh', body: {'refresh_token': refresh}, auth: false);
      await tokens.save(
        accessToken: pair['access_token'] as String,
        refreshToken: pair['refresh_token'] as String,
      );
      return true;
    } on ApiException {
      return false;
    }
  }

  static Map<String, dynamic> _decode(String body) {
    if (body.isEmpty) {
      return <String, dynamic>{};
    }
    try {
      final value = jsonDecode(body);
      return value is Map<String, dynamic> ? value : <String, dynamic>{'data': value};
    } on FormatException {
      return <String, dynamic>{};
    }
  }

  static ApiException _toException(int status, Map<String, dynamic> body) {
    final error = body['error'];
    if (error is! Map<String, dynamic>) {
      return ApiException(status: status, code: 'http.$status', message: '');
    }
    final fields = <String, List<String>>{};
    final rawFields = error['fields'];
    if (rawFields is Map<String, dynamic>) {
      rawFields.forEach((key, value) {
        if (value is List) {
          fields[key] = value.map((e) => e.toString()).toList();
        }
      });
    }
    return ApiException(
      status: status,
      code: (error['code'] as String?) ?? 'http.$status',
      message: (error['message'] as String?) ?? '',
      requestId: error['request_id'] as String?,
      fields: fields,
    );
  }
}
