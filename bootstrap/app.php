<?php

use App\Http\Middleware\AuthenticateCashierApiSession;
use App\Http\Middleware\AuthenticatePosDevice;
use App\Http\Middleware\EnsureStoreIsReady;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsManagement;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenantContext;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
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
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'management' => EnsureUserIsManagement::class,
            'pos.device' => AuthenticatePosDevice::class,
            'cashier.api' => AuthenticateCashierApiSession::class,
            'tenant' => ResolveTenantContext::class,
            'store.ready' => EnsureStoreIsReady::class,
        ]);
        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();
            if ($user instanceof User && $user->business_id === null) {
                return route('onboarding.show');
            }

            return route('dashboard');
        });
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->trimStrings(except: ['receipt_text']);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantContext::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, AuthenticatePosDevice::class);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
