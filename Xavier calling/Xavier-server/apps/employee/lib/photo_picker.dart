import 'dart:typed_data';

import 'photo_picker_io.dart'
    if (dart.library.js_interop) 'photo_picker_web.dart'
    as impl;

enum PhotoSource { gallery, camera }

Future<Uint8List?> pickProfilePhoto(PhotoSource source) => impl.pickProfilePhoto(source);
