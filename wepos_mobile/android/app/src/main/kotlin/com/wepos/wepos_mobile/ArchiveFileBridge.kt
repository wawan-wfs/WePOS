package com.wepos.wepos_mobile

import android.app.Activity
import android.content.Intent
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodChannel
import java.io.ByteArrayOutputStream
import java.io.File
import java.util.concurrent.Executors

/** User-selected SAF document, ciphertext only. No broad storage permission. */
class ArchiveFileBridge(private val activity: Activity) {
    private val worker = Executors.newSingleThreadExecutor()
    private var pending: MethodChannel.Result? = null
    private var encrypted: String? = null
    private var streamPath: File? = null
    private var streaming = false
    private val maxStreamBytes=64L*1024*1024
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
                    "saveStream" -> {
                        val f=File(call.argument<String>("path") ?: throw IllegalArgumentException()).canonicalFile
                        if(f.parentFile!=activity.cacheDir.canonicalFile||!f.name.matches(Regex("wepos-wa3-[A-Za-z0-9-]+\\.wa3"))||!streamValid(f))throw IllegalArgumentException()
                        streamPath=f;streaming=true
                        Intent(Intent.ACTION_CREATE_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("application/octet-stream").putExtra(Intent.EXTRA_TITLE,"wepos-recovery.wa3")
                    }
                    "openStream" -> {
                        streaming=true
                        Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
                    }
                    "open" -> Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
                    else -> { result.notImplemented(); return@setMethodCallHandler }
                }
                pending = result
                activity.startActivityForResult(intent, if (call.method == "save" || call.method == "saveStream") exportCode else importCode)
            } catch (_: Exception) {
                pending = null; encrypted = null;streamPath=null;streaming=false
                result.error("ARCHIVE_FILE", "Pemilih arsip tidak tersedia", null)
            }
        }
    }
    private fun valid(bundle: String): Boolean = bundle.length <= maxBytes &&
        (bundle.startsWith("WA2:") || bundle.startsWith("WA1:") || bundle.startsWith("WP1:")) &&
        bundle.all { it.code in 32..126 }

    private fun streamValid(f:File):Boolean = f.isFile && f.length() in 5..maxStreamBytes &&
        f.inputStream().use { it.read()==87&&it.read()==65&&it.read()==51&&it.read()==58 }
    private fun copyBounded(input:java.io.InputStream,output:java.io.OutputStream) {
        val buffer=ByteArray(65536);var total=0L
        while(true){val n=input.read(buffer);if(n<0)break;if(n==0||n>maxStreamBytes-total)throw IllegalArgumentException();output.write(buffer,0,n);total+=n}
        output.flush()
    }
    fun onResult(code: Int, status: Int, data: Intent?): Boolean {
        if (code != exportCode && code != importCode) return false
        val result = pending ?: return true
        val bundle = encrypted
        encrypted = null
        val path=streamPath;val isStreaming=streaming;streamPath=null;streaming=false
        val uri = data?.data
        if (status != Activity.RESULT_OK || uri == null) {
            pending = null; result.success(null); return true
        }
        try {
            worker.execute {
                try {
                    val output: Any = if (isStreaming && code == exportCode) {
                        if(path==null||!streamValid(path))throw IllegalArgumentException()
                        path.inputStream().use { input->activity.contentResolver.openOutputStream(uri,"wt")?.use { copyBounded(input,it) } ?: throw IllegalStateException() }
                        true
                    } else if(isStreaming) {
                        val f=File.createTempFile("wepos-wa3-",".wa3",activity.cacheDir)
                        try{
                            activity.contentResolver.openInputStream(uri)?.use { input->f.outputStream().use { copyBounded(input,it) } } ?: throw IllegalStateException()
                            if(!streamValid(f))throw IllegalArgumentException()
                            f.absolutePath
                        }catch(e:Exception){f.delete();throw e}
                    } else if (code == exportCode) {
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
        val result = pending; pending = null; encrypted = null;streamPath=null;streaming=false
        result?.error("ARCHIVE_FILE", "Pemilih arsip ditutup", null)
        worker.shutdownNow()
    }
}
