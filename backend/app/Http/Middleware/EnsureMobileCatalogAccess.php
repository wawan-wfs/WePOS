<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileCatalogAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()->checkPermissionTo('access_pos', 'web'), 403);

        return $next($request);
    }
}
