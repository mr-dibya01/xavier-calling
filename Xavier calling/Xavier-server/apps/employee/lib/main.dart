import 'dart:async';

import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

import 'api.dart';
import 'intro_page.dart';
import 'login_page.dart';
import 'notify.dart';
import 'theme.dart';
import 'toast.dart';

export 'shell.dart' show Shell;

final GlobalKey<NavigatorState> appNavigatorKey = GlobalKey<NavigatorState>();

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  FlutterError.onError = (details) {
    FlutterError.presentError(details);
  };
  try {
    await Api.I.load().timeout(const Duration(seconds: 2));
  } catch (_) {}

  Api.I.onUnauthorized = () {
    final nav = appNavigatorKey.currentState;
    if (nav == null) return;
    nav.pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => const LoginPage()),
      (_) => false,
    );
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final ctx = appNavigatorKey.currentContext;
      if (ctx != null && ctx.mounted) {
        showAppToast(ctx, 'Session expired. Please sign in again.', error: true);
      }
    });
  };

  runApp(const EmployeeApp());
  unawaited(Future.delayed(const Duration(milliseconds: 800), () => NotificationService.I.init()));
}

class EmployeeApp extends StatelessWidget {
  const EmployeeApp({super.key});

  @override
  Widget build(BuildContext context) {
    final theme = counsellorTheme();
    return MaterialApp(
      navigatorKey: appNavigatorKey,
      title: 'Xavier Counsellor',
      debugShowCheckedModeBanner: false,
      theme: theme.copyWith(
        textTheme: GoogleFonts.plusJakartaSansTextTheme(theme.textTheme).apply(bodyColor: ink, displayColor: ink),
      ),
      builder: (context, child) {
        final content = child ?? const SizedBox.shrink();
        return phoneUI(context) ? Theme(data: phoneTheme(Theme.of(context)), child: content) : content;
      },
      home: const IntroSplashScreen(),
    );
  }
}
