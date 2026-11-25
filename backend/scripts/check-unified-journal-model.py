"""SQLite model of shared device journal transaction (not Flutter/sqflite execution)."""
import sqlite3, tempfile, concurrent.futures, threading
from pathlib import Path
from contextlib import closing
SCHEMA = """
CREATE TABLE checkout_outbox(request_key TEXT PRIMARY KEY,origin TEXT,store_id INTEGER,user_id INTEGER,state TEXT);
CREATE TABLE operations(request_key TEXT PRIMARY KEY,origin TEXT,store_id INTEGER,user_id INTEGER,state TEXT);
CREATE UNIQUE INDEX checkout_one_pending ON checkout_outbox(origin,store_id,user_id) WHERE state='pending';
CREATE UNIQUE INDEX operation_one_pending ON operations(origin,store_id,user_id) WHERE state='pending';
"""
def enqueue(path, table, key, scope, barrier):
    with closing(sqlite3.connect(path,timeout=10,isolation_level=None)) as db:
        barrier.wait()
        db.execute("BEGIN IMMEDIATE")
        try:
            if any(db.execute(f"SELECT 1 FROM {t} WHERE origin=? AND store_id=? AND user_id=? AND state='pending'",scope).fetchone() for t in ('checkout_outbox','operations')):
                db.rollback()
                return False
            db.execute(f"INSERT INTO {table} VALUES(?,?,?,?,'pending')",(key,*scope))
            db.commit()
            return True
        except BaseException:
            db.rollback()
            raise
def main():
    with tempfile.TemporaryDirectory() as temp:
        path=Path(temp)/"journal.db"
        with closing(sqlite3.connect(path)) as db, db:
            db.executescript(SCHEMA)
        scope=("https://example.test",1,2)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            for i in range(100):
                barrier=threading.Barrier(2)
                jobs=[pool.submit(enqueue,path,t,f"{i}-{t}",scope,barrier) for t in ('checkout_outbox','operations')]
                assert sum(j.result() for j in jobs)==1
                with closing(sqlite3.connect(path)) as db, db:
                    assert sum(db.execute(f"SELECT count(*) FROM {t} WHERE state='pending'").fetchone()[0] for t in ('checkout_outbox','operations'))==1
                    for t in ('checkout_outbox','operations'):
                        db.execute(f"UPDATE {t} SET state='confirmed'")
            barrier=threading.Barrier(2)
            jobs=[pool.submit(enqueue,path,'operations','scope-'+str(i),("https://example.test",i,2),barrier) for i in (1,2)]
            assert all(j.result() for j in jobs)
        with closing(sqlite3.connect(path)) as db, db:
            assert db.execute("SELECT count(*) FROM operations WHERE state='pending'").fetchone()[0]==2
            assert sum(db.execute(f"SELECT count(*) FROM {t} WHERE state='confirmed'").fetchone()[0] for t in ('checkout_outbox','operations'))==100
        print("PASS: 100/100 cross-journal races; scope isolation; terminal history retained after reopen")
if __name__=="__main__": main()
