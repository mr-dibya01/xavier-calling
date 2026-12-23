import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:employee_app/intro_page.dart';

void main() {
  for (final size in [const Size(320, 640), const Size(390, 844)]) {
    testWidgets('3-second intro splash renders cleanly and transitions at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          home: IntroSplashScreen(
            nextBuilder: (_) => const Scaffold(body: Text('NextScreen')),
          ),
        ),
      );

      await tester.pump(const Duration(milliseconds: 1500));
      expect(find.bySemanticsLabel('Xavier College of Hotel Management'), findsOneWidget);
      expect(find.text('Admissions Desk'), findsOneWidget);
      expect(find.text('Skip →'), findsOneWidget);
      expect(tester.getBottomRight(find.text('Skip →')).dx, greaterThan(size.width * 0.65));
      expect(tester.takeException(), isNull);

      // Complete 3s timer + transition
      await tester.pump(const Duration(milliseconds: 1600));
      await tester.pumpAndSettle();
      expect(find.text('NextScreen'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('Skip button exits intro immediately', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: IntroSplashScreen(
          nextBuilder: (_) => const Scaffold(body: Text('SkippedTarget')),
        ),
      ),
    );
    await tester.pump(const Duration(milliseconds: 500));
    await tester.tap(find.text('Skip →'));
    await tester.pumpAndSettle();
    expect(find.text('SkippedTarget'), findsOneWidget);
  });
}
