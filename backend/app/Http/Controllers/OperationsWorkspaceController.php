<?php

namespace App\Http\Controllers;

use App\Services\OperationsWorkspace;
use App\Services\WorkspaceCsv;
use Illuminate\Http\Request;
use Inertia\Inertia;

class OperationsWorkspaceController extends Controller
{
    public function index(Request $request, OperationsWorkspace $workspace)
    {
        $data = $request->validate(['module'=>['sometimes','string','max:30'],
            'q'=>['sometimes','nullable','string','max:80'], 'page'=>['sometimes','integer','min:1','max:100000']]);
        $user = $request->user();
        abort_unless($user->is_active && $user->store?->is_active, 403);
        $modules = $workspace->modules($user);
        $module = $data['module'] ?? ($modules[0] ?? null);
        return Inertia::render('Operations/Index', [
            'modules'=>$modules, 'result'=>$module === null ? null : $workspace->listing($user,$module,$data),
            'query'=>$data['q'] ?? '',
        ]);
    }

    public function export(Request $request, OperationsWorkspace $workspace)
    {
        $data = $request->validate(['module'=>['required','string','max:30'],
            'q'=>['sometimes','nullable','string','max:80'],'page'=>['sometimes','integer','min:1','max:100000']]);
        $user = $request->user();
        abort_unless($user->is_active && $user->store?->is_active,403);
        $result = $workspace->listing($user,$data['module'],$data);
        return response()->streamDownload(function () use ($result) {
            $stream = fopen('php://output','wb');
            WorkspaceCsv::write($stream,$result['data']->all());
            fclose($stream);
        }, 'wepos-'.$result['module'].'-page-'.$result['meta']['current_page'].'.csv', [
            'Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store, private',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
