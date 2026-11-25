<?php

namespace App\Http\Controllers;

use App\Services\OperationsWorkspace;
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
}
