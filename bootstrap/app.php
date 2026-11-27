<?php

use App\Http\Middleware\ResolveTenant;
use App\Tenancy\MissingTenantException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveTenant::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The API is consumed by the mobile app: always answer with JSON.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Policy denials (e.g. a read-only member adding an employee): plain message, no trace.
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'You don’t have permission to do this.'], 403);
            }
        });

        // A tenant-owned query without a tenant is a server bug; never leak details.
        $exceptions->render(function (MissingTenantException $e, Request $request) {
            report($e);

            return response()->json(['message' => 'Something went wrong. Please try again.'], 500);
        });
    })->create();
