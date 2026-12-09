import 'dart:convert';
import 'dart:io';

import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';

/// A 1x1 red pixel PNG, base64-encoded — enough for Image.file to actually
/// decode it, unlike an empty or made-up byte list.
const _tinyPngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

/// Stands in for the real image picker plugin in widget tests. Writes the
/// tiny PNG above to a real temp file (not an in-memory XFile) so a screen
/// that previews the picked photo with Image.file can decode it for real.
class FakeImagePicker extends ImagePickerPlatform {
  @override
  Future<XFile?> getImageFromSource({
    required ImageSource source,
    ImagePickerOptions options = const ImagePickerOptions(),
  }) async {
    // Synchronous I/O only — real (awaited) file I/O never resolves inside
    // a widget test's fake-async clock unless wrapped in tester.runAsync(),
    // which callers of the image picker have no reason to know to do.
    final bytes = base64Decode(_tinyPngBase64);
    final dir = Directory.systemTemp.createTempSync('fake_image_picker');
    final file = File('${dir.path}/picked.png');
    file.writeAsBytesSync(bytes);
    // XFile.fromData caches the bytes so readAsBytes() (called when the form
    // is submitted) returns them synchronously instead of re-reading the
    // file for real — the same async-I/O-in-a-fake-async-zone problem as
    // above, one call later.
    return XFile.fromData(bytes, path: file.path, name: 'picked.png', mimeType: 'image/png');
  }
}
