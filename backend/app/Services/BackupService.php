<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * File-based backups: a consistent SQLite snapshot (VACUUM INTO — safe while the app is running)
 * plus the public storage folder (product photos), zipped into storage/app/backups.
 *
 * Only SQLite databases are supported; for MySQL/PostgreSQL use the database's own dump tooling.
 */
class BackupService
{
    public const DIR = 'backups';

    public function directory(): string
    {
        $dir = storage_path('app/'.self::DIR);
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    public function supported(): bool
    {
        return DB::getDriverName() === 'sqlite';
    }

    public function databasePath(): ?string
    {
        $path = config('database.connections.sqlite.database');

        return $path && $path !== ':memory:' ? $path : null;
    }

    /** @return string Filename of the created archive */
    public function create(string $suffix = ''): string
    {
        if (!$this->supported()) {
            throw new RuntimeException('Backup otomatis hanya mendukung database SQLite. Untuk MySQL/PostgreSQL gunakan mysqldump / pg_dump.');
        }
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip belum aktif di server.');
        }

        $filename = 'backup_'.now()->format('Y-m-d_His').($suffix ? "_{$suffix}" : '').'.zip';
        $zipPath = $this->directory().DIRECTORY_SEPARATOR.$filename;
        $snapshot = $this->directory().DIRECTORY_SEPARATOR.'snapshot_'.uniqid().'.sqlite';

        try {
            // Consistent copy of the live database (a plain file copy could catch a write half-way)
            DB::statement('VACUUM INTO '.DB::getPdo()->quote($snapshot));

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat file backup.');
            }
            $zip->addFile($snapshot, 'database.sqlite');

            $public = storage_path('app/public');
            if (File::isDirectory($public)) {
                foreach (File::allFiles($public) as $file) {
                    $zip->addFile($file->getPathname(), 'storage/'.str_replace('\\', '/', $file->getRelativePathname()));
                }
            }
            $zip->close();
        } finally {
            File::delete($snapshot);
        }

        return $filename;
    }

    /** @return array<int, array{id:string, filename:string, size:int, type:string, created_at:string, status:string}> */
    public function list(): array
    {
        $backups = [];

        foreach (File::glob($this->directory().DIRECTORY_SEPARATOR.'backup_*.zip') ?: [] as $path) {
            $filename = basename($path);

            $createdAt = preg_match('/backup_(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})(\d{2})/', $filename, $m)
                ? "{$m[1]} {$m[2]}:{$m[3]}:{$m[4]}"
                : date('Y-m-d H:i:s', File::lastModified($path));

            $backups[] = [
                'id' => md5($filename),
                'filename' => $filename,
                'size' => (int) File::size($path),
                'type' => str_contains($filename, 'pre-restore') ? 'pre-restore' : (str_contains($filename, 'auto') ? 'auto' : 'manual'),
                'created_at' => $createdAt,
                'status' => 'completed',
            ];
        }

        usort($backups, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));

        return $backups;
    }

    public function find(string $id): ?array
    {
        return collect($this->list())->firstWhere('id', $id);
    }

    public function path(array $backup): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.$backup['filename'];
    }

    /** Replace the live database (and photos) with the archive's. A safety snapshot is taken first. */
    public function restore(array $backup): void
    {
        // A restore can erase committed receipts. Require explicit offline
        // maintenance and removal of the old external generation first.
        if (config('mobile_checkout.enabled') || config('mobile_checkout.epoch') !== null) {
            throw new RuntimeException('Nonaktifkan checkout dan hapus generasi server sebelum restore offline; buat generasi baru sesudah rekonsiliasi.');
        }

        $dbPath = $this->databasePath();
        if (!$this->supported() || !$dbPath) {
            throw new RuntimeException('Restore hanya tersedia untuk database SQLite berbasis file.');
        }

        $zip = new ZipArchive();
        if ($zip->open($this->path($backup)) !== true || $zip->locateName('database.sqlite') === false) {
            throw new RuntimeException('File backup tidak valid.');
        }

        $this->create('pre-restore');

        $tmp = storage_path('app/restore_temp');
        File::deleteDirectory($tmp);
        File::ensureDirectoryExists($tmp);

        try {
            // Extract entry by entry and refuse anything that would land outside the temp folder
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    continue;
                }
                $zip->extractTo($tmp, $name);
            }
            $zip->close();

            DB::disconnect();
            File::copy($tmp.'/database.sqlite', $dbPath);

            if (File::isDirectory($tmp.'/storage')) {
                File::copyDirectory($tmp.'/storage', storage_path('app/public'));
            }
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /** Keep the newest `$keep` automatic backups, delete older ones. Returns how many were removed. */
    public function pruneAutomatic(int $keep = 14): int
    {
        $auto = array_values(array_filter($this->list(), fn ($b) => $b['type'] === 'auto'));
        $removed = 0;

        foreach (array_slice($auto, $keep) as $old) {
            File::delete($this->path($old));
            $removed++;
        }

        return $removed;
    }
}
