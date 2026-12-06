import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';

/// Scrolls the Home list until the widget with [key] is built, then centres it so
/// no app bar or bottom navigation bar covers the point a tap would hit.
Future<void> bringIntoView(WidgetTester tester, Key key) async {
  final finder = find.byKey(key);
  // The list is lazy: off-screen items do not exist until scrolled to.
  await tester.scrollUntilVisible(finder, 200, scrollable: find.byType(Scrollable).first);
  await tester.pumpAndSettle();
  // Centre it in the viewport (alignment 0.5) instead of leaving it at an edge.
  // Duration is zero, so this jumps at once and needs no animation frames.
  await Scrollable.ensureVisible(tester.element(finder), alignment: 0.5);
  await tester.pumpAndSettle();
}
