<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// PHP 8.6 emits an E_WARNING when Laravel's SessionHandlerInterface drivers are first compiled
// without create_sid()/validateId(). Preloading them before HandleExceptions prevents ErrorException.
if (PHP_VERSION_ID >= 80600) {
    set_error_handler(static fn (): bool => true, E_WARNING);
    try {
        foreach ([
            \Illuminate\Session\ArraySessionHandler::class,
            \Illuminate\Session\CacheBasedSessionHandler::class,
            \Illuminate\Session\CookieSessionHandler::class,
            \Illuminate\Session\DatabaseSessionHandler::class,
            \Illuminate\Session\FileSessionHandler::class,
            \Illuminate\Session\NullSessionHandler::class,
        ] as $handler) {
            class_exists($handler);
        }
    } finally {
        restore_error_handler();
    }
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        $middleware->api(append: [
            \App\Http\Middleware\SecurityHeaders::class,
        ]);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (\Illuminate\Http\Request $request, \Throwable $e) => $request->is('api/*') || $request->expectsJson());

        // Friendly branded error pages instead of the framework's bare ones (JSON/API callers keep JSON)
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*')) {
                $response->headers->set('Cache-Control', 'no-store, private');

                return $response;
            }

            if ($request->expectsJson() && !$request->header('X-Inertia')) {
                return $response;
            }

            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('error', 'Sesi Anda berakhir. Muat ulang halaman lalu ulangi aksi tersebut.');
            }

            // With APP_DEBUG on, keep Laravel's detailed 500 page for developers
            $branded = app()->hasDebugModeEnabled() ? [403, 404] : [403, 404, 500, 503];
            if (in_array($status, $branded, true)) {
                return \Inertia\Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
