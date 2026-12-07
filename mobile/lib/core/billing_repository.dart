import 'dart:typed_data';

import 'api_client.dart';
import 'document_picker.dart';
import 'file_uploader.dart';
import 'idempotency.dart';

/// Platform invoices and bank-transfer payments for a profile (docs/api/openapi: /billing/*, IW-074).
class BillingRepository {
  BillingRepository(this.api);

  final ApiClient api;

  Map<String, String> _h(String actorId, [IdempotencyKey? key]) => {'X-Actor-Id': actorId, ...?key?.header};

  Future<List<Map<String, dynamic>>> invoices(String actorId) async {
    final res = await api.get('/billing/invoices', headers: _h(actorId));
    return (res['data'] as List<dynamic>? ?? const []).cast<Map<String, dynamic>>();
  }

  Future<Map<String, dynamic>> invoice(String actorId, String id) => api.get('/billing/invoices/$id', headers: _h(actorId));

  Future<Uint8List> lankaQr(String actorId) => api.getBytes('/billing/lankaqr.png', headers: _h(actorId));

  Future<Map<String, dynamic>> profile(String actorId) => api.get('/billing/profile', headers: _h(actorId));

  Future<Map<String, dynamic>> saveProfile(String actorId, Map<String, String?> data) =>
      api.put('/billing/profile', body: data, headers: _h(actorId));

  Future<String> uploadSlip(String actorId, PickedDocument doc) async => (await uploadPrivateFile(api, actorId, 'payment_slip', doc))['id'] as String;

  Future<Map<String, dynamic>> submitPayment(
    String actorId,
    String invoiceId, {
    required String method,
    required String amount,
    required String paidOn,
    required String reference,
    String? slipFileId,
    required IdempotencyKey key,
  }) =>
      api.post(
        '/billing/invoices/$invoiceId/payments',
        body: {'method': method, 'amount': amount, 'paid_on': paidOn, 'reference': reference.trim(), 'slip_file_id': ?slipFileId},
        headers: _h(actorId, key),
      );
}

/// "1500.5" → "1,500.50". Amounts stay strings end to end (no floating point).
String formatLkr(String? amount) {
  final raw = (amount ?? '0').trim();
  final negative = raw.startsWith('-');
  final parts = raw.replaceFirst('-', '').split('.');
  final whole = parts[0].isEmpty ? '0' : parts[0];
  final frac = (parts.length > 1 ? parts[1] : '').padRight(2, '0').substring(0, 2);
  final buf = StringBuffer();
  for (var i = 0; i < whole.length; i++) {
    if (i > 0 && (whole.length - i) % 3 == 0) {
      buf.write(',');
    }
    buf.write(whole[i]);
  }
  return '${negative ? '-' : ''}$buf.$frac';
}

/// Outstanding = total − paid, computed on cents as integers.
String outstanding(String total, String paid) {
  int cents(String v) {
    final p = v.split('.');
    return int.parse(p[0]) * 100 + int.parse((p.length > 1 ? p[1] : '').padRight(2, '0').substring(0, 2));
  }

  final c = cents(total) - cents(paid);
  return '${c ~/ 100}.${(c % 100).toString().padLeft(2, '0')}';
}
