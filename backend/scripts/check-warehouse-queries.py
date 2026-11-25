"""Read-only SQL fixture checks. Not a Laravel/migration or target DB test."""
import hashlib
import sqlite3
import tempfile
import unittest
from pathlib import Path
from contextlib import closing

SQL = Path(__file__).resolve().parents[1] / 'resources/sql/warehouse'

class WarehouseQueries(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.path=Path(self.temp.name)/'fixture.db'
        with closing(sqlite3.connect(self.path)) as db, db:
            db.executescript('''
            CREATE TABLE warehouses(id INTEGER PRIMARY KEY,store_id INTEGER,name TEXT,code TEXT,is_active INTEGER,is_default INTEGER);
            CREATE TABLE suppliers(id INTEGER PRIMARY KEY,store_id INTEGER,name TEXT);
            CREATE TABLE purchase_orders(id INTEGER PRIMARY KEY,store_id INTEGER,supplier_id INTEGER,warehouse_id INTEGER,po_number TEXT,status TEXT,expected_date TEXT);
            CREATE TABLE purchase_order_items(id INTEGER PRIMARY KEY,purchase_order_id INTEGER,product_id INTEGER,variant_id INTEGER,quantity INTEGER,received_quantity INTEGER);
            CREATE TABLE products(id INTEGER PRIMARY KEY,store_id INTEGER,name TEXT,sku TEXT,stock_mode TEXT,stock_quantity INTEGER,is_active INTEGER,track_stock INTEGER,deleted_at TEXT);
            CREATE TABLE product_variants(id INTEGER PRIMARY KEY,product_id INTEGER,name TEXT,stock_quantity INTEGER,is_active INTEGER);
            CREATE TABLE stock_ledgers(id INTEGER PRIMARY KEY,store_id INTEGER,product_id INTEGER,type TEXT,quantity INTEGER,quantity_before INTEGER,quantity_after INTEGER,created_at TEXT,variant_id INTEGER,variant_quantity_before INTEGER,variant_quantity_after INTEGER,variant_stock_revision INTEGER);
            INSERT INTO warehouses VALUES(1,1,'Main','M',1,1),(2,1,'Old','O',0,0),(3,2,'Foreign warehouse','F',1,1);
            INSERT INTO suppliers VALUES(1,1,'Local supplier'),(2,2,'Foreign supplier');
            INSERT INTO purchase_orders VALUES(1,1,1,1,'PO-001','partial','2026-11-26'),(2,1,2,3,'PO-002','ordered','2026-11-27'),(3,1,1,NULL,'PO-003','pending',NULL),(4,1,1,2,'PO-004','ordered','2026-11-28'),(5,1,1,1,'PO-005','received','2026-11-25'),(6,2,2,1,'PO-006','ordered','2026-11-25');
            INSERT INTO products VALUES(1,1,'Apple','A','product',7,1,1,NULL),(2,1,'Bottle','B','variant',10,1,1,NULL),(3,1,'Cup','C','product',3,1,1,NULL),(4,2,'Foreign product','F','product',90,1,1,NULL),(5,1,'Deleted','D','product',9,1,1,'2026-11-25'),(6,1,'Negative','N','variant',2,1,1,NULL),(7,1,'Mismatch','X','product',9,1,1,NULL),(8,1,'Invalid','I','product',4,1,1,NULL),(9,1,'Untracked','U','product',0,1,0,NULL);
            INSERT INTO product_variants VALUES(10,2,'Small',4,1),(11,2,'Large',5,1),(12,4,'Foreign variant',90,1),(13,6,'Negative variant',-1,1),(14,6,'Positive variant',3,1);
            INSERT INTO purchase_order_items VALUES(1,1,1,NULL,10,4),(2,1,2,10,5,2),(3,1,2,12,4,0),(4,1,4,NULL,3,0),(5,1,1,NULL,1,2),(6,1,2,NULL,1,0),(7,6,4,NULL,99,0);
            INSERT INTO stock_ledgers VALUES(1,1,1,'in',10,0,10,'2026-11-24',NULL,NULL,NULL,NULL),(2,1,1,'sale',-3,10,7,'2026-11-25',NULL,NULL,NULL,NULL),(3,1,2,'in',5,0,5,'2026-11-24',10,0,5,1),(4,1,2,'in',4,6,10,'2026-11-25',11,0,4,1),(5,2,1,'in',83,7,90,'2026-11-26',NULL,NULL,NULL,NULL),(6,1,7,'in',6,0,6,'2026-11-24',NULL,NULL,NULL,NULL),(7,1,8,'in',3,0,4,'2026-11-24',NULL,NULL,NULL,NULL),(8,1,2,'sale',-1,10,9,'2026-11-26',10,5,3,2);
            ''')
        self.before=hashlib.sha256(self.path.read_bytes()).hexdigest()
        self.db=sqlite3.connect(self.path.as_uri()+'?mode=ro',uri=True)
        self.db.row_factory=sqlite3.Row
        self.db.execute('PRAGMA query_only=ON')
        self.addCleanup(self.db.close)

    def rows(self,kind,*args):
        return [dict(x) for x in self.db.execute((SQL/(kind+'.sql')).read_text(),args)]
    def listing(self,kind,q='%',limit=31,offset=0):
        return self.rows(kind,1,q,q,limit,offset)
    def test_location_scope(self):
        r=self.listing('locations');self.assertEqual([x['id'] for x in r],[1,2]);self.assertEqual(r[0]['open_po'],1)
    def test_destination_and_supplier_scope(self):
        r={x['id']:x for x in self.listing('inbound')};self.assertEqual(r[2]['destination'],'invalid');self.assertIsNone(r[2]['warehouse_name']);self.assertIsNone(r[2]['supplier_name'])
        self.assertEqual(r[3]['destination'],'unassigned');self.assertEqual(r[4]['destination'],'inactive')
    def test_open_purchase_only(self):
        self.assertEqual([x['id'] for x in self.listing('inbound')],[1,2,4,3])
    def test_remaining_and_invalid(self):
        r=self.listing('inbound')[0];self.assertEqual(r['remaining_units'],17);self.assertEqual(r['invalid_lines'],1);self.assertEqual(r['line_count'],6)
    def test_inbound_lines(self):
        r={x['id']:x for x in self.rows('inbound-lines',1,1,31,0)}
        self.assertEqual(r[1]['remaining'],6);self.assertEqual(r[2]['remaining'],3);self.assertEqual(r[3]['evidence'],'invalid_variant');self.assertIsNone(r[3]['variant_name']);self.assertEqual(r[4]['evidence'],'invalid_product');self.assertIsNone(r[4]['product_name']);self.assertIsNone(r[5]['remaining']);self.assertEqual(r[6]['evidence'],'mode_mismatch')
    def test_foreign_po_details_empty(self):
        self.assertEqual(self.rows('inbound-lines',1,6,31,0),[])
    def test_stock_scope_and_filter(self):
        self.assertEqual({x['id'] for x in self.listing('stock')},{1,2,3,6,7,8});self.assertEqual([x['id'] for x in self.listing('stock','%Apple%')],[1])
    def test_stock_evidence(self):
        r={x['id']:x for x in self.listing('stock')};self.assertEqual(r[1]['evidence'],'latest_matches');self.assertEqual(r[1]['ledger_id'],2);self.assertEqual(r[2]['evidence'],'allocation_mismatch');self.assertEqual(r[3]['evidence'],'no_ledger');self.assertEqual(r[6]['evidence'],'negative_variant');self.assertEqual(r[7]['evidence'],'ledger_mismatch');self.assertEqual(r[8]['evidence'],'invalid_latest_move')
    def test_chain_and_variant_mutation(self):
        r={x['id']:x for x in self.rows('ledger',1,2,31,0)};self.assertEqual(r[4]['evidence'],'chain_gap');self.assertEqual(r[8]['evidence'],'invalid_variant_move');self.assertEqual(r[3]['evidence'],'recorded')
    def test_ledger_scope(self):
        self.assertEqual([x['id'] for x in self.rows('ledger',1,1,31,0)],[2,1]);self.assertEqual(self.rows('ledger',1,4,31,0),[])
    def test_deterministic_paging(self):
        all_rows=self.listing('stock');a=self.listing('stock',limit=2);b=self.listing('stock',limit=2,offset=2);self.assertEqual(a+b,all_rows[:4])
    def test_bound_search(self):
        self.assertEqual(self.listing('locations',"%' OR 1=1 --%"),[])
    def test_queries_do_not_modify_fixture(self):
        for kind in ('locations','stock','inbound'): self.listing(kind)
        self.rows('ledger',1,2,31,0);self.rows('inbound-lines',1,1,31,0)
        self.assertEqual(hashlib.sha256(self.path.read_bytes()).hexdigest(),self.before)
        with self.assertRaises(sqlite3.OperationalError): self.db.execute('DELETE FROM products')

if __name__=='__main__': unittest.main(verbosity=2)
