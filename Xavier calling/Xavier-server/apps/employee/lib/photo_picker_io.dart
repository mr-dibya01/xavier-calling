import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

import 'photo_picker.dart';

const _channel = MethodChannel('com.xavier.employee_app/media');

Future<Uint8List?> pickProfilePhoto(PhotoSource source) async {
  if (kIsWeb || defaultTargetPlatform != TargetPlatform.android) {
    throw 'Photo selection is supported on Android devices and Web.';
  }
  try {
    final result = await _channel.invokeMethod<Uint8List>('pickPhoto', {
      'source': source == PhotoSource.camera ? 'camera' : 'gallery',
    });
    if (result == null || result.isEmpty) return null;
    return result;
  } on PlatformException catch (e) {
    throw e.message ?? 'Could not pick photo.';
  }
}
