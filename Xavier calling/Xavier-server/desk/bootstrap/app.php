<?php

use App\Http\Middleware\AllowEmployeeCors;
use App\Http\Middleware\AuthenticateApi;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsurePermission;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AllowEmployeeCors::class);
        $middleware->validateCsrfTokens(except: [
            'hooks/*',
            'movoice/webhook',
            'api/*',
        ]);
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'permission' => EnsurePermission::class,
            'api.token' => AuthenticateApi::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $e) {
            // #region agent log
            try {
                $path = dirname(base_path()).DIRECTORY_SEPARATOR.'debug-ee7c72.log';
                $desk = app_path('Support/Desk.php');
                $call = app_path('Models/Call.php');
                file_put_contents($path, json_encode([
                    'sessionId' => 'ee7c72',
                    'runId' => 'pre-fix',
                    'hypothesisId' => 'A-E',
                    'location' => 'bootstrap/app.php:report',
                    'message' => 'panel exception',
                    'data' => [
                        'class' => $e::class,
                        'error' => mb_substr($e->getMessage(), 0, 300),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                        'url' => request()->path(),
                        'deskBytes' => is_file($desk) ? filesize($desk) : -1,
                        'callBytes' => is_file($call) ? filesize($call) : -1,
                        'deskLoaded' => class_exists(\App\Support\Desk::class, false),
                        'callLoaded' => class_exists(\App\Models\Call::class, false),
                    ],
                    'timestamp' => (int) round(microtime(true) * 1000),
                ], JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND);
            } catch (\Throwable) {
            }
            // #endregion
        });
    })->create();
