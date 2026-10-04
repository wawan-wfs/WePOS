<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'wepos:backup {--keep=14 : Number of automatic backups to keep}';

    protected $description = 'Create a database + uploads backup and prune old automatic ones';

    public function handle(BackupService $backups): int
    {
        try {
            $file = $backups->create('auto');
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $removed = $backups->pruneAutomatic((int) $this->option('keep'));
        $this->info("Backup created: {$file}".($removed ? " ({$removed} old removed)" : ''));

        return self::SUCCESS;
    }
}
