<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForceJsonResponse;
use App\Modules\Tenancy\Middleware\EnsureTenantMatch;
use App\Modules\Tenancy\Middleware\ResolveAuthenticatedTenant;
use App\Modules\Tenancy\Middleware\ResolveOptionalTenant;
use App\Modules\Tenancy\Middleware\ResolveTenant;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'tenant' => ResolveTenant::class,
            'tenant.optional' => ResolveOptionalTenant::class,
            'tenant.auth' => ResolveAuthenticatedTenant::class,
            'tenant.match' => EnsureTenantMatch::class,
        ]);

        // Ensure tenant resolution and role checks run before route model binding:
        // 1. ResolveTenant runs before Authenticate (for explicit tenant-required routes).
        // 2. ResolveOptionalTenant, ResolveAuthenticatedTenant, EnsureTenantMatch, and EnsureRole
        //    all run after Authenticate and before SubstituteBindings.
        $middleware->prependToPriorityList(Authenticate::class, ResolveTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveOptionalTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveAuthenticatedTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantMatch::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureRole::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(new ApiExceptionRenderer);
    })->create();
