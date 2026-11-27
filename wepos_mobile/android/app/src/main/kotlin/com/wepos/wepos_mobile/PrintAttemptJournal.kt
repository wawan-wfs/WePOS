package com.wepos.wepos_mobile

import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import org.json.JSONObject
import java.util.UUID

/** Transactional device-local metadata journal. No receipt bytes, no auto retry. */
class PrintAttemptJournal(context: Context) {
    private val prefs = context.getSharedPreferences("wepos.print.attempt.v1", Context.MODE_PRIVATE)
    private val helper = object : SQLiteOpenHelper(context, "wepos-print-attempts.db", null, 1) {
        override fun onCreate(db: SQLiteDatabase) {
            db.execSQL("CREATE TABLE attempts (seq INTEGER PRIMARY KEY AUTOINCREMENT,id TEXT NOT NULL UNIQUE,fingerprint TEXT NOT NULL,state TEXT NOT NULL,created_at INTEGER NOT NULL,updated_at INTEGER NOT NULL)")
            db.execSQL("CREATE INDEX attempt_state ON attempts(state,seq)")
            db.execSQL("CREATE INDEX attempt_fingerprint ON attempts(fingerprint,state)")
        }
        override fun onUpgrade(db: SQLiteDatabase, old: Int, new: Int) { throw IllegalStateException("Unknown journal version") }
    }
    private val db get() = helper.writableDatabase
    private fun <T> transaction(block: (SQLiteDatabase)->T): T {
        val d=db; d.beginTransaction()
        try { val value=block(d); d.setTransactionSuccessful(); return value }
        finally { d.endTransaction() }
    }
    init {
        transaction { d ->
            prefs.getString("attempt",null)?.let {
                val row=JSONObject(it);val state=row.getString("state")
                require(state in listOf("prepared","uncertain","sent_unverified","acknowledged"))
                d.execSQL("INSERT OR IGNORE INTO attempts(id,fingerprint,state,created_at,updated_at) VALUES(?,?,?,?,?)",
                    arrayOf(row.getString("id"),row.getString("fingerprint"),state,row.getLong("created_at"),row.optLong("updated_at",row.getLong("created_at"))))
            }
            d.execSQL("UPDATE attempts SET state='uncertain',updated_at=? WHERE state='prepared'",arrayOf(System.currentTimeMillis()))
        }
        if(!prefs.edit().remove("attempt").commit()) throw IllegalStateException("Legacy journal migration incomplete")
    }
    @Synchronized fun begin(fingerprint: String): String = transaction { d ->
        require(fingerprint.matches(Regex("[0-9a-f]{64}")))
        d.rawQuery("SELECT 1 FROM attempts WHERE state IN ('prepared','uncertain') OR (state='sent_unverified' AND fingerprint=?) LIMIT 1",arrayOf(fingerprint)).use {
            if(it.moveToFirst()) throw IllegalStateException("Unresolved printer attempt")
        }
        d.rawQuery("SELECT COUNT(*) FROM attempts",null).use {
            it.moveToFirst(); if(it.getLong(0)>=100000)throw IllegalStateException("Printer journal capacity reached; no history removed")
        }
        val id=UUID.randomUUID().toString();val now=System.currentTimeMillis()
        d.execSQL("INSERT INTO attempts(id,fingerprint,state,created_at,updated_at) VALUES(?,?,'prepared',?,?)",arrayOf(id,fingerprint,now,now))
        id
    }
    @Synchronized fun finish(id: String, sent: Boolean) = transaction { d ->
        val stmt=d.compileStatement("UPDATE attempts SET state=?,updated_at=? WHERE id=? AND state='prepared'")
        stmt.use { it.bindString(1,if(sent)"sent_unverified" else "uncertain");it.bindLong(2,System.currentTimeMillis());it.bindString(3,id)
            check(it.executeUpdateDelete()==1){"Printer journal conflict"} }
    }
    @Synchronized fun history(before: Long?,limit: Int): Map<String,Any> {
        require(limit in 1..100 && (before==null||before>0))
        val rows=mutableListOf<Map<String,Any>>()
        val where=if(before==null)"" else "WHERE seq<?"
        val args=if(before==null)arrayOf((limit+1).toString()) else arrayOf(before.toString(),(limit+1).toString())
        db.rawQuery("SELECT seq,id,state,created_at,updated_at FROM attempts $where ORDER BY seq DESC LIMIT ?",args).use { c ->
            while(c.moveToNext())rows.add(mapOf("seq" to c.getLong(0),"id" to c.getString(1),"state" to c.getString(2),"created_at" to c.getLong(3),"updated_at" to c.getLong(4),"physicalPrintVerified" to false))
        }
        val more=rows.size>limit;val page=rows.take(limit)
        return mapOf("rows" to page,"has_more" to more,"next_before" to (if(more)page.last()["seq"]!! else 0L))
    }
    @Synchronized fun status(): Map<String,Any> {
        db.rawQuery("SELECT id,state,created_at FROM attempts ORDER BY CASE WHEN state IN ('prepared','uncertain') THEN 0 ELSE 1 END,seq DESC LIMIT 1",null).use { c ->
            if(c.moveToFirst())return mapOf("id" to c.getString(0),"state" to c.getString(1),"created_at" to c.getLong(2),"physicalPrintVerified" to false)
        }
        return mapOf("state" to "empty","physicalPrintVerified" to false)
    }
    @Synchronized fun acknowledge(id:String) = transaction { d ->
        val stmt=d.compileStatement("UPDATE attempts SET state='acknowledged',updated_at=? WHERE id=? AND state IN ('uncertain','sent_unverified')")
        stmt.use { it.bindLong(1,System.currentTimeMillis());it.bindString(2,id);check(it.executeUpdateDelete()==1){"Printer journal conflict"} }
    }
}
