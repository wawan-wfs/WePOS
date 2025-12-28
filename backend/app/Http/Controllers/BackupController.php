<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use ZipArchive;

class BackupController extends Controller
{
    private string $backupPath = 'backups';
    private string $databasePath;

    public function __construct()
    {
        $this->databasePath = database_path('database.sqlite');
    }

    /**
     * Display backup page
     */
    public function index(Request $request): Response
    {
        $backups = $this->getBackups();

        $totalSize = collect($backups)->sum('size');
        $lastBackup = collect($backups)->first();

        $stats = [
            'total_backups' => count($backups),
            'total_size' => $totalSize,
            'last_backup' => $lastBackup['created_at'] ?? null,
            'next_backup' => now()->addDay()->setTime(12, 0, 0)->format('Y-m-d H:i:s'),
        ];

        return Inertia::render('Backup/Index', [
            'backups' => $backups,
            'stats' => $stats,
        ]);
    }

    /**
     * Get list of backups
     */
    private function getBackups(): array
    {
        $backups = [];
        $files = Storage::disk('local')->files($this->backupPath);

        foreach ($files as $file) {
            $filename = basename($file);
            if (!str_ends_with($filename, '.zip')) {
                continue;
            }

            $fullPath = storage_path('app/' . $file);
            $size = File::exists($fullPath) ? File::size($fullPath) : 0;

            // Parse date from filename: backup_YYYY-MM-DD_HHMMSS.zip
            $dateMatch = [];
            preg_match('/backup_(\d{4}-\d{2}-\d{2})_(\d{6})\.zip/', $filename, $dateMatch);

            $createdAt = null;
            if (count($dateMatch) >= 3) {
                $date = $dateMatch[1];
                $time = substr($dateMatch[2], 0, 2) . ':' . substr($dateMatch[2], 2, 2) . ':' . substr($dateMatch[2], 4, 2);
                $createdAt = $date . ' ' . $time;
            } else {
                $createdAt = date('Y-m-d H:i:s', File::lastModified($fullPath));
            }

            $backups[] = [
                'id' => md5($filename),
                'filename' => $filename,
                'size' => $size,
                'type' => 'full',
                'created_at' => $createdAt,
                'status' => 'completed',
            ];
        }

        // Sort by created_at descending
        usort($backups, function ($a, $b) {
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        });

        return $backups;
    }

    /**
     * Create a new backup
     */
    public function create(Request $request)
    {
        try {
            $timestamp = now()->format('Y-m-d_His');
            $filename = "backup_{$timestamp}.zip";
            $zipPath = storage_path("app/{$this->backupPath}/{$filename}");

            // Create ZIP archive
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
                return back()->with('error', 'Gagal membuat file backup.');
            }

            // Add database file
            if (File::exists($this->databasePath)) {
                $zip->addFile($this->databasePath, 'database.sqlite');
            }

            // Add storage files (products, etc)
            $storagePath = storage_path('app/public');
            if (File::isDirectory($storagePath)) {
                $this->addDirectoryToZip($zip, $storagePath, 'storage');
            }

            $zip->close();

            return back()->with('success', 'Backup berhasil dibuat: ' . $filename);
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal membuat backup: ' . $e->getMessage());
        }
    }

    /**
     * Add directory to zip recursively
     */
    private function addDirectoryToZip(ZipArchive $zip, string $path, string $prefix = ''): void
    {
        $files = File::allFiles($path);
        foreach ($files as $file) {
            $relativePath = $prefix . '/' . $file->getRelativePathname();
            $zip->addFile($file->getPathname(), $relativePath);
        }
    }

    /**
     * Download a backup
     */
    public function download(string $id)
    {
        $backups = $this->getBackups();
        $backup = collect($backups)->firstWhere('id', $id);

        if (!$backup) {
            return back()->with('error', 'Backup tidak ditemukan.');
        }

        $filePath = storage_path("app/{$this->backupPath}/{$backup['filename']}");

        if (!File::exists($filePath)) {
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        return response()->download($filePath);
    }

    /**
     * Delete a backup
     */
    public function destroy(string $id)
    {
        $backups = $this->getBackups();
        $backup = collect($backups)->firstWhere('id', $id);

        if (!$backup) {
            return back()->with('error', 'Backup tidak ditemukan.');
        }

        $filePath = storage_path("app/{$this->backupPath}/{$backup['filename']}");

        if (File::exists($filePath)) {
            File::delete($filePath);
        }

        return back()->with('success', 'Backup berhasil dihapus.');
    }

    /**
     * Restore from backup
     */
    public function restore(Request $request, string $id)
    {
        $backups = $this->getBackups();
        $backup = collect($backups)->firstWhere('id', $id);

        if (!$backup) {
            return back()->with('error', 'Backup tidak ditemukan.');
        }

        $zipPath = storage_path("app/{$this->backupPath}/{$backup['filename']}");

        if (!File::exists($zipPath)) {
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) !== true) {
                return back()->with('error', 'Gagal membuka file backup.');
            }

            $tempDir = storage_path('app/restore_temp');
            File::ensureDirectoryExists($tempDir);

            $zip->extractTo($tempDir);
            $zip->close();

            // Restore database
            $dbBackupPath = $tempDir . '/database.sqlite';
            if (File::exists($dbBackupPath)) {
                // Create backup of current database first
                if (File::exists($this->databasePath)) {
                    File::copy($this->databasePath, $this->databasePath . '.bak');
                }
                File::copy($dbBackupPath, $this->databasePath);
            }

            // Restore storage files
            $storageBackupPath = $tempDir . '/storage';
            if (File::isDirectory($storageBackupPath)) {
                $publicStorage = storage_path('app/public');
                File::copyDirectory($storageBackupPath, $publicStorage);
            }

            // Cleanup temp directory
            File::deleteDirectory($tempDir);

            return back()->with('success', 'Restore berhasil! Data telah dipulihkan dari backup.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal restore: ' . $e->getMessage());
        }
    }
}
