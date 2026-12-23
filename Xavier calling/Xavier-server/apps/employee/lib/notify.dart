import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:workmanager/workmanager.dart';

const _channelId = 'xavier_desk_alerts';
const _channelName = 'Xavier Admissions Alerts';
const _channelDesc = 'Instant notifications for new student leads, AI calls & follow-ups';
const _bgTaskName = 'xavier_desk_bg_sync';
const _seenKey = 'notify_seen_ids';

@pragma('vm:entry-point')
void xavierBackgroundDispatcher() {
  Workmanager().executeTask((task, inputData) async {
    try {
      WidgetsFlutterBinding.ensureInitialized();
      final prefs = await SharedPreferences.getInstance();
      final token = prefs.getString('token');
      final host = prefs.getString('host');
      if (token == null || token.isEmpty || host == null || host.isEmpty) {
        return true;
      }
      final resp = await http.get(
        Uri.parse('$host/api/home'),
        headers: {'Accept': 'application/json', 'Authorization': 'Bearer $token'},
      );
      if (resp.statusCode >= 400) return true;
      final decoded = jsonDecode(resp.body);
      if (decoded is! Map<String, dynamic>) return true;

      await NotificationService.I.init();
      await NotificationService.I.checkAlertsFromHome(decoded, seedOnly: false);
    } catch (_) {}
    return true;
  });
}

class NotificationService {
  NotificationService._();
  static final NotificationService I = NotificationService._();

  final FlutterLocalNotificationsPlugin _plugin = FlutterLocalNotificationsPlugin();
  final ValueNotifier<bool> permissionGranted = ValueNotifier<bool>(false);

  bool _initialized = false;
  bool _permissionAsked = false;

  Future<void> init() async {
    if (_initialized) return;
    _initialized = true;
    try {
      const settings = InitializationSettings(
        android: AndroidInitializationSettings('@mipmap/ic_launcher'),
        iOS: DarwinInitializationSettings(
          requestAlertPermission: false,
          requestBadgePermission: false,
          requestSoundPermission: false,
        ),
      );
      await _plugin.initialize(settings: settings);

      if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
        const channel = AndroidNotificationChannel(
          _channelId,
          _channelName,
          description: _channelDesc,
          importance: Importance.max,
          playSound: true,
          enableVibration: true,
        );
        await _plugin
            .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
            ?.createNotificationChannel(channel);

        try {
          await Workmanager().initialize(xavierBackgroundDispatcher);
          await Workmanager().registerPeriodicTask(
            _bgTaskName,
            _bgTaskName,
            frequency: const Duration(minutes: 15),
            constraints: Constraints(networkType: NetworkType.connected),
            existingWorkPolicy: ExistingPeriodicWorkPolicy.keep,
          );
        } catch (_) {}
      }

      await refreshPermissionStatus();
    } catch (_) {}
  }

  Future<bool> refreshPermissionStatus() async {
    try {
      if (kIsWeb) {
        final webPlugin = _plugin.resolvePlatformSpecificImplementation<WebFlutterLocalNotificationsPlugin>();
        final granted = webPlugin?.permissionStatus == WebNotificationPermission.granted;
        permissionGranted.value = granted;
        return granted;
      }
      if (defaultTargetPlatform == TargetPlatform.android) {
        final enabled = await _plugin
            .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>()
            ?.areNotificationsEnabled();
        final granted = enabled ?? false;
        permissionGranted.value = granted;
        return granted;
      }
    } catch (_) {}
    return permissionGranted.value;
  }

  Future<bool> requestPermission({bool interactive = false}) async {
    await init();
    if (_permissionAsked && !interactive) {
      return permissionGranted.value;
    }
    _permissionAsked = true;
    try {
      bool granted = permissionGranted.value;
      if (kIsWeb) {
        final webPlugin = _plugin.resolvePlatformSpecificImplementation<WebFlutterLocalNotificationsPlugin>();
        granted = (await webPlugin?.requestNotificationsPermission()) ?? false;
      } else if (defaultTargetPlatform == TargetPlatform.android) {
        final androidPlugin = _plugin.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
        granted = (await androidPlugin?.requestNotificationsPermission()) ?? false;
      } else if (defaultTargetPlatform == TargetPlatform.iOS) {
        final iosPlugin = _plugin.resolvePlatformSpecificImplementation<IOSFlutterLocalNotificationsPlugin>();
        granted = (await iosPlugin?.requestPermissions(alert: true, badge: true, sound: true)) ?? false;
      }
      permissionGranted.value = granted;
      return granted;
    } catch (_) {
      return permissionGranted.value;
    }
  }

  Future<void> showLockscreenAlert({
    required int id,
    required String title,
    required String body,
    String? payload,
  }) async {
    await init();
    if (!permissionGranted.value) {
      final ok = await refreshPermissionStatus();
      if (!ok) return;
    }
    try {
      const androidDetails = AndroidNotificationDetails(
        _channelId,
        _channelName,
        channelDescription: _channelDesc,
        importance: Importance.max,
        priority: Priority.high,
        visibility: NotificationVisibility.public,
        category: AndroidNotificationCategory.message,
        playSound: true,
        enableVibration: true,
        fullScreenIntent: false,
      );
      const iosDetails = DarwinNotificationDetails(
        presentAlert: true,
        presentBadge: true,
        presentSound: true,
      );
      const details = NotificationDetails(android: androidDetails, iOS: iosDetails);
      await _plugin.show(id: id, title: title, body: body, notificationDetails: details, payload: payload);
    } catch (_) {}
  }

  Future<void> sendTestAlert() async {
    final granted = await requestPermission(interactive: true);
    if (!granted) return;
    await showLockscreenAlert(
      id: 9001,
      title: 'Xavier Admissions Alerts Active',
      body: 'New student enquiries & callback reminders will appear here.',
    );
  }

  Future<void> checkAlertsFromHome(Map<String, dynamic> home, {bool seedOnly = false}) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final seen = (prefs.getStringList(_seenKey) ?? const []).toSet();
      final fresh = (home['fresh'] as List? ?? []).whereType<Map>().toList();
      final followUps = (home['nextFollowUps'] as List? ?? []).whereType<Map>().toList();

      final currentIds = <String>[];
      final alerts = <(int, String, String, String?)>[];

      for (final item in fresh) {
        final key = 'lead:${item['id']}';
        currentIds.add(key);
        if (!seen.contains(key)) {
          final name = (item['name'] ?? '').toString().trim();
          final course = (item['course'] ?? '').toString().trim();
          alerts.add((
            key.hashCode & 0x7FFFFFFF,
            name.isEmpty ? 'New Student Enquiry' : 'New Lead: $name',
            course.isNotEmpty ? 'Interested in $course · Tap to call' : 'New enquiry added to Admissions Desk',
            item['id']?.toString(),
          ));
        }
      }

      for (final fu in followUps) {
        if (fu['overdue'] == true) {
          final key = 'fu:${fu['id']}';
          currentIds.add(key);
          if (!seen.contains(key)) {
            final name = (fu['name'] ?? '').toString().trim();
            final reason = (fu['reason'] ?? '').toString().trim();
            alerts.add((
              key.hashCode & 0x7FFFFFFF,
              'Follow-up Overdue: ${name.isEmpty ? 'Student' : name}',
              reason.isEmpty ? 'Callback scheduled on Admissions Desk' : reason,
              fu['leadId']?.toString(),
            ));
          }
        }
      }

      final merged = {...seen, ...currentIds}.take(60).toList();
      await prefs.setStringList(_seenKey, merged);

      if (seedOnly || !permissionGranted.value) return;
      for (final (id, title, body, payload) in alerts.take(2)) {
        await showLockscreenAlert(id: id, title: title, body: body, payload: payload);
      }
    } catch (_) {}
  }
}
