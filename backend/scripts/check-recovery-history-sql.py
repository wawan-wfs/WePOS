"""Execute exact SQL extracted from Flutter source against a SQLite journal fixture.
Not a sqflite runtime or device test.
"""
import re
import sqlite3
from contextlib import closing
from pathlib import Path

source = Path(__file__).resolve().parents[2] / 'wepos_mobile/lib/services/recovery_history.dart'
sql = re.search(r"db\.rawQuery\('''(.*?)'''", source.read_text(), re.S)
if sql is None:
    raise RuntimeError('Recovery query not found')
query = sql.group(1)
scope = ('https://example.test', 1, 2)
with closing(sqlite3.connect(':memory:')) as db:
    db.row_factory = sqlite3.Row
    db.executescript('''
      CREATE TABLE checkout_outbox(request_key TEXT PRIMARY KEY,origin TEXT,store_id INTEGER,user_id INTEGER,state TEXT,created_at TEXT,receipt TEXT,payload TEXT);
      CREATE TABLE operations(request_key TEXT PRIMARY KEY,origin TEXT,store_id INTEGER,user_id INTEGER,state TEXT,created_at TEXT,receipt TEXT,operation TEXT);
    ''')
    for table in ('checkout_outbox','operations'):
        db.executemany(f'INSERT INTO {table} VALUES(?,?,?,?,?,?,?,?)', [
            (f'{table}-{i}', *scope, 'confirmed', f'2026-11-{i:02d}T01:00:00Z', '{}', 'private-payload' if table == 'checkout_outbox' else 'stock_count') for i in range(1,21)
        ])
        db.execute(f'INSERT INTO {table} VALUES(?,?,?,?,?,?,?,?)',(f'{table}-pending',*scope,'pending','2026-11-25T01:00:00Z',None,'private-payload' if table == 'checkout_outbox' else 'stock_count'))
        for i,other in enumerate((('https://other.test',1,2),('https://example.test',9,2),('https://example.test',1,9))):
            db.execute(f'INSERT INTO {table} VALUES(?,?,?,?,?,?,?,?)',(f'{table}-foreign-{i}',*other,'pending','2026-11-26T01:00:00Z',None,'private'))
    def fetch(pending,limit,offset):
        return db.execute(query,(*scope,pending,*scope,pending,limit,offset)).fetchall()
    pending=fetch(1,31,0)
    assert len(pending)==2 and all(row['state']=='pending' for row in pending)
    print('PASS: both pending journals visible')
    assert {row['kind'] for row in pending}=={'checkout','operation'}
    print('PASS: explicit journal kind')
    first=fetch(0,31,0); second=fetch(0,31,30)
    assert len(first)==31 and len(second)==12
    assert len({row['request_key'] for row in first[:30]+second})==42
    print('PASS: deterministic pagination without duplicate visible rows')
    assert not any('foreign' in row['request_key'] for row in first+second)
    print('PASS: server, store, and operator isolation')
    assert 'payload' not in first[0].keys() and 'origin' not in first[0].keys()
    print('PASS: excludes raw checkout payload and origin')
    assert all(row['state']=='pending' for row in first[:2])
    print('PASS: latest records first')
