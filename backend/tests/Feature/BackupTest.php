<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\Concerns\PosFixtures;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use PosFixtures;
    // VACUUM INTO cannot run inside the transaction RefreshDatabase wraps tests in
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPos();
        File::deleteDirectory(storage_path('app/'.BackupService::DIR));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/'.BackupService::DIR));
        parent::tearDown();
    }

    public function test_backup_contains_a_consistent_database_snapshot_and_shows_in_the_list(): void
    {
        $this->actingAs($this->owner)->post('/backup/create')->assertSessionHas('success');

        $backups = app(BackupService::class)->list();
        $this->assertCount(1, $backups);
        $this->assertSame('manual', $backups[0]['type']);
        $this->assertSame('present_unverified', $backups[0]['status']);

        $zip = new ZipArchive();
        $zip->open(app(BackupService::class)->path($backups[0]));
        $this->assertNotFalse($zip->locateName('database.sqlite'));
        $zip->close();

        $this->actingAs($this->owner)->get('/backup')->assertOk()->assertInertia(
            fn ($p) => $p->component('Backup/Index')->has('backups', 1)->where('supported', true)
        );
    }

    public function test_restore_readiness_reflects_external_generation_without_claiming_integrity(): void
    {
        config(['mobile_checkout.enabled'=>false,
            'mobile_checkout.epoch'=>'f0cc6a44-1273-4ae3-8caa-d92ac815b20a']);
        $this->actingAs($this->owner)->get('/backup')->assertOk()->assertInertia(
            fn($p)=>$p->component('Backup/Index')->where('restore_config_blocked',true)
        );
    }

    public function test_backups_can_be_downloaded_and_deleted(): void
    {
        $this->actingAs($this->owner)->post('/backup/create');
        $backup = app(BackupService::class)->list()[0];

        $this->actingAs($this->owner)->get("/backup/{$backup['id']}/download")->assertOk()->assertDownload($backup['filename']);

        $this->actingAs($this->owner)->delete("/backup/{$backup['id']}")->assertSessionHas('success');
        $this->assertCount(0, app(BackupService::class)->list());
    }

    public function test_scheduled_command_keeps_only_the_newest_automatic_backups(): void
    {
        $dir = app(BackupService::class)->directory();
        foreach (range(1, 4) as $i) {
            File::put("{$dir}/backup_2026-01-0{$i}_020000_auto.zip", 'x');
        }
        File::put("{$dir}/backup_2026-01-01_030000.zip", 'manual keeps forever');

        Artisan::call('wepos:backup', ['--keep' => 2]);

        $names = array_column(app(BackupService::class)->list(), 'filename');
        $auto = array_filter($names, fn ($n) => str_contains($n, 'auto'));
        $this->assertCount(2, $auto); // the fresh one + one old
        $this->assertContains('backup_2026-01-01_030000.zip', $names);
    }

    public function test_restore_refuses_when_the_database_is_not_a_real_file(): void
    {
        $this->actingAs($this->owner)->post('/backup/create');
        $backup = app(BackupService::class)->list()[0];

        // the test database lives in memory, so overwriting "the database file" must be refused
        $this->actingAs($this->owner)->post("/backup/{$backup['id']}/restore")->assertSessionHas('error');
    }

    public function test_only_users_with_manage_settings_can_use_backups(): void
    {
        $this->actingAs($this->cashier)->get('/backup')->assertForbidden();
        $this->actingAs($this->cashier)->post('/backup/create')->assertForbidden();
    }
}
