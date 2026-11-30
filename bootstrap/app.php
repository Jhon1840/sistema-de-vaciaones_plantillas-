<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use Filament\Http\Middleware\SetUpPanel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        $middleware->web(append: [SetUpPanel::class.':workforce']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if ($request->isMethodSafe() && ! $request->expectsJson()
                && $request->routeIs('admin.accounts.*', 'admin.access.*')) {
                return response()->view('errors.administrative-access', status: 403);
            }
        });
    })->create();
