"""Offline, read-only ZIP/snapshot inspection. Does not authorize restore."""
import argparse
import hashlib
import json
import os
import sqlite3
import stat
import tempfile
import zipfile
from contextlib import closing
from pathlib import Path, PurePosixPath

MAX_BYTES = 4 * 1024**3
MAX_ENTRIES = 20000
REQUIRED = {'stores', 'users', 'products', 'orders', 'payments', 'stock_ledgers'}


def inspect(path, limit=MAX_BYTES):
    path = Path(path)
    if not path.is_file() or path.is_symlink():
        raise ValueError('regular archive required')
    if not 0 < limit <= MAX_BYTES or path.stat().st_size > limit:
        raise ValueError('archive size limit')
    with path.open('rb') as stream:
        digest = hashlib.file_digest(stream, 'sha256').hexdigest()
        stream.seek(0)
        with zipfile.ZipFile(stream) as archive, tempfile.TemporaryDirectory() as tmp:
            entries = archive.infolist()
            if not entries or len(entries) > MAX_ENTRIES:
                raise ValueError('entry count limit')
            seen = set()
            total = 0
            db = None
            for info in entries:
                name = info.filename
                parts = name.rstrip('/').split('/')
                mode = info.external_attr >> 16
                kind = stat.S_IFMT(mode)
                if (not name or any(x in ('', '.', '..') for x in parts)
                        or any(ord(c) < 32 or c in '\\:' for c in name)
                        or PurePosixPath(name).is_absolute()
                        or kind not in (0, stat.S_IFREG, stat.S_IFDIR)
                        or info.flag_bits & 1):
                    raise ValueError('unsafe entry')
                key = name.rstrip('/').casefold()
                if key in seen:
                    raise ValueError('duplicate entry')
                seen.add(key)
                if name != 'database.sqlite' and not name.startswith('storage/'):
                    raise ValueError('unexpected entry')
                if name == 'database.sqlite':
                    if info.is_dir() or info.file_size < 100:
                        raise ValueError('invalid database entry')
                    db = info
                total += info.file_size
                if total > limit:
                    raise ValueError('expanded size limit')
            if db is None:
                raise ValueError('missing database')
            snapshot = Path(tmp) / 'database.sqlite'
            actual = 0
            for info in entries:
                if info.is_dir():
                    continue
                with archive.open(info) as src, closing(snapshot.open('wb') if info is db else open(os.devnull, 'wb')) as dest:
                    size = 0
                    while chunk := src.read(1024 * 1024):
                        size += len(chunk)
                        actual += len(chunk)
                        if actual > limit or size > info.file_size:
                            raise ValueError('expanded size limit')
                        dest.write(chunk)
                    if size != info.file_size:
                        raise ValueError('entry size mismatch')
            with snapshot.open('rb') as f:
                if f.read(16) != b'SQLite format 3\x00':
                    raise ValueError('invalid SQLite header')
            with closing(sqlite3.connect(snapshot.as_uri()+'?mode=ro&immutable=1', uri=True)) as conn:
                conn.execute('PRAGMA query_only=ON')
                conn.execute('PRAGMA trusted_schema=OFF')
                if conn.execute('PRAGMA quick_check').fetchall() != [('ok',)]:
                    raise ValueError('SQLite quick_check failed')
                tables = {r[0] for r in conn.execute("SELECT name FROM sqlite_master WHERE type='table'")}
                if not REQUIRED <= tables:
                    raise ValueError('required application tables missing')
                flags = {name: name in tables for name in ('mobile_checkout_receipts', 'mobile_operation_receipts', 'variant_opening_allocations')}
            stream.seek(0)
            if hashlib.file_digest(stream, 'sha256').hexdigest() != digest:
                raise ValueError('archive changed during inspection')
            return {'status':'structure_pass', 'sha256':digest, 'entries':len(entries),
                    'expanded_bytes':actual, 'evidence_tables_present':flags,
                    'restore_verified':False, 'ledger_reconciled':False}


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('archive')
    p.add_argument('--max-bytes', type=int, default=MAX_BYTES)
    args = p.parse_args()
    try:
        result = inspect(args.archive, args.max_bytes)
    except (ValueError, OSError, zipfile.BadZipFile, sqlite3.Error, RuntimeError, NotImplementedError) as exc:
        print(json.dumps({'status':'fail', 'reason':type(exc).__name__, 'restore_verified':False}))
        return 1
    print(json.dumps(result, sort_keys=True))
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
