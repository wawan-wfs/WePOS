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
}
