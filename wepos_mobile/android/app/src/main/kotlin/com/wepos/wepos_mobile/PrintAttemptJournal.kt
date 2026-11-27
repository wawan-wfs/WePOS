package com.wepos.wepos_mobile

import android.content.Context
import org.json.JSONObject
import java.util.UUID

/** Durable single unresolved attempt. Never persists receipt bytes or automatically retries. */
class PrintAttemptJournal(context: Context) {
    private val prefs = context.getSharedPreferences("wepos.print.attempt.v1", Context.MODE_PRIVATE)
    private val key = "attempt"
    init {
        synchronized(this) {
            val row = read()
            if (row?.optString("state") == "prepared") {
                row.put("state", "uncertain"); persist(row)
            }
        }
    }
    private fun read(): JSONObject? = prefs.getString(key, null)?.let { JSONObject(it) }
    private fun persist(row: JSONObject) {
        if (!prefs.edit().putString(key, row.toString()).commit()) throw IllegalStateException("Printer journal unavailable")
    }
    @Synchronized fun begin(fingerprint: String): String {
        val old = read()
        if (old != null) {
            val state = old.getString("state")
            if (state !in listOf("prepared", "uncertain", "sent_unverified", "acknowledged")) throw IllegalStateException("Unknown print journal state")
            if (state == "prepared" || state == "uncertain" ||
                (state == "sent_unverified" && old.getString("fingerprint") == fingerprint))
                throw IllegalStateException("Unresolved printer attempt")
        }
        val id = UUID.randomUUID().toString()
        persist(JSONObject().put("id", id).put("state", "prepared").put("fingerprint", fingerprint)
            .put("created_at", System.currentTimeMillis()))
        return id
    }
    @Synchronized fun finish(id: String, sent: Boolean) {
        val row = read() ?: throw IllegalStateException("Printer journal missing")
        if (row.getString("id") != id || row.getString("state") != "prepared") throw IllegalStateException("Printer journal conflict")
        row.put("state", if (sent) "sent_unverified" else "uncertain").put("updated_at", System.currentTimeMillis())
        persist(row)
    }
    @Synchronized fun status(): Map<String, Any> {
        val row = read() ?: return mapOf("state" to "empty", "physicalPrintVerified" to false)
        return mapOf("id" to row.getString("id"), "state" to row.getString("state"),
            "created_at" to row.getLong("created_at"), "physicalPrintVerified" to false)
    }
    @Synchronized fun acknowledge(id: String) {
        val row = read() ?: throw IllegalStateException("Printer journal missing")
        if (row.getString("id") != id || row.getString("state") !in listOf("uncertain", "sent_unverified"))
            throw IllegalStateException("Printer journal conflict")
        row.put("state", "acknowledged").put("updated_at", System.currentTimeMillis()); persist(row)
    }
}
