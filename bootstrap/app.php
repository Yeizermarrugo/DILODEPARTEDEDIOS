<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\AddStaticCacheHeaders;
use App\Http\Middleware\AssignVisitorId;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        api: __DIR__ . '/../routes/api.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(AddStaticCacheHeaders::class);
        $middleware->alias(['admin' => EnsureUserIsAdmin::class]);
        $middleware->redirectUsersTo(fn ($request) => $request->user()->homePath());

        // Sin X-Forwarded-Host: el cliente podría elegir el dominio de los enlaces generados
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);

        // Cambiar la contraseña invalida las demás sesiones abiertas
        $middleware->authenticateSessions();

        $middleware->validateCsrfTokens(except: [
            'devocionales/*/view',
            'privacy/accept',
            'recaudo/confirmacion',
        ]);
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'visitor_id']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AssignVisitorId::class,
            AddSecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();