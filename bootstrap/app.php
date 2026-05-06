<?php

use App\Http\Middleware\EnsureOtpableUser;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function () {
            Route::middleware('api')->prefix('api/v1')->group(base_path('routes/employee.php'));
            Route::middleware('api')->prefix('api/v1')->group(base_path('routes/otp.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->use([
            HandleCors::class,
            SetLocale::class,
        ]);

        $middleware->alias([
            'otpable' => EnsureOtpableUser::class,
            'ensure_active' => EnsureUserIsActive::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        // Handle authentication exceptions for API routes
        $exceptions->render(function (Illuminate\Auth\AuthenticationException $e, Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'statusMessage' => 'error',
                    'message' => 'Authentication required',
                    'errors' => ['You need to login to access this resource'],
                ], 401);
            }
        });

        // Handle authorization exceptions for API routes
        $exceptions->render(function (Illuminate\Auth\Access\AuthorizationException $e, Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'statusMessage' => 'error',
                    'message' => 'غير مصرح لك بالدخول على هذه الصفحة',
                    'errors' => ['غير مصرح لك بالدخول على هذه الصفحة'],
                ], 403);
            }
        });
    })->create();
