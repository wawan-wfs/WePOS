import hashlib
import importlib.util
import sqlite3
import stat
import tempfile
import unittest
import warnings
import zipfile
from contextlib import closing
from pathlib import Path

spec = importlib.util.spec_from_file_location('verify_backup', Path(__file__).with_name('verify-backup.py'))
v = importlib.util.module_from_spec(spec)
spec.loader.exec_module(v)


class BackupChecks(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.db = self.root / 'source.sqlite'
        with closing(sqlite3.connect(self.db)) as conn, conn:
            for table in v.REQUIRED:
                conn.execute(f'CREATE TABLE {table}(id INTEGER PRIMARY KEY)')
        self.zip = self.root / 'backup.zip'

    def make(self, extra=(), database=True):
        with zipfile.ZipFile(self.zip, 'w', compression=zipfile.ZIP_DEFLATED) as z:
            if database:
                z.write(self.db, 'database.sqlite')
            for name, value in extra:
                z.writestr(name, value)

    def test_valid_and_unchanged(self):
        self.make([('storage/item.png', b'photo')])
        before = hashlib.sha256(self.zip.read_bytes()).hexdigest()
        result = v.inspect(self.zip)
        self.assertEqual(result['status'], 'structure_pass')
        self.assertEqual(result['sha256'], before)
        self.assertEqual(hashlib.sha256(self.zip.read_bytes()).hexdigest(), before)
        self.assertFalse(result['restore_verified'])
        self.assertFalse(result['ledger_reconciled'])

    def test_evidence_table_names(self):
        with closing(sqlite3.connect(self.db)) as conn, conn:
            conn.execute('CREATE TABLE mobile_operation_receipts(id INTEGER PRIMARY KEY)')
        self.make()
        flags = v.inspect(self.zip)['evidence_tables_present']
        self.assertTrue(flags['mobile_operation_receipts'])
        self.assertFalse(flags['mobile_checkout_receipts'])

    def test_missing_db(self):
        self.make([('storage/image', b'x')], False)
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_traversal(self):
        for name in ('../x', 'storage/../x', '/storage/x', 'storage/a\\b', 'storage/C:x', 'storage//x'):
            with self.subTest(name=name):
                self.make([(name, b'x')])
                with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_duplicate(self):
        self.make([('storage/X', b'a'), ('storage/x', b'b')])
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_duplicate_database(self):
        with warnings.catch_warnings():
            warnings.simplefilter('ignore', UserWarning)
            self.make([('database.sqlite', b'x'*100)])
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_symlink(self):
        entry = zipfile.ZipInfo('storage/link')
        entry.create_system = 3
        entry.external_attr = (stat.S_IFLNK | 0o777) << 16
        self.make([(entry, b'outside')])
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_bad_sqlite(self):
        self.db.write_bytes(b'x'*1000)
        self.make()
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_missing_tables(self):
        with closing(sqlite3.connect(self.db)) as conn, conn:
            conn.execute('DROP TABLE orders')
        self.make()
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_limit(self):
        self.make([('storage/big', b'0'*100000)])
        with self.assertRaises(ValueError): v.inspect(self.zip, 50000)

    def test_unexpected(self):
        self.make([('secrets.env', b'x')])
        with self.assertRaises(ValueError): v.inspect(self.zip)

    def test_broken_zip(self):
        self.zip.write_bytes(b'not zip')
        with self.assertRaises(zipfile.BadZipFile): v.inspect(self.zip)

    def test_crc_failure(self):
        with zipfile.ZipFile(self.zip, 'w') as z:
            z.write(self.db, 'database.sqlite')
            z.writestr('storage/marker', b'crc-marker-unique')
        self.zip.write_bytes(self.zip.read_bytes().replace(b'crc-marker-unique', b'crc-marker-broken'))
        with self.assertRaises(zipfile.BadZipFile): v.inspect(self.zip)


if __name__ == '__main__': unittest.main(verbosity=2)
