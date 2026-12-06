import 'dart:typed_data';

import 'package:flutter/services.dart' show MethodChannel, MissingPluginException, PlatformException;

/// A file the person chose. Bytes stay in memory only until uploaded.
class PickedDocument {
  const PickedDocument({required this.name, required this.mime, required this.bytes});

  PickedDocument.fromList({required this.name, required this.mime, required List<int> data}) : bytes = Uint8List.fromList(data);

  final String name;
  final String mime;
  final Uint8List bytes;
}

class PickerException implements Exception {
  PickerException(this.code);

  /// too_large, unavailable, read_failed, busy
  final String code;
}

/// Opens the system file chooser (Android: MainActivity.kt). Tests replace it with a fake.
abstract class DocumentPicker {
  static const allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

  /// null when the person cancelled.
  Future<PickedDocument?> pick({required int maxBytes});
}

class NativeDocumentPicker implements DocumentPicker {
  static const _channel = MethodChannel('lk.ironworks/files');

  @override
  Future<PickedDocument?> pick({required int maxBytes}) async {
    try {
      final res = await _channel.invokeMapMethod<String, Object?>('pickDocument', {'maxBytes': maxBytes});
      if (res == null) {
        return null;
      }
      final bytes = res['bytes'];
      if (bytes is! Uint8List) {
        throw PickerException('read_failed');
      }
      return PickedDocument(name: (res['name'] as String?) ?? 'document', mime: (res['mime'] as String?) ?? '', bytes: bytes);
    } on PlatformException catch (e) {
      throw PickerException(e.code);
    } on MissingPluginException {
      throw PickerException('unavailable');
    }
  }
}
