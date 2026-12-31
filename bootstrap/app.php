<?php

use App\Http\Middleware\EnsurePlatformAdministrator;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureWorkspaceMember;
use App\Http\Middleware\EnsureWorkspaceRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: ['unsubscribe/*']);
        $middleware->alias([
            'platform.admin' => EnsurePlatformAdministrator::class,
            'password.changed' => EnsurePasswordChanged::class,
            'workspace.member' => EnsureWorkspaceMember::class,
            'workspace.role' => EnsureWorkspaceRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
