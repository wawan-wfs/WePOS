#!/usr/bin/env python3
"""SQLite model of Phase 8 guards. No Laravel runtime or production database."""
import sqlite3
import tempfile
import unittest
from concurrent.futures import ThreadPoolExecutor
from contextlib import contextmanager
from pathlib import Path
from threading import Barrier


class GuardModelTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.path = Path(self.tmp.name) / 'model.sqlite'
        with self.connect() as db:
            db.executescript('''CREATE TABLE users(id INTEGER PRIMARY KEY);
                INSERT INTO users VALUES(1),(2);
                CREATE TABLE seq(day TEXT PRIMARY KEY,last_number INTEGER);
                CREATE TABLE orders(store_id INTEGER,number TEXT UNIQUE);
                CREATE TABLE discounts(id INTEGER PRIMARY KEY,usage_count INTEGER,usage_limit INTEGER);
                INSERT INTO discounts VALUES(1,0,1);
                CREATE TABLE shifts(user_id INTEGER,status TEXT);''')

    @contextmanager
    def connect(self):
        db = sqlite3.connect(self.path, timeout=10)
        try:
            with db:
                yield db
        finally:
            db.close()

    def pair(self, fn):
        barrier = Barrier(2)
        def run(i):
            with self.connect() as db:
                barrier.wait(timeout=10)
                db.execute('UPDATE users SET id=id WHERE id=?', (i+1,))
                return fn(db, i)
        with ThreadPoolExecutor(2) as pool:
            return list(pool.map(run, range(2)))

    def allocate(self, db, store):
        db.execute("INSERT OR IGNORE INTO seq VALUES('261125',0)")
        seq = db.execute("SELECT last_number FROM seq WHERE day='261125'").fetchone()[0]
        while True:
            seq += 1
            number = f'ORD-261125-{seq:04d}'
            if not db.execute('SELECT 1 FROM orders WHERE number=?', (number,)).fetchone():
                break
        db.execute("UPDATE seq SET last_number=? WHERE day='261125'", (seq,))
        db.execute('INSERT INTO orders VALUES(?,?)', (store, number))
        return number

    def test_global_sequence_concurrent_and_legacy_collision(self):
        with self.connect() as db:
            db.execute("INSERT INTO orders VALUES(99,'ORD-261125-0001')")
        for _ in range(25):
            a,b = self.pair(lambda db,i: self.allocate(db,i+1))
            self.assertNotEqual(a,b)
        with self.connect() as db:
            self.assertEqual(db.execute('SELECT COUNT(*),COUNT(DISTINCT number) FROM orders').fetchone(), (51,51))

    def test_guarded_voucher_concurrent(self):
        for _ in range(25):
            with self.connect() as db:
                db.execute('UPDATE discounts SET usage_count=0')
            results = self.pair(lambda db,i: db.execute('UPDATE discounts SET usage_count=usage_count+1 WHERE id=1 AND usage_count<usage_limit').rowcount)
            self.assertEqual(sorted(results),[0,1])
            with self.connect() as db:
                self.assertEqual(db.execute('SELECT usage_count FROM discounts').fetchone()[0],1)

    def test_operator_lock_concurrent_shift(self):
        def open_shift(db,i):
            if db.execute("SELECT 1 FROM shifts WHERE user_id=1 AND status='open'").fetchone():
                return False
            db.execute("INSERT INTO shifts VALUES(1,'open')")
            return True
        for _ in range(25):
            with self.connect() as db:
                db.execute('DELETE FROM shifts')
            self.assertEqual(sorted(self.pair(open_shift)),[False,True])
            with self.connect() as db:
                self.assertEqual(db.execute("SELECT COUNT(*) FROM shifts WHERE status='open'").fetchone()[0],1)

    def test_sequence_and_voucher_roll_back_together(self):
        try:
            with self.connect() as db:
                db.execute('UPDATE discounts SET usage_count=usage_count+1 WHERE id=1 AND usage_count<usage_limit')
                self.allocate(db,1)
                raise RuntimeError('injected failure')
        except RuntimeError:
            pass
        with self.connect() as db:
            self.assertEqual(db.execute('SELECT usage_count FROM discounts').fetchone()[0],0)
            self.assertEqual(db.execute('SELECT COUNT(*) FROM seq').fetchone()[0],0)
            self.assertEqual(db.execute('SELECT COUNT(*) FROM orders').fetchone()[0],0)


if __name__ == '__main__':
    print(f'SQLite {sqlite3.sqlite_version}; 75 paired races; simplified guard model only',flush=True)
    unittest.main(verbosity=2)
