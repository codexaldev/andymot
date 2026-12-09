<?php

use App\Exceptions\ServiceOrderConflictException;
use App\Http\Middleware\ApplySecurityHeaders;
use App\Http\Middleware\EnsureBranchOperationalWrite;
use App\Http\Middleware\EnsureFiscalAccess;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureTwoFactorEnabledForAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveBranchContext;
use App\Http\Middleware\TrackLastUserActivity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            ApplySecurityHeaders::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'activity.timeout' => TrackLastUserActivity::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'branch.context' => ResolveBranchContext::class,
            'branch.operational' => EnsureBranchOperationalWrite::class,
            'fiscal.access' => EnsureFiscalAccess::class,
            'two-factor.enforced' => EnsureTwoFactorEnabledForAdmin::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(static function (ServiceOrderConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'stale_lock_version',
                'expected_lock_version' => $exception->expectedVersion,
                'current_lock_version' => $exception->currentVersion,
            ], 409);
        });
    })->create();
