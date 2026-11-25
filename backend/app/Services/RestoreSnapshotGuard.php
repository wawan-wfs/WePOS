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
}
