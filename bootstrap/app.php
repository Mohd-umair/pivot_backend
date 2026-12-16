<?php

declare(strict_types=1);

use App\Http\Middleware\EnsurePasswordIsFresh;
use App\Http\Middleware\EnsureProjectAccess;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum SPA: requests from SANCTUM_STATEFUL_DOMAINS get session
        // cookies + CSRF protection on /api routes.
        $middleware->statefulApi();

        $middleware->append(SecurityHeaders::class);
        $middleware->prependToGroup('api', ForceJsonResponse::class);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'password.fresh' => EnsurePasswordIsFresh::class,
            'auth.session' => AuthenticateSession::class,
            'project.access' => EnsureProjectAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // This backend is an API only (the Angular app has its own error pages),
        // so every error is JSON: no HTML error page to style, cache or leak.
        // With APP_DEBUG=false (staging/prod) Laravel hides traces and messages
        // of unexpected errors ("Server Error").
        $exceptions->shouldRenderJsonWhen(static fn (): bool => true);

        // Never write secrets to the log when validation fails.
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password']);
    })->create();
