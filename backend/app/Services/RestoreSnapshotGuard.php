<?php

namespace App\Services;

use PDO;
use RuntimeException;

/** Compare immutable checkout evidence before replacing a database.
 * This is not a substitute for stopping every writer and reconciling cash.
 */
final class RestoreSnapshotGuard
{
    public static function verify(PDO $current, string $path): void
    {
        if (!is_file($path) || filesize($path) < 100 ||
            file_get_contents($path, false, null, 0, 16) !== "SQLite format 3\0") {
            throw new RuntimeException('Snapshot SQLite tidak valid.');
        }
        $candidate = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $candidate->exec('PRAGMA query_only=ON');
        if ($candidate->query('PRAGMA quick_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
            throw new RuntimeException('Integritas snapshot SQLite gagal.');
        }

        self::verifyWebKeys($current, $candidate);
        self::verifyOperationKeys($current,$candidate);
        self::verifyVariantStock($current,$candidate);
        self::verifyOpeningAllocations($current,$candidate);
        self::verifyPurchaseBatches($current,$candidate);
        self::verifySupplierReturns($current,$candidate);
        self::verifyWarehouseEvidence($current,$candidate);
        self::verifyOrderRoutes($current,$candidate);
        self::verifyFinanceEvidence($current,$candidate);
        self::verifyCreditOrders($current,$candidate);
        self::verifyCreditCashLogs($current,$candidate);
        self::verifyVariantModifierPolicy($current,$candidate);
        self::verifyVariantOptionPolicy($current,$candidate);

        $table = "SELECT 1 FROM sqlite_master WHERE type='table' AND name='mobile_checkout_receipts'";
        if (!$current->query($table)->fetchColumn()) {
            return; // Legacy database before checkout migration.
        }
        $rows = $current->query('SELECT store_id,user_id,request_key,payload_hash,order_id,receipt FROM mobile_checkout_receipts');
        $lookup = $candidate->query($table)->fetchColumn()
            ? $candidate->prepare('SELECT payload_hash,order_id,receipt FROM mobile_checkout_receipts WHERE store_id=? AND user_id=? AND request_key=?')
            : null;
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            if (!$lookup || $row['receipt'] === null) {
                throw new RuntimeException('Snapshot tidak mencakup bukti checkout saat ini. Rekonsiliasi offline diperlukan.');
            }
            $lookup->execute([$row['store_id'], $row['user_id'], $row['request_key']]);
            $old = $lookup->fetch(PDO::FETCH_ASSOC);
            $lookup->closeCursor();
            if (!$old || $old['payload_hash'] !== $row['payload_hash'] ||
                (string) $old['order_id'] !== (string) $row['order_id'] ||
                $old['receipt'] !== $row['receipt']) {
                throw new RuntimeException('Bukti checkout snapshot berbeda atau hilang. Rekonsiliasi offline diperlukan.');
            }
        }
        $rows->closeCursor();
    }

    private static function verifyWebKeys(PDO $current, PDO $candidate): void
    {
        $table = "SELECT 1 FROM sqlite_master WHERE type='table' AND name='pos_web_request_keys'";
        if (!$current->query($table)->fetchColumn()) {
            return;
        }
        $rows = $current->query('SELECT request_key,store_id,user_id,payload_hash,order_id FROM pos_web_request_keys');
        $lookup = $candidate->query($table)->fetchColumn()
            ? $candidate->prepare('SELECT store_id,user_id,payload_hash,order_id FROM pos_web_request_keys WHERE request_key=?')
            : null;
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            if (!$lookup || $row['order_id'] === null) {
                throw new RuntimeException('Snapshot tidak mencakup ledger kunci order web.');
            }
            $lookup->execute([$row['request_key']]);
            $saved = $lookup->fetch(PDO::FETCH_ASSOC);
            $lookup->closeCursor();
            if (!$saved || (string) $saved['store_id'] !== (string) $row['store_id'] ||
                (string) $saved['user_id'] !== (string) $row['user_id'] ||
                $saved['payload_hash'] !== $row['payload_hash'] ||
                (string) $saved['order_id'] !== (string) $row['order_id']) {
                throw new RuntimeException('Ledger kunci order web berbeda atau hilang. Rekonsiliasi offline diperlukan.');
            }
        }
        $rows->closeCursor();
    }

    private static function verifyOperationKeys(PDO $current,PDO $candidate): void
    {
        $table="SELECT 1 FROM sqlite_master WHERE type='table' AND name='mobile_operation_receipts'";
        if (!$current->query($table)->fetchColumn()) return;
        $rows=$current->query('SELECT store_id,user_id,request_key,operation,payload_hash,receipt FROM mobile_operation_receipts');
        $lookup=$candidate->query($table)->fetchColumn()?$candidate->prepare(
            'SELECT operation,payload_hash,receipt FROM mobile_operation_receipts WHERE store_id=? AND user_id=? AND request_key=?'):null;
        while ($row=$rows->fetch(PDO::FETCH_ASSOC)) {
            if (!$lookup || $row['receipt']===null) throw new RuntimeException('Snapshot tidak mencakup ledger operasi mobile.');
            $lookup->execute([$row['store_id'],$row['user_id'],$row['request_key']]);
            $saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if (!$saved || $saved['operation']!==$row['operation'] || $saved['payload_hash']!==$row['payload_hash'] ||
                $saved['receipt']!==$row['receipt']) throw new RuntimeException('Ledger operasi mobile berbeda atau hilang.');
        }
        $rows->closeCursor();
    }

    private static function verifyVariantStock(PDO $current,PDO $candidate): void
    {
        $columns=fn(PDO $db,string $table)=>array_column($db->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC),'name');
        if(!in_array('stock_mode',$columns($current,'products'),true))return;
        $products=$current->query("SELECT id,store_id FROM products WHERE stock_mode='variant'")->fetchAll(PDO::FETCH_ASSOC);
        if(!$products)return;
        if(!in_array('stock_mode',$columns($candidate,'products'),true)||
            !in_array('variant_stock_revision',$columns($candidate,'stock_ledgers'),true)||
            !in_array('stock_revision',$columns($candidate,'product_variants'),true))
            throw new RuntimeException('Snapshot tidak mendukung stok varian.');
        $find=$candidate->prepare("SELECT stock_quantity FROM products WHERE id=? AND store_id=? AND stock_mode='variant'");
        $sum=$candidate->prepare('SELECT COALESCE(SUM(stock_quantity),0),COALESCE(MIN(stock_quantity),0) FROM product_variants WHERE product_id=?');
        foreach($products as $p){
            $find->execute([$p['id'],$p['store_id']]);$balance=$find->fetchColumn();$find->closeCursor();
            $sum->execute([$p['id']]);$allocated=$sum->fetch(PDO::FETCH_NUM);$sum->closeCursor();
            if($balance===false||!$allocated||(int)$balance!==(int)$allocated[0]||(int)$allocated[1]<0)
                throw new RuntimeException('Saldo stok varian snapshot tidak konsisten.');
        }
        $fields='store_id,product_id,variant_id,user_id,type,quantity,quantity_before,quantity_after,variant_quantity_before,variant_quantity_after,variant_stock_revision,unit_cost,reference_type,reference_id';
        $rows=$current->query("SELECT id,$fields FROM stock_ledgers WHERE variant_stock_revision IS NOT NULL");
        $lookup=$candidate->prepare("SELECT id,$fields FROM stock_ledgers WHERE id=?");
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if(!$saved||$row!==$saved)throw new RuntimeException('Bukti mutasi stok varian berbeda atau hilang.');
        }
        $rows->closeCursor();
    }

    private static function verifyOpeningAllocations(PDO $current,PDO $candidate): void
    {
        $table="SELECT 1 FROM sqlite_master WHERE type='table' AND name='variant_opening_allocations'";
        if(!$current->query($table)->fetchColumn())return;
        $rows=$current->query('SELECT * FROM variant_opening_allocations');
        $find=$candidate->query($table)->fetchColumn()?$candidate->prepare('SELECT * FROM variant_opening_allocations WHERE id=?'):null;
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$find)throw new RuntimeException('Snapshot kehilangan alokasi awal varian.');
            $find->execute([$row['id']]);$saved=$find->fetch(PDO::FETCH_ASSOC);$find->closeCursor();
            if($row!==$saved)throw new RuntimeException('Bukti alokasi awal varian berbeda.');
        }
        $rows->closeCursor();
    }

    private static function verifyPurchaseBatches(PDO $current,PDO $candidate): void
    {
        $table="SELECT 1 FROM sqlite_master WHERE type='table' AND name='purchase_receipt_batches'";
        if(!$current->query($table)->fetchColumn())return;
        $rows=$current->query('SELECT * FROM purchase_receipt_batches');
        $find=$candidate->query($table)->fetchColumn()?$candidate->prepare('SELECT * FROM purchase_receipt_batches WHERE id=?'):null;
        $ledger=null;
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$find)throw new RuntimeException('Snapshot kehilangan bukti penerimaan.');
            $find->execute([$row['id']]);$saved=$find->fetch(PDO::FETCH_ASSOC);$find->closeCursor();
            if($saved!==$row)throw new RuntimeException('Bukti penerimaan berbeda.');
            $evidence=json_decode($row['evidence'],true,512,JSON_THROW_ON_ERROR);
            if(empty($evidence['lines']))throw new RuntimeException('Bukti penerimaan kosong.');
            foreach($evidence['lines'] as $line){
                $ledger??=$candidate->prepare("SELECT store_id,product_id,variant_id,quantity,reference_id,reference_type,unit_cost FROM stock_ledgers WHERE id=?");
                $ledger->execute([$line['ledger_id']]);$l=$ledger->fetch(PDO::FETCH_ASSOC);$ledger->closeCursor();
                if(!$l||(int)$l['store_id']!==(int)$row['store_id']||(int)$l['product_id']!==(int)$line['product_id']||
                    (int)$l['variant_id']!==(int)$line['variant_id']||(int)$l['quantity']!==(int)$line['quantity']||
                    (int)$l['reference_id']!==(int)$row['id']||$l['reference_type']!=='purchase_receipt_batch'||
                    (float)$l['unit_cost']!==(float)$line['unit_cost'])throw new RuntimeException('Ledger penerimaan hilang atau berbeda.');
            }
        }
        $rows->closeCursor();
    }

    private static function verifySupplierReturns(PDO $current,PDO $candidate): void
    {
        $table="SELECT 1 FROM sqlite_master WHERE type='table' AND name='supplier_return_batches'";
        if(!$current->query($table)->fetchColumn())return;
        $rows=$current->query('SELECT * FROM supplier_return_batches');
        $lookup=$candidate->query($table)->fetchColumn()?$candidate->prepare('SELECT * FROM supplier_return_batches WHERE id=?'):null;
        $ledger=null;
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$lookup)throw new RuntimeException('Snapshot kehilangan bukti retur supplier.');
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($row!==$saved)throw new RuntimeException('Bukti retur supplier berbeda.');
            if($row['state']!=='approved')continue;
            $e=json_decode($row['evidence'],true,512,JSON_THROW_ON_ERROR);
            if(empty($e['lines'])||($e['settlement_recorded']??null)!==false)throw new RuntimeException('Bukti retur tidak valid.');
            foreach($e['lines'] as $line){
                $ledger??=$candidate->prepare('SELECT store_id,product_id,variant_id,type,quantity,reference_type,reference_id,unit_cost FROM stock_ledgers WHERE id=?');
                $ledger->execute([$line['return_ledger_id']]);$l=$ledger->fetch(PDO::FETCH_ASSOC);$ledger->closeCursor();
                if(!$l||(int)$l['store_id']!==(int)$row['store_id']||(int)$l['product_id']!==(int)$line['product_id']||
                    (int)$l['variant_id']!==(int)$line['variant_id']||$l['type']!=='out'||(int)$l['quantity']!==-(int)$line['quantity']||
                    $l['reference_type']!=='supplier_return_batch'||(int)$l['reference_id']!==(int)$row['id']||
                    PurchaseAmounts::minor((string)$l['unit_cost'])!==PurchaseAmounts::minor($line['unit_cost']))
                    throw new RuntimeException('Ledger retur supplier berbeda.');
            }
        }
        $rows->closeCursor();
    }

    private static function verifyVariantOptionPolicy(PDO $current,PDO $candidate): void
    {
        $has=fn(PDO $db)=>in_array('modifier_option_ids',array_column($db->query('PRAGMA table_info(product_variants)')->fetchAll(PDO::FETCH_ASSOC),'name'),true);
        if(!$has($current))return;
        $rows=$current->query('SELECT id,product_id,modifier_option_ids FROM product_variants WHERE modifier_option_ids IS NOT NULL');
        $lookup=$has($candidate)?$candidate->prepare('SELECT id,product_id,modifier_option_ids FROM product_variants WHERE id=?'):null;
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$lookup)throw new RuntimeException('Snapshot kehilangan opsi varian.');
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($row!==$saved)throw new RuntimeException('Kebijakan opsi varian berbeda.');
        }
        $rows->closeCursor();
    }

    private static function verifyVariantModifierPolicy(PDO $current,PDO $candidate): void
    {
        $has=fn(PDO $db)=>in_array('modifier_group_ids',array_column($db->query('PRAGMA table_info(product_variants)')->fetchAll(PDO::FETCH_ASSOC),'name'),true);
        if(!$has($current))return;
        $rows=$current->query('SELECT id,product_id,modifier_group_ids FROM product_variants WHERE modifier_group_ids IS NOT NULL');
        $lookup=$has($candidate)?$candidate->prepare('SELECT id,product_id,modifier_group_ids FROM product_variants WHERE id=?'):null;
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$lookup)throw new RuntimeException('Snapshot kehilangan kebijakan modifier varian.');
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($row!==$saved)throw new RuntimeException('Kebijakan modifier varian berbeda.');
        }
        $rows->closeCursor();
    }

    private static function verifyCreditCashLogs(PDO $current,PDO $candidate): void
    {
        if(!$current->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='pos_credit_cash_movements'")->fetchColumn())return;
        $rows=$current->query('SELECT l.* FROM cash_drawer_logs l JOIN pos_credit_cash_movements m ON m.cash_log_id=l.id');
        $lookup=$candidate->prepare('SELECT * FROM cash_drawer_logs WHERE id=?');
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($row!==$saved)throw new RuntimeException('Bukti drawer kredit berbeda.');
        }
        $rows->closeCursor();
    }

    private static function verifyCreditOrders(PDO $current,PDO $candidate): void
    {
        $has=fn(PDO $db)=>in_array('credit_state',array_column($db->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_ASSOC),'name'),true);
        if(!$has($current))return;
        $rows=$current->query('SELECT id,store_id,customer_id,total,status,payment_status,credit_state FROM orders WHERE credit_state IS NOT NULL');
        $lookup=$has($candidate)?$candidate->prepare('SELECT id,store_id,customer_id,total,status,payment_status,credit_state FROM orders WHERE id=?'):null;
        $count=0;while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$lookup)throw new RuntimeException('Snapshot kehilangan status kredit POS.');
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($saved!==$row)throw new RuntimeException('Snapshot mengubah status kredit POS.');$count++;
        }
        if($lookup&&$count!==(int)$candidate->query('SELECT COUNT(*) FROM orders WHERE credit_state IS NOT NULL')->fetchColumn())throw new RuntimeException('Jumlah order kredit berbeda.');
    }

    private static function verifyFinanceEvidence(PDO $current,PDO $candidate): void
    {
        foreach(['accounting_entries','accounting_lines','finance_authorizations','standard_cost_snapshots','warehouse_opening_evidence','actual_cost_snapshots','supplier_payable_entries','inventory_gl_profiles','inventory_gl_entries','receivable_gl_entries','entity_gl_entries','pos_credit_accounts','pos_credit_entries','provider_status_evidence','pos_credit_cash_movements','warehouse_historical_sale_evidence','pos_credit_tender_references','provider_payout_entries'] as $table){
            $exists="SELECT 1 FROM sqlite_master WHERE type='table' AND name='".$table."'";
            if(!$current->query($exists)->fetchColumn())continue;
            $rows=$current->query("SELECT * FROM $table");
            $lookup=$candidate->query($exists)->fetchColumn()?$candidate->prepare("SELECT * FROM $table WHERE id=?"):null;
            $count=0;
            while($row=$rows->fetch(PDO::FETCH_ASSOC)){
                if(!$lookup)throw new RuntimeException('Snapshot kehilangan bukti finansial.');
                $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
                if($saved!==$row)throw new RuntimeException('Bukti finansial snapshot berbeda.');
                $count++;
            }
            $rows->closeCursor();
            if($lookup&&$count!==(int)$candidate->query("SELECT COUNT(*) FROM $table")->fetchColumn())
                throw new RuntimeException('Jumlah bukti finansial snapshot berbeda.');
        }
    }

    private static function verifyOrderRoutes(PDO $current,PDO $candidate): void
    {
        $has=fn(PDO $db)=>in_array('warehouse_id',array_column($db->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_ASSOC),'name'),true);
        if(!$has($current))return;
        $rows=$current->query('SELECT id,store_id,warehouse_id FROM orders WHERE warehouse_id IS NOT NULL');
        $lookup=$has($candidate)?$candidate->prepare('SELECT id,store_id,warehouse_id FROM orders WHERE id=?'):null;
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            if(!$lookup)throw new RuntimeException('Snapshot kehilangan lokasi order.');
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($saved!==$row)throw new RuntimeException('Lokasi order snapshot berbeda.');
        }
        $rows->closeCursor();
    }

    private static function verifyWarehouseEvidence(PDO $current,PDO $candidate): void
    {
        foreach(['warehouse_stock_profiles'=>'product_id','warehouse_stock_movements'=>'id'] as $table=>$key){
            $exists="SELECT 1 FROM sqlite_master WHERE type='table' AND name='".$table."'";
            if(!$current->query($exists)->fetchColumn())continue;
            $rows=$current->query("SELECT * FROM $table");
            $lookup=$candidate->query($exists)->fetchColumn()?$candidate->prepare("SELECT * FROM $table WHERE $key=?"):null;
            while($row=$rows->fetch(PDO::FETCH_ASSOC)){
                if(!$lookup)throw new RuntimeException('Snapshot kehilangan ledger lokasi.');
                $lookup->execute([$row[$key]]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
                if($saved!==$row)throw new RuntimeException('Bukti ledger lokasi berbeda.');
            }
            $rows->closeCursor();
        }
        $exists="SELECT 1 FROM sqlite_master WHERE type='table' AND name='warehouse_stock_profiles'";
        if(!$current->query($exists)->fetchColumn()||!$current->query('SELECT 1 FROM warehouse_stock_profiles LIMIT 1')->fetchColumn())return;
        // Do not allow a restore to erase profiles or silently replace current location balances.
        $rows=$current->query('SELECT * FROM warehouse_stock_balances');
        $lookup=$candidate->prepare('SELECT * FROM warehouse_stock_balances WHERE id=?');
        while($row=$rows->fetch(PDO::FETCH_ASSOC)){
            $lookup->execute([$row['id']]);$saved=$lookup->fetch(PDO::FETCH_ASSOC);$lookup->closeCursor();
            if($saved!==$row)throw new RuntimeException('Saldo lokasi berbeda; rekonsiliasi offline diperlukan.');
        }
        $rows->closeCursor();
        if((int)$current->query('SELECT COUNT(*) FROM warehouse_stock_balances')->fetchColumn()!==(int)$candidate->query('SELECT COUNT(*) FROM warehouse_stock_balances')->fetchColumn())
            throw new RuntimeException('Jumlah baris saldo lokasi berbeda.');
    }
}
