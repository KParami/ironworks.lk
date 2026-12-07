package lk.ironworks.ironworks_app

import android.app.Activity
import android.content.Intent
import android.net.Uri
import android.provider.OpenableColumns
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

/**
 * Document picker for private uploads (IW-017m). Uses the system file chooser (no storage permission needed),
 * returns the chosen file's bytes, type and name to Dart. Only JPEG, PNG, WebP and PDF are offered; the
 * server checks the real type and content again. Files larger than the limit are refused here to save memory.
 * Also opens https advert links in the browser (IW-071m).
 */
class MainActivity : FlutterActivity() {
    private var pending: MethodChannel.Result? = null
    private var maxBytes: Long = 20L * 1024 * 1024

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, CHANNEL).setMethodCallHandler { call, result ->
            when (call.method) {
                "pickDocument" -> {
                    if (pending != null) {
                        result.error("busy", "A file chooser is already open", null)
                        return@setMethodCallHandler
                    }
                    maxBytes = (call.argument<Number>("maxBytes") ?: maxBytes).toLong()
                    pending = result
                    val intent = Intent(Intent.ACTION_OPEN_DOCUMENT).apply {
                        addCategory(Intent.CATEGORY_OPENABLE)
                        type = "*/*"
                        putExtra(Intent.EXTRA_MIME_TYPES, MIME_TYPES)
                    }
                    try {
                        startActivityForResult(intent, REQUEST_CODE)
                    } catch (e: Exception) {
                        pending = null
                        result.error("unavailable", "No file chooser on this device", null)
                    }
                }
                "openLink" -> {
                    // Advert links (IW-071m): https only, opened in the person's browser, never inside the app.
                    val url = call.argument<String>("url")
                    val uri = url?.let { Uri.parse(it) }
                    if (uri == null || uri.scheme != "https" || uri.host.isNullOrEmpty()) {
                        result.success(false)
                        return@setMethodCallHandler
                    }
                    try {
                        startActivity(Intent(Intent.ACTION_VIEW, uri).addCategory(Intent.CATEGORY_BROWSABLE))
                        result.success(true)
                    } catch (e: Exception) {
                        result.success(false)
                    }
                }
                else -> result.notImplemented()
            }
        }
    }

    @Deprecated("FlutterActivity still delivers results here")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode != REQUEST_CODE) return
        val result = pending ?: return
        pending = null
        val uri = data?.data
        if (resultCode != Activity.RESULT_OK || uri == null) {
            result.success(null) // cancelled
            return
        }
        try {
            result.success(read(uri))
        } catch (e: TooLarge) {
            result.error("too_large", "File is larger than the limit", null)
        } catch (e: Exception) {
            result.error("read_failed", "Could not read the file", null)
        }
    }

    private class TooLarge : Exception()

    private fun read(uri: Uri): Map<String, Any?> {
        val mime = contentResolver.getType(uri) ?: "application/octet-stream"
        var name: String? = null
        var size: Long = -1
        contentResolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE), null, null, null)?.use { c ->
            if (c.moveToFirst()) {
                val n = c.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                val s = c.getColumnIndex(OpenableColumns.SIZE)
                if (n >= 0) name = c.getString(n)
                if (s >= 0 && !c.isNull(s)) size = c.getLong(s)
            }
        }
        if (size > maxBytes) throw TooLarge()
        val bytes = contentResolver.openInputStream(uri)?.use { input ->
            val out = java.io.ByteArrayOutputStream()
            val buf = ByteArray(64 * 1024)
            var total = 0L
            while (true) {
                val read = input.read(buf)
                if (read < 0) break
                total += read
                if (total > maxBytes) throw TooLarge()
                out.write(buf, 0, read)
            }
            out.toByteArray()
        } ?: throw IllegalStateException("no stream")
        return mapOf("name" to name, "mime" to mime, "bytes" to bytes)
    }

    companion object {
        private const val CHANNEL = "lk.ironworks/files"
        private const val REQUEST_CODE = 4711
        private val MIME_TYPES = arrayOf("image/jpeg", "image/png", "image/webp", "application/pdf")
    }
}
