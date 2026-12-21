import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ironworks_app/app.dart';
import 'package:ironworks_app/core/api_client.dart';
import 'package:ironworks_app/core/app_state.dart';
import 'package:ironworks_app/core/billing_repository.dart';
import 'package:ironworks_app/core/document_picker.dart';
import 'package:ironworks_app/core/token_store.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'test_helpers.dart';

http.Response jsonResponse(Object body, int status) =>
    http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json; charset=utf-8'});

class FakePicker implements DocumentPicker {
  @override
  Future<PickedDocument?> pick({required int maxBytes}) async => PickedDocument.fromList(name: 'slip.jpg', mime: 'image/jpeg', data: [255, 216, 255]);
}

/// Follows docs/api/openapi: /billing/invoices, /billing/invoices/{id}, …/payments, /files/upload-intents.
class BillingBackend {
  final List<String> calls = [];
  final List<Map<String, dynamic>> payBodies = [];
  final List<String?> actorHeaders = [];
  String status = 'issued';
  List<Map<String, dynamic>> payments = [];
  bool bankSet = true;
  bool qrOn = false;

  Map<String, dynamic> invoice() => {
        'id': 'i1',
        'number': 'IW-2026-000001',
        'purpose': 'advertising',
        'status': status,
        'overdue': false,
        'currency': 'LKR',
        'total': '5000.00',
        'paid_total': '1500.50',
        'issued_on': '2026-12-01',
        'due_on': '2026-12-08',
        'subtotal': '5000.00',
        'discount_total': '0.00',
        'tax_total': '0.00',
        'bill_to': {'billing_name': 'Ruwan Steel'},
        'seller': {'trading_name': 'IRONWORKS.LK'},
        'notes': null,
        'lines': [
          {'description': 'Home banner, 7 days', 'quantity': 2, 'unit_price': '2500.00', 'discount': '0.00', 'tax_rate': '0.00', 'tax_amount': '0.00', 'line_total': '5000.00'},
        ],
        'payments': payments,
        'credit_note': null,
        'payment_methods': status == 'issued' && bankSet
            ? [
                {'code': 'bank_transfer', 'instructions': {'en': 'Use the invoice number as reference.', 'si': '', 'ta': ''}, 'extra': {'account_name': 'IRONWORKS', 'bank': 'Example Bank', 'branch': 'Colombo', 'account_number': '0001112223'}},
                if (qrOn) {'code': 'lankaqr', 'instructions': {'en': '', 'si': '', 'ta': ''}, 'extra': {'merchant_name': 'IRONWORKS LK', 'qr_version': 'q1'}},
              ]
            : <Map<String, dynamic>>[],
        'payment_instructions': status == 'issued'
            ? {'account_name': 'IRONWORKS', 'bank': 'Example Bank', 'branch': 'Colombo', 'account_number': bankSet ? '0001112223' : '', 'instructions': {'en': 'Use the invoice number as reference.', 'si': '', 'ta': ''}}
            : null,
      };

  MockClient client() => MockClient((req) async {
        final key = '${req.method} ${req.url.path}';
        calls.add(key);
        if (req.url.path.startsWith('/api/v1/billing') || req.url.path.endsWith('/upload-intents')) {
          actorHeaders.add(req.headers['X-Actor-Id']);
        }
        switch (key) {
          case 'GET /api/v1/config':
            return jsonResponse({'version': 4, 'modules': {'file_uploads': {'customer': true, 'provider': true, 'min_app_version': '0.0.0'}}}, 200);
          case 'GET /api/v1/me':
            return jsonResponse({
              'id': 'u1', 'preferred_locale': 'en', 'status': 'active', 'deletion_due_at': null, 'phone_masked': '+9470*****01',
              'actors': [
                {'id': 'a1', 'type': 'individual', 'status': 'active', 'available_modes': ['customer'], 'provider_status': 'none', 'roles': []},
              ],
            }, 200);
          case 'GET /api/v1/me/invitations':
            return jsonResponse({'data': []}, 200);
          case 'GET /api/v1/billing/invoices':
            return jsonResponse({'data': [Map.of(invoice())..removeWhere((k, _) => !['id', 'number', 'purpose', 'status', 'overdue', 'currency', 'total', 'paid_total', 'issued_on', 'due_on'].contains(k))]}, 200);
          case 'GET /api/v1/billing/invoices/i1':
            return jsonResponse(invoice(), 200);
          case 'GET /api/v1/billing/lankaqr.png':
            // 1×1 transparent PNG
            return http.Response.bytes(base64Decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='), 200, headers: {'content-type': 'image/png'});
          case 'POST /api/v1/files/upload-intents':
            return jsonResponse({'file': {'id': 'f9', 'state': 'pending_upload'}, 'upload_url': 'http://test/api/v1/files/f9/content?signature=x', 'method': 'PUT', 'expires_at': '2026-12-07T10:00:00Z'}, 201);
          case 'PUT /api/v1/files/f9/content':
            return jsonResponse({'id': 'f9', 'state': 'quarantined'}, 200);
          case 'POST /api/v1/billing/invoices/i1/payments':
            final b = jsonDecode(req.body) as Map<String, dynamic>;
            payBodies.add(b);
            final p = {'id': 'p1', 'method': b['method'], 'amount': b['amount'], 'paid_on': b['paid_on'], 'reference': b['reference'], 'status': 'submitted', 'receipt_number': null, 'message': null};
            payments = [p];
            return jsonResponse(p, 201);
        }
        return jsonResponse({'error': {'code': 'not_found', 'message': ''}}, 404);
      });
}

Future<void> openInvoice(WidgetTester tester, BillingBackend backend) async {
  SharedPreferences.setMockInitialValues({'iw_locale': 'en'});
  final tokens = MemoryTokenStore();
  await tokens.save(accessToken: 'iwa_x', refreshToken: 'iwr_x');
  final state = await AppState.create(tokens: tokens, api: ApiClient(baseUrl: 'http://test/api/v1', tokens: tokens, httpClient: backend.client()), picker: FakePicker());
  await tester.pumpWidget(IronworksApp(state: state));
  await tester.pumpAndSettle();
  await bringIntoAccountView(tester, const Key('billing-link'));
  await tester.tap(find.byKey(const Key('billing-link')));
  await tester.pumpAndSettle();
  expect(find.text('IW-2026-000001'), findsOneWidget);
  await tester.tap(find.byKey(const Key('invoice-i1')));
  await tester.pumpAndSettle();
}

void main() {
  test('money helpers stay exact', () {
    expect(formatLkr('1234567.5'), '1,234,567.50');
    expect(formatLkr('0.1'), '0.10');
    expect(outstanding('5000.00', '1500.50'), '3499.50');
    expect(outstanding('0.30', '0.10'), '0.20');
  });

  testWidgets('invoice shows items, bank details and what is still owed; "I have paid" sends one payment with slip', (tester) async {
    final backend = BillingBackend();
    await openInvoice(tester, backend);
    expect(find.text('Home banner, 7 days'), findsOneWidget);
    expect(find.textContaining('3,499.50'), findsOneWidget);
    expect(find.byKey(const Key('bank-details-bank_transfer')), findsOneWidget);

    await bringIntoView(tester, const Key('i-have-paid'));
    await tester.tap(find.byKey(const Key('i-have-paid')));
    await tester.pumpAndSettle();
    expect(tester.widget<TextFormField>(find.byKey(const Key('pay-amount'))).controller!.text, '3499.50');
    await tester.enterText(find.byKey(const Key('pay-reference')), 'BOC 778899');
    await tester.tap(find.byKey(const Key('pay-attach')));
    await tester.pumpAndSettle();
    expect(find.text('slip.jpg'), findsOneWidget);
    await tester.tap(find.byKey(const Key('pay-send')));
    await tester.pumpAndSettle();

    expect(backend.payBodies.single['amount'], '3499.50');
    expect(backend.payBodies.single['slip_file_id'], 'f9');
    expect(backend.payBodies.single['reference'], 'BOC 778899');
    expect(backend.actorHeaders.where((h) => h != 'a1'), isEmpty);
    expect(find.byKey(const Key('payment-p1')), findsOneWidget);
    expect(find.byKey(const Key('i-have-paid')), findsNothing); // one open payment at a time
  });

  testWidgets('no payment method switched on: explained, and no pay button', (tester) async {
    final backend = BillingBackend()..bankSet = false;
    await openInvoice(tester, backend);
    expect(find.byKey(const Key('no-methods')), findsOneWidget);
    expect(find.byKey(const Key('i-have-paid')), findsNothing);
  });

  testWidgets('LankaQR is shown and can be chosen when paying', (tester) async {
    final backend = BillingBackend()..qrOn = true;
    await openInvoice(tester, backend);
    await bringIntoView(tester, const Key('lankaqr-image'));
    expect(find.byKey(const Key('lankaqr-image')), findsOneWidget);
    expect(find.text('IRONWORKS LK'), findsOneWidget);
    await bringIntoView(tester, const Key('i-have-paid'));
    await tester.tap(find.byKey(const Key('i-have-paid')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('pay-method')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('LankaQR').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('pay-reference')), 'QR-55621');
    await tester.tap(find.byKey(const Key('pay-send')));
    await tester.pumpAndSettle();
    expect(backend.payBodies.single['method'], 'lankaqr');
    expect(backend.payBodies.single['reference'], 'QR-55621');
  });

  testWidgets('bad amount is not sent', (tester) async {
    final backend = BillingBackend();
    await openInvoice(tester, backend);
    await bringIntoView(tester, const Key('i-have-paid'));
    await tester.tap(find.byKey(const Key('i-have-paid')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('pay-amount')), '12.345');
    await tester.enterText(find.byKey(const Key('pay-reference')), 'REF-1');
    await tester.tap(find.byKey(const Key('pay-send')));
    await tester.pumpAndSettle();
    expect(backend.payBodies, isEmpty);
  });
}
