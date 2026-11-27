<?php

namespace Tests\Unit;

use App\Services\RestoreSnapshotGuard;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RestoreSnapshotGuardTest extends TestCase
{
    public function test_snapshot_must_preserve_existing_checkout_evidence(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'wepos-restore-');
        try {
            $current = new PDO('sqlite::memory:');
            $candidate = new PDO('sqlite:'.$path);
            $schema = 'CREATE TABLE mobile_checkout_receipts (store_id INTEGER,user_id INTEGER,request_key TEXT,payload_hash TEXT,order_id INTEGER,receipt TEXT)';
            foreach ([$current, $candidate] as $db) {
                $db->exec($schema);
                $db->exec("INSERT INTO mobile_checkout_receipts VALUES(1,2,'key','hash',3,'paid')");
            }
            RestoreSnapshotGuard::verify($current, $path);
            $candidate->exec("DELETE FROM mobile_checkout_receipts");
            $candidate = null;
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Bukti checkout snapshot berbeda');
            RestoreSnapshotGuard::verify($current, $path);
        } finally {
            $candidate = null;
            @unlink($path);
        }
    }

    public function test_invalid_snapshot_is_rejected_without_creating_file(): void
    {
        $path = sys_get_temp_dir().'/wepos-missing-'.bin2hex(random_bytes(12));
        try {
            RestoreSnapshotGuard::verify(new PDO('sqlite::memory:'), $path);
            $this->fail('Missing snapshot accepted.');
        } catch (RuntimeException $e) {
            $this->assertFileDoesNotExist($path);
        }
    }

    public function test_snapshot_cannot_erase_web_order_key_claim(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'wepos-web-key-');
        try {
            $current = new PDO('sqlite::memory:');
            $candidate = new PDO('sqlite:'.$path);
            $schema = 'CREATE TABLE pos_web_request_keys (request_key TEXT PRIMARY KEY,store_id INTEGER,user_id INTEGER,payload_hash TEXT,order_id INTEGER)';
            foreach ([$current, $candidate] as $db) {
                $db->exec($schema);
                $db->exec("INSERT INTO pos_web_request_keys VALUES('web-key',1,2,'hash',3)");
            }
            $db = null;
            RestoreSnapshotGuard::verify($current, $path);
            $candidate->exec("UPDATE pos_web_request_keys SET payload_hash='different'");
            $candidate = null;
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Ledger kunci order web berbeda');
            RestoreSnapshotGuard::verify($current, $path);
        } finally {
            $candidate = null;
            @unlink($path);
        }
    }

    public function test_snapshot_cannot_erase_operation_receipt(): void
    {
        $path=tempnam(sys_get_temp_dir(),'wepos-operation-');
        try{
            $current=new PDO('sqlite::memory:');
            $candidate=new PDO('sqlite:'.$path);
            foreach([$current,$candidate] as $db){
                $db->exec('CREATE TABLE mobile_operation_receipts (store_id INTEGER,user_id INTEGER,request_key TEXT,operation TEXT,payload_hash TEXT,receipt TEXT)');
                $db->exec("INSERT INTO mobile_operation_receipts VALUES(1,2,'key','stock_count','hash','recorded')");
            }
            RestoreSnapshotGuard::verify($current,$path);
            $candidate->exec("UPDATE mobile_operation_receipts SET receipt='different'");
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Ledger operasi mobile berbeda');
            RestoreSnapshotGuard::verify($current,$path);
        }finally{
            $db=null;$candidate=null;@unlink($path);
        }
    }
}
