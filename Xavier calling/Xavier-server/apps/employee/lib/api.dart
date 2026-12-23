import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

String defaultHost() {
  if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
    return const String.fromEnvironment('XAVIER_API_URL', defaultValue: 'http://192.168.29.110:8010');
  }
  return const String.fromEnvironment('XAVIER_API_URL', defaultValue: 'http://127.0.0.1:8010');
}

class UnauthorizedException implements Exception {
  const UnauthorizedException([this.message = 'Session expired. Please sign in again.']);
  final String message;

  @override
  String toString() => message;
}

class Api {
  Api._();
  static final Api I = Api._();

  static const _timeout = Duration(seconds: 12);

  String host = defaultHost();
  String? token;
  String? userName;
  String? avatarUrl;
  final ValueNotifier<String?> nameNotifier = ValueNotifier<String?>(null);
  final ValueNotifier<String?> avatarNotifier = ValueNotifier<String?>(null);
  VoidCallback? onUnauthorized;
  bool _handlingUnauthorized = false;

  String? resolveUrl(String? raw) {
    final trimmed = raw?.trim() ?? '';
    if (trimmed.isEmpty) return null;
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
      return trimmed;
    }
    final normalized = trimmed.startsWith('/') ? trimmed : '/$trimmed';
    return '$host$normalized';
  }

  Future<void> load() async {
    final prefs = await SharedPreferences.getInstance();
    token = prefs.getString('token');
    userName = prefs.getString('userName');
    avatarUrl = prefs.getString('avatarUrl');
    nameNotifier.value = userName;
    avatarNotifier.value = avatarUrl;
    host = prefs.getString('host') ?? defaultHost();
  }

  Future<void> setHost(String value) async {
    final cleaned = value.trim().replaceAll(RegExp(r'/+$'), '');
    if (cleaned.isEmpty) return;
    host = cleaned;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('host', host);
  }

  Future<void> save({bool remember = true}) async {
    final prefs = await SharedPreferences.getInstance();
    if (token == null || !remember) {
      await prefs.remove('token');
      await prefs.remove('userName');
      await prefs.remove('avatarUrl');
    } else {
      await prefs.setString('token', token!);
      if (userName != null && userName!.trim().isNotEmpty) {
        await prefs.setString('userName', userName!.trim());
      }
      if (avatarUrl != null && avatarUrl!.trim().isNotEmpty) {
        await prefs.setString('avatarUrl', avatarUrl!.trim());
      } else {
        await prefs.remove('avatarUrl');
      }
    }
    await prefs.setString('host', host);
  }

  Future<void> setUserName(String? value) async {
    final cleaned = value?.trim() ?? '';
    final normalized = cleaned.isEmpty ? null : cleaned;
    userName = normalized;
    nameNotifier.value = normalized;
    try {
      final prefs = await SharedPreferences.getInstance();
      if (token != null && normalized != null) {
        await prefs.setString('userName', normalized);
      } else {
        await prefs.remove('userName');
      }
    } catch (_) {}
  }

  Future<void> setAvatarUrl(String? value) async {
    final cleaned = value?.trim() ?? '';
    final normalized = cleaned.isEmpty ? null : cleaned;
    avatarUrl = normalized;
    avatarNotifier.value = normalized;
    try {
      final prefs = await SharedPreferences.getInstance();
      if (token != null && normalized != null) {
        await prefs.setString('avatarUrl', normalized);
      } else {
        await prefs.remove('avatarUrl');
      }
    } catch (_) {}
  }

  Future<void> clearSession() async {
    token = null;
    userName = null;
    avatarUrl = null;
    nameNotifier.value = null;
    avatarNotifier.value = null;
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('token');
      await prefs.remove('userName');
      await prefs.remove('avatarUrl');
    } catch (_) {}
  }

  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) async {
    final http.Response response;
    try {
      response = await http
          .post(
            Uri.parse('$host/api$path'),
            headers: {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
              if (token != null) 'Authorization': 'Bearer $token',
            },
            body: jsonEncode(body ?? {}),
          )
          .timeout(_timeout);
    } on TimeoutException {
      throw 'Desk server timed out. Check Wi-Fi or Server URL.';
    } catch (_) {
      throw 'Cannot reach Desk server. Check Wi-Fi or Server URL.';
    }
    return _read(response, path: path);
  }

  Future<Map<String, dynamic>> get(String path) async {
    final http.Response response;
    try {
      response = await http
          .get(
            Uri.parse('$host/api$path'),
            headers: {
              'Accept': 'application/json',
              if (token != null) 'Authorization': 'Bearer $token',
            },
          )
          .timeout(_timeout);
    } on TimeoutException {
      throw 'Desk server timed out. Check Wi-Fi or Server URL.';
    } catch (_) {
      throw 'Cannot reach Desk server. Check Wi-Fi or Server URL.';
    }
    return _read(response, path: path);
  }

  Future<Map<String, dynamic>> delete(String path) async {
    final http.Response response;
    try {
      response = await http
          .delete(
            Uri.parse('$host/api$path'),
            headers: {
              'Accept': 'application/json',
              if (token != null) 'Authorization': 'Bearer $token',
            },
          )
          .timeout(_timeout);
    } on TimeoutException {
      throw 'Desk server timed out. Check Wi-Fi or Server URL.';
    } catch (_) {
      throw 'Cannot reach Desk server. Check Wi-Fi or Server URL.';
    }
    return _read(response, path: path);
  }

  Map<String, dynamic> _read(http.Response response, {required String path}) {
    final Map<String, dynamic> decoded;
    try {
      final parsed = jsonDecode(response.body);
      if (parsed is! Map<String, dynamic>) {
        throw 'Unexpected response from Desk server.';
      }
      decoded = parsed;
    } catch (e) {
      if (e is String) rethrow;
      if (response.statusCode == 401 && path != '/login') {
        _triggerUnauthorized();
        throw const UnauthorizedException();
      }
      throw 'Unexpected response from Desk server.';
    }

    if (response.statusCode == 401 && path != '/login') {
      _triggerUnauthorized();
      throw const UnauthorizedException();
    }
    if (response.statusCode >= 400) {
      throw decoded['error']?.toString() ?? decoded['message']?.toString() ?? 'Request failed';
    }
    if (path == '/home' || path == '/me' || path == '/profile' || path == '/profile/photo') {
      final loadedName = decoded['name']?.toString().trim() ?? '';
      if (loadedName.isNotEmpty && loadedName != userName) {
        userName = loadedName;
        nameNotifier.value = loadedName;
        unawaited(_persistName(loadedName));
      }
      if (decoded.containsKey('avatarUrl')) {
        unawaited(setAvatarUrl(decoded['avatarUrl']?.toString()));
      }
    }
    return decoded;
  }

  Future<void> _persistName(String value) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      if (token != null) await prefs.setString('userName', value);
    } catch (_) {}
  }

  void _triggerUnauthorized() {
    unawaited(clearSession());
    if (_handlingUnauthorized) return;
    _handlingUnauthorized = true;
    scheduleMicrotask(() {
      try {
        onUnauthorized?.call();
      } finally {
        Future.delayed(const Duration(seconds: 2), () => _handlingUnauthorized = false);
      }
    });
  }
}
