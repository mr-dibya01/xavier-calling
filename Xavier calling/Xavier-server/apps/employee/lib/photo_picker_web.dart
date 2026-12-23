import 'dart:async';
import 'dart:convert';
import 'dart:js_interop';
import 'dart:typed_data';

import 'package:web/web.dart' as web;

import 'photo_picker.dart';

Future<Uint8List?> pickProfilePhoto(PhotoSource source) async {
  final completer = Completer<Uint8List?>();
  final input = web.HTMLInputElement()
    ..type = 'file'
    ..accept = 'image/*'
    ..style.display = 'none';
  if (source == PhotoSource.camera) {
    input.capture = 'user';
  }

  void cleanup() {
    input.remove();
  }

  input.addEventListener(
    'cancel',
    ((web.Event _) {
      cleanup();
      if (!completer.isCompleted) completer.complete(null);
    }).toJS,
  );

  input.addEventListener(
    'change',
    ((web.Event _) async {
      try {
        final files = input.files;
        if (files == null || files.length == 0) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }
        final file = files.item(0);
        if (file == null) {
          if (!completer.isCompleted) completer.complete(null);
          return;
        }
        final bytes = await _resizeImageFile(file);
        if (!completer.isCompleted) completer.complete(bytes);
      } catch (e) {
        if (!completer.isCompleted) completer.completeError(e.toString());
      } finally {
        cleanup();
      }
    }).toJS,
  );

  web.document.body?.appendChild(input);
  input.click();
  return completer.future;
}

Future<Uint8List> _resizeImageFile(web.File file) async {
  final objectUrl = web.URL.createObjectURL(file);
  final img = web.HTMLImageElement();
  final loadCompleter = Completer<void>();

  img.addEventListener(
    'load',
    ((web.Event _) {
      if (!loadCompleter.isCompleted) loadCompleter.complete();
    }).toJS,
  );
  img.addEventListener(
    'error',
    ((web.Event _) {
      if (!loadCompleter.isCompleted) {
        loadCompleter.completeError('Could not read the selected image.');
      }
    }).toJS,
  );

  img.src = objectUrl;
  try {
    await loadCompleter.future;
    final srcW = img.naturalWidth;
    final srcH = img.naturalHeight;
    if (srcW <= 0 || srcH <= 0) {
      throw 'Selected file is not a valid image.';
    }
    const maxDim = 512;
    final largest = srcW > srcH ? srcW : srcH;
    final scale = largest > maxDim ? maxDim / largest : 1.0;
    final targetW = (srcW * scale).round().clamp(1, maxDim);
    final targetH = (srcH * scale).round().clamp(1, maxDim);

    final canvas = web.HTMLCanvasElement()
      ..width = targetW
      ..height = targetH;
    final ctx = canvas.getContext('2d') as web.CanvasRenderingContext2D?;
    if (ctx == null) {
      throw 'Canvas image processing is unavailable.';
    }
    ctx.drawImage(img, 0, 0, targetW.toDouble(), targetH.toDouble());
    final dataUrl = canvas.toDataURL('image/jpeg', 0.85.toJS);
    final comma = dataUrl.indexOf(',');
    if (comma < 0) {
      throw 'Could not encode profile photo.';
    }
    return base64Decode(dataUrl.substring(comma + 1));
  } finally {
    web.URL.revokeObjectURL(objectUrl);
  }
}
