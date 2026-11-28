<?php

use App\Console\Commands\SeedDemoContentCommand;
use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        SeedDemoContentCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            ResolveTenant::class,
            CheckMaintenanceMode::class,
        ]);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'maintenance' => CheckMaintenanceMode::class,
            'permission' => CheckPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['admin_password', 'admin_password_confirmation']);
        $exceptions->dontFlash(['hr_personal', 'hr_bank', 'hr_statutory']);
        $exceptions->shouldRenderJsonWhen(fn (\Illuminate\Http\Request $request) => $request->is('shop/*/api/password/*') || $request->expectsJson());
    })->create();
