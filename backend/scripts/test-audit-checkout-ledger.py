#!/usr/bin/env python3
import hashlib
import importlib.util
import json
import sqlite3
import tempfile
import unittest
from pathlib import Path

spec = importlib.util.spec_from_file_location('audit', Path(__file__).with_name('audit-checkout-ledger.py'))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class LedgerAuditTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.path = Path(self.tmp.name) / 'fixture.sqlite'
        with sqlite3.connect(self.path) as db:
            db.executescript('''
            CREATE TABLE mobile_checkout_receipts(id INTEGER PRIMARY KEY, store_id INTEGER,user_id INTEGER,request_key TEXT,order_id INTEGER,receipt TEXT);
            CREATE TABLE orders(id INTEGER PRIMARY KEY,store_id INTEGER,user_id INTEGER,shift_id INTEGER,order_number TEXT,total NUMERIC,paid_amount NUMERIC,change_amount NUMERIC,payment_status TEXT,status TEXT,deleted_at TEXT);
            CREATE TABLE payments(order_id INTEGER,user_id INTEGER,payment_method TEXT,amount NUMERIC,tendered_amount NUMERIC);
            CREATE TABLE refunds(order_id INTEGER,amount NUMERIC,status TEXT);
            CREATE TABLE order_items(order_id INTEGER,product_id INTEGER,quantity INTEGER);
            CREATE TABLE stock_ledgers(reference_type TEXT,reference_id INTEGER,store_id INTEGER,user_id INTEGER,product_id INTEGER,type TEXT,quantity INTEGER,quantity_before INTEGER,quantity_after INTEGER);
            INSERT INTO orders VALUES(10,1,2,3,'ORD-1',10000,15000,5000,'paid','completed',NULL);
            INSERT INTO payments VALUES(10,2,'cash',10000,15000);
            INSERT INTO order_items VALUES(10,4,2);
            INSERT INTO stock_ledgers VALUES('order',10,1,2,4,'sale',-2,10,8);
            ''')
            receipt = dict(request_key='key-1', store_id=1, user_id=2, order_id=10, shift_id=3,
                           order_number='ORD-1', payment_status='paid', total=10000, cash_tendered=15000, change=5000)
            db.execute('INSERT INTO mobile_checkout_receipts VALUES(1,1,2,?,10,?)', ('key-1', json.dumps(receipt)))
            marker = dict(request_key='key-2', store_id=1, user_id=2, outcome='abandoned')
            db.execute('INSERT INTO mobile_checkout_receipts VALUES(2,1,2,?,NULL,?)', ('key-2', json.dumps(marker)))

    def edit(self, sql):
        with sqlite3.connect(self.path) as db:
            db.executescript(sql)

    def codes(self):
        return {x['code'] for x in module.audit(self.path)['errors']}

    def test_valid_and_read_only(self):
        before = hashlib.sha256(self.path.read_bytes()).hexdigest()
        result = module.audit(self.path)
        self.assertEqual((result['receipts'], result['paid'], result['abandoned']), (2, 1, 1))
        self.assertFalse(result['errors'] or result['warnings'])
        self.assertEqual(before, hashlib.sha256(self.path.read_bytes()).hexdigest())

    def test_payment_duplicate(self):
        self.edit('INSERT INTO payments SELECT * FROM payments;')
        self.assertIn('payment_mismatch', self.codes())

    def test_wrong_tenant(self):
        self.edit('UPDATE orders SET store_id=9;')
        self.assertIn('order_scope', self.codes())

    def test_wrong_stock(self):
        self.edit('UPDATE stock_ledgers SET quantity=-3;')
        self.assertTrue({'stock_ledger_scope_or_balance', 'stock_sale_quantity'} <= self.codes())

    def test_missing_stock_is_explicit_warning(self):
        self.edit('DELETE FROM stock_ledgers;')
        result = module.audit(self.path)
        self.assertFalse(result['errors'])
        self.assertEqual(result['warnings'][0]['code'], 'stock_tracking_history_unavailable')

    def test_refund(self):
        self.edit("UPDATE orders SET payment_status='refunded',status='cancelled'; INSERT INTO refunds VALUES(10,10000,'approved'); INSERT INTO stock_ledgers VALUES('order',10,1,2,4,'refund',2,8,10);")
        self.assertEqual(module.audit(self.path)['refunded'], 1)
        self.assertFalse(self.codes())
        self.edit('DELETE FROM refunds;')
        self.assertIn('refund_mismatch', self.codes())

    def test_missing_order(self):
        self.edit('DELETE FROM orders;')
        self.assertIn('order_missing', self.codes())

    def test_malformed(self):
        self.edit("UPDATE mobile_checkout_receipts SET receipt='bad' WHERE id=1;")
        self.assertIn('malformed_receipt_or_amount', self.codes())

    def test_no_creation_for_missing_database(self):
        path = self.path.with_name('absent.sqlite')
        with self.assertRaises(FileNotFoundError):
            module.audit(path)
        self.assertFalse(path.exists())

    def test_abandoned_with_order(self):
        self.edit('UPDATE mobile_checkout_receipts SET order_id=10 WHERE id=2;')
        self.assertIn('abandoned_has_sale', self.codes())


if __name__ == '__main__':
    unittest.main(verbosity=2)
