<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Foundation\Http\Middleware\EnsureUserActive;
use App\Modules\Foundation\Http\Middleware\ResolveCompany;
use App\Modules\Foundation\Http\Middleware\ShareFoundationProps;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Route-model binding must already know the working company, or an id from another company would resolve.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ShareFoundationProps::class);
        $middleware->prependToPriorityList(before: ShareFoundationProps::class, prepend: ResolveCompany::class);
        $middleware->prependToPriorityList(before: ResolveCompany::class, prepend: EnsureUserActive::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureUserActive::class,
            ResolveCompany::class,
            ShareFoundationProps::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
