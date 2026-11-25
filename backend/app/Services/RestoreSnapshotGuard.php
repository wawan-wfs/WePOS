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
}
