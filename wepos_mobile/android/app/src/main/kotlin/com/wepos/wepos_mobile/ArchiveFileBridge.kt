package com.wepos.wepos_mobile

import android.app.Activity
import android.content.Intent
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodChannel
import java.io.ByteArrayOutputStream
import java.util.concurrent.Executors

/** User-selected SAF document, ciphertext only. No broad storage permission. */
class ArchiveFileBridge(private val activity: Activity) {
    private val worker = Executors.newSingleThreadExecutor()
    private var pending: MethodChannel.Result? = null
    private var encrypted: String? = null
    private val exportCode = 38271
    private val importCode = 38272
    private val maxBytes = 16500000
    fun register(messenger: BinaryMessenger) {
        MethodChannel(messenger, "wepos/archive-file").setMethodCallHandler { call, result ->
            if (pending != null) { result.error("BUSY", "Pemilih arsip sedang aktif", null); return@setMethodCallHandler }
            try {
                val intent = when (call.method) {
                    "save" -> {
                        val bundle = call.argument<String>("bundle") ?: throw IllegalArgumentException()
                        if (!valid(bundle)) throw IllegalArgumentException()
                        encrypted = bundle
                        Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE)
                            .setType("application/octet-stream").putExtra(Intent.EXTRA_TITLE, "wepos-recovery.wa2")
                    }
                    "open" -> Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
                    else -> { result.notImplemented(); return@setMethodCallHandler }
                }
                pending = result
                activity.startActivityForResult(intent, if (call.method == "save") exportCode else importCode)
            } catch (_: Exception) {
                pending = null; encrypted = null
                result.error("ARCHIVE_FILE", "Pemilih arsip tidak tersedia", null)
            }
        }
    }
    private fun valid(bundle: String): Boolean = bundle.length <= maxBytes &&
        (bundle.startsWith("WA2:") || bundle.startsWith("WA1:") || bundle.startsWith("WP1:")) &&
        bundle.all { it.code in 32..126 }

    fun onResult(code: Int, status: Int, data: Intent?): Boolean {
        if (code != exportCode && code != importCode) return false
        val result = pending ?: return true
        val bundle = encrypted
        encrypted = null
        val uri = data?.data
        if (status != Activity.RESULT_OK || uri == null) {
            pending = null; result.success(null); return true
        }
        try {
            worker.execute {
                try {
                    val output: Any = if (code == exportCode) {
                        if (bundle == null || !valid(bundle)) throw IllegalArgumentException()
                        activity.contentResolver.openOutputStream(uri, "wt")?.use { stream ->
                            stream.write(bundle.toByteArray(Charsets.US_ASCII)); stream.flush()
                        } ?: throw IllegalStateException()
                        true
                    } else {
                        activity.contentResolver.openInputStream(uri)?.use { stream ->
                            val buffer = ByteArray(65536); val out = ByteArrayOutputStream()
                            while (true) {
                                val n = stream.read(buffer); if (n < 0) break
                                if (n == 0) throw IllegalStateException()
                                if (n > maxBytes - out.size()) throw IllegalArgumentException()
                                out.write(buffer, 0, n)
                            }
                            val text = out.toString("US-ASCII")
                            if (!valid(text)) throw IllegalArgumentException()
                            text
                        } ?: throw IllegalStateException()
                    }
                    activity.runOnUiThread { if (pending === result) { pending = null; result.success(output) } }
                } catch (_: Exception) {
                    activity.runOnUiThread { if (pending === result) { pending = null; result.error("ARCHIVE_FILE", "Arsip tidak dapat dibaca atau ditulis lengkap", null) } }
                }
            }
        } catch (_: Exception) { pending = null; result.error("ARCHIVE_FILE", "Pemilih arsip ditutup", null) }
        return true
    }
    fun close() {
        val result = pending; pending = null; encrypted = null
        result?.error("ARCHIVE_FILE", "Pemilih arsip ditutup", null)
        worker.shutdownNow()
    }
}
