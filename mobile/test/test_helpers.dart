import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

/// Scrolls the Home list until the widget with [key] is built, then centres it so
/// no app bar or bottom navigation bar covers the point a tap would hit.
Future<void> bringIntoView(WidgetTester tester, Key key) async {
  final finder = find.byKey(key);
  // A focused text field scrolls itself back into view on the next frame, which can drop a far, lazily built
  // item again (fields are taller since IW-140, labels inside). Typing is finished here, so let go of the focus.
  FocusManager.instance.primaryFocus?.unfocus();
  await tester.pump();
  // The list is lazy: off-screen items do not exist until scrolled to.
  await tester.scrollUntilVisible(finder, 200, scrollable: find.byType(Scrollable).first);
  await tester.pumpAndSettle();
  // Centre it in the viewport (alignment 0.5) instead of leaving it at an edge.
  // Duration is zero, so this jumps at once and needs no animation frames.
  await Scrollable.ensureVisible(tester.element(finder), alignment: 0.5);
  await tester.pumpAndSettle();
}

/// Opens "My account" from the Home top bar (IW-147), unless it is already open.
Future<void> openAccount(WidgetTester tester) async {
  if (find.byKey(const Key('account-page')).evaluate().isEmpty) {
    await tester.tap(find.byKey(const Key('account-button')));
    await tester.pumpAndSettle();
  }
}

/// Opens "My account" and brings the row with [key] into view there.
Future<void> bringIntoAccountView(WidgetTester tester, Key key) async {
  await openAccount(tester);
  await bringIntoView(tester, key);
}
