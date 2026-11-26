<?php

namespace App\Http\Controllers;

use App\Services\ActivityLogger;
use App\Services\BackupService;
use App\Services\ServerScopePolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;

class BackupController extends Controller
{
    public function __construct(private BackupService $backups)
    {
    }

    public function index(Request $request): Response
    {
        ServerScopePolicy::require($request->user());
        $backups = $this->backups->list();
        $next = today()->setTime(2, 0);
        if ($next->isPast()) {
            $next = $next->addDay();
        }

        return Inertia::render('Backup/Index', [
            'backups' => $backups,
            'stats' => [
                'total_backups' => count($backups),
                'total_size' => array_sum(array_column($backups, 'size')),
                'last_backup' => $backups[0]['created_at'] ?? null,
                // matches the daily schedule in routes/console.php
                'next_backup' => $this->backups->supported() ? $next->format('Y-m-d H:i:s') : null,
            ],
            'supported' => $this->backups->supported(),
            'driver' => config('database.default'),
            'restore_config_blocked' => (bool)config('mobile_checkout.enabled') || config('mobile_checkout.epoch') !== null,
        ]);
    }

    public function create(Request $request)
    {
        ServerScopePolicy::require($request->user());
        try {
            $filename = $this->backups->create();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat backup: '.$e->getMessage());
        }

        ActivityLogger::log('system', 'backup', "Membuat backup {$filename}", null, [], $request->user());

        return back()->with('success', "Backup berhasil dibuat: {$filename}");
    }

    public function download(Request $request,string $id)
    {
        ServerScopePolicy::require($request->user());
        $backup = $this->backups->find($id);
        if (!$backup || !File::exists($this->backups->path($backup))) {
            return back()->with('error', 'Backup tidak ditemukan.');
        }

        return response()->download($this->backups->path($backup),null,['Cache-Control'=>'no-store, private']);
    }

    public function destroy(Request $request, string $id)
    {
        ServerScopePolicy::require($request->user());
        $backup = $this->backups->find($id);
        if (!$backup) {
            return back()->with('error', 'Backup tidak ditemukan.');
        }

        File::delete($this->backups->path($backup));
        ActivityLogger::log('system', 'backup_deleted', "Menghapus backup {$backup['filename']}", null, [], $request->user());

        return back()->with('success', 'Backup berhasil dihapus.');
    }

    public function restore(Request $request, string $id)
    {
        ServerScopePolicy::require($request->user());
        $backup = $this->backups->find($id);
        if (!$backup) {
            return back()->with('error', 'Backup tidak ditemukan.');
        }

        try {
            $this->backups->restore($backup);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal restore: '.$e->getMessage());
        }

        return back()->with('success', 'Restore berhasil. Data dipulihkan; salinan pengaman sebelum restore tersimpan di daftar backup.');
    }
}
