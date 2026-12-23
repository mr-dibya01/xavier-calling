import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:employee_app/login_page.dart';
import 'package:employee_app/toast.dart';

void main() {
  testWidgets('login shows the counsellor form without a fake status bar', (WidgetTester tester) async {
    await tester.pumpWidget(const MaterialApp(home: LoginPage()));
    expect(find.bySemanticsLabel('Xavier College of Hotel Management'), findsOneWidget);
    expect(find.text('Counsellor Portal'), findsOneWidget);
    expect(find.text('Welcome back'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
    expect(find.text('Remember me'), findsOneWidget);
    expect(find.text('English'), findsNothing);
    expect(find.text('9:41'), findsNothing);
    expect(find.textContaining('battery'), findsNothing);
  });

  testWidgets('toast sits at the top right', (WidgetTester tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: Builder(builder: (context) {
          return TextButton(onPressed: () => showAppToast(context, 'Lead saved.'), child: const Text('Ping'));
        }),
      ),
    ));
    await tester.tap(find.text('Ping'));
    await tester.pump();
    expect(find.text('Lead saved.'), findsOneWidget);
    final toast = tester.getRect(find.text('Lead saved.'));
    final screen = tester.getSize(find.byType(MaterialApp));
    expect(toast.top, lessThan(80));
    expect(toast.right, greaterThan(screen.width * 0.55));
    await tester.pump(const Duration(seconds: 5));
    expect(find.text('Lead saved.'), findsNothing);
  });
}
