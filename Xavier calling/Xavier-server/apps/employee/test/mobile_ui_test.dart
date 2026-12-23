import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:employee_app/home_page.dart';
import 'package:employee_app/lead_page.dart';
import 'package:employee_app/login_page.dart';
import 'package:employee_app/nav.dart';
import 'package:employee_app/profile_page.dart';
import 'package:employee_app/shell.dart';
import 'package:employee_app/widgets.dart';

void main() {
  for (final size in [
    const Size(320, 640),
    const Size(390, 844),
    const Size(430, 932),
  ]) {
    testWidgets('Mobile sign-in and keyboard at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);
      await tester.pumpWidget(const MaterialApp(home: LoginPage()));
      final button = find.text('Sign In');
      expect(tester.getBottomRight(button).dy, lessThan(size.height));
      expect(tester.takeException(), isNull);
      await tester.tap(find.byTooltip('Show password'));
      await tester.pump();
      expect(find.byTooltip('Hide password'), findsOneWidget);
      tester.view.viewInsets = const FakeViewPadding(bottom: 284);
      await tester.pump();
      await tester.ensureVisible(button);
      await tester.pump();
      expect(button.hitTestable(), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('Student row with 1-tap dial and navigation fit a narrow screen', (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 640);
    addTearDown(tester.view.reset);
    int selected = 0;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: const LeadRow(
            lead: {
              'id': 'lead_1',
              'name': 'A student with a long family name',
              'course': 'Hospitality and Tourism',
              'phone': '9876543210',
              'city': 'Bhubaneswar',
              'source': 'WhatsApp',
              'hot': true,
            },
          ),
          bottomNavigationBar: DeskBar(index: 0, onSelect: (i) => selected = i),
        ),
      ),
    );
    expect(find.byTooltip('Call with AI'), findsOneWidget);
    expect(find.byTooltip('Phone call via SIM'), findsOneWidget);
    await tester.tap(find.text('Follow-up'));
    expect(selected, 3);
    expect(tester.takeException(), isNull);
  });

  for (final size in [const Size(320, 640), const Size(390, 844), const Size(430, 932)]) {
    testWidgets('Mobile home calling hub renders cleanly at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      int tabIndex = 0;
      String filter = 'open';
      await tester.pumpWidget(
        MaterialApp(
          home: DeskNav(
            index: tabIndex,
            select: (i) => tabIndex = i,
            leadsFilter: filter,
            setLeadsFilter: (v) => filter = v,
            child: const Scaffold(
              body: HomePage(
                initialData: {
                  'name': 'Meera Das',
                  'openLeads': 6,
                  'hot': 2,
                  'history': 1,
                  'followUps': 5,
                  'overdue': 3,
                  'dueToday': 2,
                  'aiCalls': 4,
                  'nextFollowUps': [
                    {
                      'id': 'fu1',
                      'leadId': 'l1',
                      'name': 'Ritesh Kumar',
                      'phone': '9876543210',
                      'city': 'ମୁଁ ଭୁବନେଶ୍ୱରରୁ କହୁଛି',
                      'course': 'Bachelor of Hotel Management',
                      'hot': true,
                      'reason': 'Requested fee structure callback',
                      'dueAt': '18 Dec 2026, 05:00 PM',
                      'overdue': true,
                    },
                  ],
                  'fresh': [
                    {
                      'id': 'l2',
                      'name': 'Ritesh',
                      'phone': '9000011111',
                      'course': 'Bachelor of Hotel Management',
                      'status': 'NEW',
                      'createdAt': '27 Oct 2026, 10:00 AM',
                    },
                  ],
                  'recentLeads': [],
                },
              ),
            ),
          ),
        ),
      );
      await tester.pump();
      expect(find.text('Meera Das'), findsOneWidget);
      expect(find.text('Walk-in'), findsOneWidget);
      expect(find.text('Phone Call'), findsOneWidget);
      expect(find.text('Call with AI'), findsOneWidget);
      expect(find.textContaining('Bhubaneswar'), findsOneWidget);
      expect(find.textContaining('ମୁଁ'), findsNothing);
      expect(find.text('4 Calls'), findsOneWidget);
      final listScroll = find.byType(Scrollable).first;
      await tester.scrollUntilVisible(find.text('Due callbacks'), 200, scrollable: listScroll);
      expect(find.text('Due callbacks'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Waiting students'), 200, scrollable: listScroll);
      expect(find.text('Waiting students'), findsOneWidget);
      expect(find.text('Ritesh'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  for (final size in [const Size(320, 640), const Size(390, 844)]) {
    testWidgets('Shell top navbar, notifications, and profile sheets at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        const MaterialApp(
          home: Shell(
            initialHome: {
              'name': 'Meera Das',
              'openLeads': 6,
              'hot': 2,
              'history': 1,
              'followUps': 5,
              'overdue': 3,
              'dueToday': 2,
              'aiCalls': 4,
              'nextFollowUps': [
                {
                  'id': 'fu1',
                  'leadId': 'l1',
                  'name': 'Ritesh Kumar',
                  'phone': '9876543210',
                  'reason': 'Requested fee structure callback',
                  'dueAt': '18 Dec 2026, 05:00 PM',
                  'overdue': true,
                },
              ],
              'fresh': [
                {
                  'id': 'l2',
                  'name': 'Ritesh',
                  'phone': '9000011111',
                  'course': 'Bachelor of Hotel Management',
                  'status': 'NEW',
                  'createdAt': '27 Oct 2026, 10:00 AM',
                },
              ],
              'recentLeads': [],
            },
          ),
        ),
      );
      await tester.pump();
      expect(find.bySemanticsLabel('Xavier College of Hotel Management'), findsOneWidget);
      expect(find.byTooltip('Notifications'), findsOneWidget);
      expect(find.byTooltip('Profile'), findsOneWidget);
      expect(tester.getCenter(find.byTooltip('Profile')).dx, greaterThan(size.width * 0.75));
      expect(tester.takeException(), isNull);

      await tester.tap(find.byTooltip('Notifications'));
      await tester.pumpAndSettle();
      expect(find.text('Notifications'), findsOneWidget);
      Navigator.pop(tester.element(find.text('Notifications')));
      await tester.pumpAndSettle();

      await tester.tap(find.byTooltip('Profile'));
      await tester.pumpAndSettle();
      expect(find.text('My Profile'), findsOneWidget);
      expect(find.text('ACCOUNT DETAILS'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  for (final size in [const Size(320, 640), const Size(390, 844)]) {
    testWidgets('Full ProfilePage renders account, campus, and app settings at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        const MaterialApp(
          home: ProfilePage(
            skipInitialFetch: true,
            initialSummary: {
              'name': 'Meera Das',
              'openLeads': 2,
              'hot': 1,
              'followUps': 5,
              'aiCalls': 75,
            },
            initialProfile: {
              'id': 'u1',
              'name': 'Meera Das',
              'email': 'counsellor@college.local',
              'role': 'employee',
              'roleLabel': 'Admissions Counsellor',
              'approved': true,
              'counsellorId': 'counsellor_meera',
              'phone': '+919900000001',
              'available': true,
              'joinedAt': '17 Oct 2026, 07:01 AM',
              'college': 'Xavier Hotel Management',
              'campus': 'Bhubaneswar',
              'intake': '2026-27',
              'callingWindow': '24 hours IST',
            },
          ),
        ),
      );
      await tester.pump();
      expect(find.text('My Profile'), findsOneWidget);
      expect(find.byTooltip('Refresh profile'), findsNothing);
      expect(find.text('Meera Das'), findsNWidgets(2));
      expect(find.text('Duty Status · Active'), findsOneWidget);
      expect(find.text('counsellor@college.local'), findsOneWidget);
      expect(find.text('+91 99000 00001'), findsOneWidget);
      final listScroll = find.byType(Scrollable).first;
      await tester.scrollUntilVisible(find.text('Recent Call Activity'), 200, scrollable: listScroll);
      expect(find.text('Recent Call Activity'), findsOneWidget);
      expect(find.text('Desk Server URL'), findsNothing);
      await tester.scrollUntilVisible(find.text('Sign out'), 200, scrollable: listScroll);
      expect(find.text('Sign out'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  for (final size in [const Size(320, 640), const Size(390, 844)]) {
    testWidgets('Student profile shows Profile, Activity with calls, and Notes at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        MaterialApp(
          home: LeadPage(
            id: 'l1',
            initialLead: {
              'id': 'l1',
              'name': 'Ritesh Kumar',
              'phone': '8895165165',
              'city': 'Bhubaneswar',
              'course': 'Bachelor of Hotel Management',
              'status': 'INTERESTED',
              'score': 'HOT',
              'hot': true,
              'source': 'WhatsApp',
              'consent': true,
              'yours': true,
              'createdAt': '17 Oct 2026, 10:00 AM',
              'followUps': [
                {
                  'id': 'fu1',
                  'reason': 'Share scholarship brochure',
                  'status': 'PENDING',
                  'dueAt': '20 Dec 2026, 11:00 AM',
                },
              ],
              'calls': [
                {
                  'id': 'c1',
                  'direction': 'OUTBOUND',
                  'status': 'COMPLETED',
                  'outcome': 'ANSWERED',
                  'when': '18 Dec 2026, 04:15 PM',
                },
              ],
              'notes': [
                {
                  'id': 'n1',
                  'body': 'Interested in BHM campus visit next week.',
                  'when': '18 Dec 2026, 04:20 PM',
                },
              ],
            },
          ),
        ),
      );
      await tester.pump();
      expect(find.text('Ritesh Kumar'), findsOneWidget);
      expect(find.text('Call with AI'), findsOneWidget);
      expect(find.text('Phone Call'), findsOneWidget);
      expect(find.text('Profile'), findsOneWidget);
      expect(find.text('Activity (2)'), findsOneWidget);
      expect(find.text('Notes (1)'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.text('Activity (2)'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(
        find.text('VOICE CALL HISTORY'),
        150,
        scrollable: find.byType(Scrollable).last,
      );
      expect(find.text('VOICE CALL HISTORY'), findsOneWidget);
      expect(find.text('Outgoing Call'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('Phone Call invokes Android SIM channel and Call with AI prompts cleanly', (tester) async {
    debugDefaultTargetPlatformOverride = TargetPlatform.android;
    const channel = MethodChannel('com.xavier.employee_app/phone');
    final recordedCalls = <MethodCall>[];
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(channel, (call) async {
      recordedCalls.add(call);
      return 'called';
    });
    addTearDown(() {
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(channel, null);
      debugDefaultTargetPlatformOverride = null;
    });

    await tester.pumpWidget(
      const MaterialApp(
        home: LeadPage(
          id: 'l1',
          initialLead: {
            'id': 'l1',
            'name': 'Ritesh Kumar',
            'phone': '8895165165',
            'city': 'Bhubaneswar',
            'course': 'Diploma in Hotel Management',
            'status': 'INTERESTED',
            'score': 'HOT',
            'hot': true,
            'consent': true,
            'followUps': [],
            'calls': [],
            'notes': [],
          },
        ),
      ),
    );
    await tester.pump();

    await tester.tap(find.text('Phone Call'));
    await tester.pump();
    expect(recordedCalls, hasLength(1));
    expect(recordedCalls.single.method, 'placeSimCall');
    expect(recordedCalls.single.arguments, {'phone': '+918895165165'});

    await tester.tap(find.text('Call with AI'));
    await tester.pumpAndSettle();
    expect(find.text('Start Call with AI?'), findsOneWidget);
    expect(find.text('Start AI Call'), findsOneWidget);
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    // Advance past toast timer cleanly
    await tester.pump(const Duration(seconds: 5));
    expect(tester.takeException(), isNull);
  });

  testWidgets('ConnectionRetryCard renders server URL recovery cleanly at 320px', (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 640);
    addTearDown(tester.view.reset);

    var retried = false;
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: ConnectionRetryCard(
            message: 'Cannot reach Desk server. Check Wi-Fi or Server URL.',
            onRetry: () => retried = true,
          ),
        ),
      ),
    );
    await tester.pump();
    expect(find.text('Connection interrupted'), findsOneWidget);
    expect(find.text('Server URL'), findsOneWidget);
    expect(find.text('Try again'), findsOneWidget);
    await tester.tap(find.text('Try again'));
    expect(retried, isTrue);
    expect(tester.takeException(), isNull);
  });

  for (final size in [const Size(320, 640), const Size(390, 844)]) {
    testWidgets('Profile photo upload sheet, full unclipped details, and edit modal at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(
        const MaterialApp(
          home: ProfilePage(
            skipInitialFetch: true,
            initialSummary: {
              'name': 'Meera Das',
              'openLeads': 2,
              'hot': 1,
              'followUps': 5,
              'aiCalls': 76,
            },
            initialProfile: {
              'id': 'u1',
              'name': 'Meera Das',
              'email': 'counsellor@college.local',
              'role': 'employee',
              'roleLabel': 'Admissions Counsellor',
              'approved': true,
              'counsellorId': 'counsellor_meera',
              'phone': '+919900000001',
              'available': true,
              'joinedAt': '17 Oct 2026, 07:01 AM',
              'college': 'Xavier Hotel Management',
              'campus': 'Bhubaneswar',
              'intake': '2026-27',
              'callingWindow': '24 hours IST',
            },
          ),
        ),
      );
      await tester.pump();

      expect(find.text('Admissions Counsellor · Bhubaneswar'), findsOneWidget);
      expect(find.text('Admissions Counsellor'), findsOneWidget);
      expect(find.text('Not set · Tap to upload photo'), findsOneWidget);
      expect(find.text('Add Photo'), findsOneWidget);

      await tester.tap(find.byKey(const ValueKey('hero-photo-pill')));
      await tester.pumpAndSettle();
      expect(find.text('Choose from Gallery'), findsOneWidget);
      expect(find.text('Take a Photo'), findsOneWidget);
      Navigator.pop(tester.element(find.text('Choose from Gallery')));
      await tester.pumpAndSettle();

      await tester.tap(find.byKey(const ValueKey('edit-profile-btn')));
      await tester.pumpAndSettle();
      expect(find.text('Edit Profile Details'), findsOneWidget);
      expect(find.text('Save Changes'), findsOneWidget);
      await tester.tap(find.text('Cancel'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('Profile photo sheet shows view and remove options when avatar exists', (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(390, 844);
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      const MaterialApp(
        home: ProfilePage(
          skipInitialFetch: true,
          initialSummary: {'name': 'Meera Das'},
          initialProfile: {
            'id': 'u1',
            'name': 'Meera Das',
            'email': 'counsellor@college.local',
            'role': 'employee',
            'roleLabel': 'Admissions Counsellor',
            'avatarUrl': '/api/avatars/meera_test.jpg',
            'phone': '+919900000001',
            'available': true,
          },
        ),
      ),
    );
    await tester.pump();
    expect(find.text('Change Photo'), findsOneWidget);
    expect(find.text('Custom photo active · Tap to update or view'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('profile-avatar-tap')));
    await tester.pumpAndSettle();
    expect(find.text('View Full Photo'), findsOneWidget);
    expect(find.text('Remove Photo'), findsOneWidget);
    Navigator.pop(tester.element(find.text('View Full Photo')));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
  });

  for (final size in [const Size(320, 640), const Size(390, 844)]) {
    testWidgets('LoginPage and ProfilePage navigate cleanly to Privacy Policy and Terms at $size', (tester) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);

      await tester.pumpWidget(const MaterialApp(home: LoginPage()));
      await tester.pump();

      await tester.ensureVisible(find.text('Privacy Policy'));
      await tester.tap(find.text('Privacy Policy'));
      await tester.pumpAndSettle();
      expect(find.text('1. Information We Collect'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byKey(const ValueKey('legal-tab-terms')));
      await tester.pumpAndSettle();
      expect(find.text('1. Authorised Institutional Access'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.tap(find.byTooltip('Back'));
      await tester.pumpAndSettle();
      expect(find.text('Sign In'), findsOneWidget);
      expect(tester.takeException(), isNull);

      await tester.pumpWidget(
        const MaterialApp(
          home: ProfilePage(
            skipInitialFetch: true,
            initialSummary: {'name': 'Meera Das'},
            initialProfile: {
              'id': 'u1',
              'name': 'Meera Das',
              'email': 'counsellor@college.local',
              'role': 'employee',
              'roleLabel': 'Admissions Counsellor',
              'phone': '+919900000001',
              'available': true,
            },
          ),
        ),
      );
      await tester.pump();
      final listScroll = find.byType(Scrollable).first;
      await tester.scrollUntilVisible(find.text('Terms & Conditions'), 200, scrollable: listScroll);
      await tester.ensureVisible(find.text('Terms & Conditions'));
      await tester.pumpAndSettle();
      expect(find.text('LEGAL & COMPLIANCE'), findsOneWidget);
      expect(find.text('Privacy Policy'), findsOneWidget);
      expect(find.text('Terms & Conditions'), findsOneWidget);

      await tester.tap(find.text('Terms & Conditions'));
      await tester.pumpAndSettle();
      expect(find.text('1. Authorised Institutional Access'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
}
