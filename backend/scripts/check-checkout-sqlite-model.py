#!/usr/bin/env python3
"""Isolated SQLite model of the receipt-key invariant, NOT a Laravel integration test."""
import sqlite3
import tempfile
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from threading import Barrier


def run_pair(db, key, left, right, stock=1):
    with sqlite3.connect(db) as conn:
        conn.execute('UPDATE inventory SET stock=?', (stock,))
    barrier = Barrier(2)

    def worker(action):
        with sqlite3.connect(db, timeout=10) as conn:
            barrier.wait(timeout=10)
            conn.execute('BEGIN IMMEDIATE')
            claim = conn.execute('INSERT OR IGNORE INTO receipts VALUES (1,2,?,?)', (key, action))
            if claim.rowcount:
                if action == 'paid':
                    assert conn.execute('UPDATE inventory SET stock=stock-1 WHERE stock>=1').rowcount == 1
                    conn.execute('INSERT INTO payments VALUES (?)', (key,))
            return conn.execute('SELECT outcome FROM receipts WHERE store_id=1 AND user_id=2 AND request_key=?', (key,)).fetchone()[0]

    with ThreadPoolExecutor(2) as pool:
        a, b = pool.submit(worker, left), pool.submit(worker, right)
        outcomes = a.result(), b.result()
    assert outcomes[0] == outcomes[1]
    with sqlite3.connect(db) as conn:
        assert conn.execute('SELECT COUNT(*) FROM receipts WHERE request_key=?', (key,)).fetchone()[0] == 1
        paid = int(outcomes[0] == 'paid')
        assert conn.execute('SELECT COUNT(*) FROM payments WHERE request_key=?', (key,)).fetchone()[0] == paid
        assert conn.execute('SELECT stock FROM inventory').fetchone()[0] == stock - paid
    return outcomes[0]


with tempfile.TemporaryDirectory() as tmp:
    db = str(Path(tmp) / 'model.sqlite')
    with sqlite3.connect(db) as conn:
        conn.executescript('''CREATE TABLE receipts(store_id INTEGER,user_id INTEGER,request_key TEXT,outcome TEXT,UNIQUE(store_id,user_id,request_key));
        CREATE TABLE inventory(stock INTEGER CHECK(stock>=0)); INSERT INTO inventory VALUES(1);
        CREATE TABLE payments(request_key TEXT UNIQUE);''')
    for i in range(50):
        assert run_pair(db, f'duplicate-{i}', 'paid', 'paid') == 'paid'
    wins = {'paid': 0, 'abandoned': 0}
    for i in range(50):
        wins[run_pair(db, f'conflict-{i}', 'paid', 'abandoned')] += 1
    with sqlite3.connect(db) as conn:
        try:
            with conn:
                conn.execute('INSERT INTO receipts VALUES(1,2,?,?)', ('rollback', 'paid'))
                conn.execute('INSERT INTO payments VALUES(?)', ('rollback',))
                raise RuntimeError('injected failure')
        except RuntimeError:
            pass
        assert conn.execute("SELECT COUNT(*) FROM receipts WHERE request_key='rollback'").fetchone()[0] == 0
        assert conn.execute("SELECT COUNT(*) FROM payments WHERE request_key='rollback'").fetchone()[0] == 0
        conn.execute("INSERT INTO receipts VALUES(1,3,'duplicate-0','abandoned')")
        conn.execute("INSERT INTO receipts VALUES(2,2,'duplicate-0','abandoned')")
        assert conn.execute("SELECT COUNT(*) FROM receipts WHERE request_key='duplicate-0'").fetchone()[0] == 3
    print('PASS: 50 duplicate races, 50 paid-versus-abandoned races, rollback, tenant/user isolation')
    print('Paid-versus-abandoned observed outcomes:', wins)
    print('Scope: simplified SQLite model only; no Laravel, HTTP, or production DB execution')
