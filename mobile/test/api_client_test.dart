import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/token_store.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response(jsonEncode(body), status, headers: {'content-type': 'application/json'});

void main() {
  test('server error envelope becomes ApiException with translated message and fields', () async {
    final client = ApiClient(
      baseUrl: 'http://test/api/v1',
      tokens: MemoryTokenStore(),
      httpClient: MockClient((req) async => jsonResponse({
            'error': {
              'code': 'validation.failed',
              'message': 'කරුණාකර සලකුණු කළ ක්ෂේත්‍ර පරීක්ෂා කරන්න.',
              'request_id': 'req-12345678',
              'fields': {'phone': ['bad']},
            },
          }, 422)),
    );

    await expectLater(
      client.post('/auth/otp/request', body: {'phone': 'x'}, auth: false),
      throwsA(isA<ApiException>()
          .having((e) => e.code, 'code', 'validation.failed')
          .having((e) => e.status, 'status', 422)
          .having((e) => e.requestId, 'requestId', 'req-12345678')
          .having((e) => e.fields['phone'], 'fields', ['bad'])),
    );
  });

  test('sends language and bearer token', () async {
    final tokens = MemoryTokenStore();
    await tokens.save(accessToken: 'iwa_a', refreshToken: 'iwr_r');
    late http.Request seen;
    final client = ApiClient(
      baseUrl: 'http://test/api/v1',
      tokens: tokens,
      localeCode: 'ta',
      httpClient: MockClient((req) async {
        seen = req;
        return jsonResponse({'ok': true}, 200);
      }),
    );

    await client.get('/me');
    expect(seen.headers['Accept-Language'], 'ta');
    expect(seen.headers['Authorization'], 'Bearer iwa_a');
    expect(seen.url.toString(), 'http://test/api/v1/me');
  });

  test('no network becomes an offline error', () async {
    final client = ApiClient(
      baseUrl: 'http://test/api/v1',
      tokens: MemoryTokenStore(),
      httpClient: MockClient((req) async => throw const SocketException('down')),
    );

    await expectLater(client.get('/health', auth: false), throwsA(isA<ApiException>().having((e) => e.isOffline, 'offline', true)));
  });

  test('expired access token is refreshed once and the request retried', () async {
    final tokens = MemoryTokenStore();
    await tokens.save(accessToken: 'iwa_old', refreshToken: 'iwr_old');
    var meCalls = 0;
    final client = ApiClient(
      baseUrl: 'http://test/api/v1',
      tokens: tokens,
      httpClient: MockClient((req) async {
        if (req.url.path.endsWith('/auth/refresh')) {
          expect(jsonDecode(req.body), {'refresh_token': 'iwr_old'});
          return jsonResponse({'access_token': 'iwa_new', 'refresh_token': 'iwr_new'}, 200);
        }
        meCalls++;
        return req.headers['Authorization'] == 'Bearer iwa_new'
            ? jsonResponse({'id': 'u1'}, 200)
            : jsonResponse({'error': {'code': 'auth.unauthenticated', 'message': 'x'}}, 401);
      }),
    );

    expect(await client.get('/me'), {'id': 'u1'});
    expect(meCalls, 2);
    expect(await tokens.refreshToken(), 'iwr_new');
  });

  test('failed refresh signs the user out locally', () async {
    final tokens = MemoryTokenStore();
    await tokens.save(accessToken: 'iwa_old', refreshToken: 'iwr_stolen');
    var expired = false;
    final client = ApiClient(
      baseUrl: 'http://test/api/v1',
      tokens: tokens,
      httpClient: MockClient((req) async => jsonResponse({'error': {'code': 'auth.token_reused', 'message': 'x'}}, 401)),
    )..onSessionExpired = () async => expired = true;

    await expectLater(client.get('/me'), throwsA(isA<ApiException>()));
    expect(await tokens.accessToken(), isNull);
    expect(expired, isTrue);
  });
}
