<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupRestoreTest extends TestCase
{
    public function test_restore_recovers_file_backed_sqlite_and_photos_and_creates_a_safety_snapshot(): void
    {
        $directory = sys_get_temp_dir().'/wepos-backup-test-'.bin2hex(random_bytes(8));
        $dbPath = $directory.'/test.sqlite';
        $storage = $directory.'/storage';
        $photo = $storage.'/app/public/products/photo.txt';
        $originalStorage = storage_path();

        try {
            File::ensureDirectoryExists(dirname($photo));
            File::put($dbPath, '');
            File::put($photo, 'photo at backup time');

            $this->app->useStoragePath($storage);
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $dbPath,
                'database.connections.sqlite.url' => null,
            ]);
            DB::purge('sqlite');
            DB::statement('CREATE TABLE restore_probe (value TEXT NOT NULL)');
            DB::table('restore_probe')->insert(['value' => 'before backup']);

            $service = app(BackupService::class);
            $filename = $service->create();
            $backup = collect($service->list())->firstWhere('filename', $filename);
            $this->assertNotNull($backup);

            DB::table('restore_probe')->update(['value' => 'after backup']);
            File::put($photo, 'modified photo');

            $service->restore($backup);

            $this->assertSame('before backup', DB::table('restore_probe')->value('value'));
            $this->assertSame('photo at backup time', File::get($photo));
            $this->assertContains('pre-restore', array_column($service->list(), 'type'));
        } finally {
            DB::purge('sqlite');
            $this->app->useStoragePath($originalStorage);
            File::deleteDirectory($directory);
        }
    }

    public function test_restore_refuses_an_existing_checkout_generation_even_with_sales_disabled(): void
    {
        config(['mobile_checkout.enabled' => false,
            'mobile_checkout.epoch' => 'f0cc6a44-1273-4ae3-8caa-d92ac815b20a']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('hapus generasi server');
        app(BackupService::class)->restore([]);
    }
}
