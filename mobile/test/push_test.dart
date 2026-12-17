import 'package:flutter_test/flutter_test.dart';
import 'package:ironworks_app/core/push.dart';

void main() {
  test('push is off when the build has no Firebase settings, and never asks for a token', () async {
    expect(PushConfig.enabled, isFalse);
    final push = await FirebasePush.create();
    expect(push, isA<NoPush>());
    expect(await push.token(), isNull);
    expect(await push.onRefresh.isEmpty, isTrue);
  });
}
