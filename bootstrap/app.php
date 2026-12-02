<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureOrganizationMember;
use App\Http\Middleware\EnsurePlanAllows;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\LimitDemo;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'member' => EnsureOrganizationMember::class,
            'verified' => EnsureEmailIsVerified::class,
            'platform' => EnsurePlatformAdmin::class,
            'api.token' => AuthenticateApiToken::class,
            'plan' => EnsurePlanAllows::class,
        ]);

        // The database must know the tenant before route model binding loads
        // anything, so this runs ahead of SubstituteBindings.
        $middleware->web(append: [SetTenantContext::class, SetLocale::class, SecurityHeaders::class, LimitDemo::class]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetTenantContext::class);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/orgs');

        // The app runs behind the host's TLS-terminating proxy; trust its
        // X-Forwarded-* headers so generated URLs and cookies use https.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Reports unhandled errors to Sentry. Does nothing while SENTRY_LARAVEL_DSN is empty.
        Integration::handles($exceptions);
    })->create();
