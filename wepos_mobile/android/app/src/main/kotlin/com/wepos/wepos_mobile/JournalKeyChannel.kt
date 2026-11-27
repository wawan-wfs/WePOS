package com.wepos.wepos_mobile

import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.MethodChannel
import io.flutter.plugin.common.StandardMethodCodec
import java.security.KeyStore
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.SecretKeySpec

/** Key remains in Android Keystore, separate from login/token storage. Never reset on failure. */
object JournalKeyChannel {
    private const val ALIAS = "wepos.financial.journal.aes.v1"
    @Synchronized private fun key(create: Boolean): SecretKey {
        val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        if (store.containsAlias(ALIAS)) return store.getKey(ALIAS, null) as? SecretKey
            ?: throw IllegalStateException("Journal key unavailable")
        if (!create) throw IllegalStateException("Journal key missing")
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").run {
            init(KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setKeySize(256).setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setRandomizedEncryptionRequired(true).build())
            generateKey()
        }
    }
    fun register(messenger: BinaryMessenger) {
        val channel = MethodChannel(messenger, "wepos/financial-journal", StandardMethodCodec.INSTANCE, messenger.makeBackgroundTaskQueue())
        channel.setMethodCallHandler { call, result ->
            try {
                when (call.method) {
                    "ensure" -> { key(call.argument<Boolean>("create") == true); result.success(true) }
                    "seal", "open" -> {
                        val aad = call.argument<ByteArray>("aad") ?: throw IllegalArgumentException()
                        val data = call.argument<ByteArray>("data") ?: throw IllegalArgumentException()
                        val k = key(false)
                        result.success(if (call.method == "seal") JournalAead.seal(k, aad, data) else JournalAead.open(k, aad, data))
                    }
                    "portableSeal", "portableOpen" -> {
                        val raw = call.argument<ByteArray>("key") ?: throw IllegalArgumentException()
                        try {
                            if (raw.size != 32) throw IllegalArgumentException()
                            val data = call.argument<ByteArray>("data") ?: throw IllegalArgumentException()
                            val aad = "wepos-portable-pending-v1".toByteArray(Charsets.UTF_8)
                            val k = SecretKeySpec(raw, "AES")
                            result.success(if (call.method == "portableSeal") JournalAead.seal(k, aad, data) else JournalAead.open(k, aad, data))
                        } finally { raw.fill(0) }
                    }
                    else -> result.notImplemented()
                }
            } catch (_: Exception) {
                result.error("JOURNAL_CRYPTO", "Financial journal key or record unavailable", null)
            }
        }
    }
}
