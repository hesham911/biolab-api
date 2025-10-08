<?php

use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\EnsureDelivery;
use App\Http\Middleware\EnsureEmployee;
use App\Http\Middleware\EnsureEmployeeType;
use App\Http\Middleware\EnsureEngineer;
use App\Http\Middleware\EnsureExhibition;
use App\Http\Middleware\EnsureOtpableUser;
use App\Http\Middleware\EnsureSale;
use App\Http\Middleware\EnsureStock;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Sentry\Laravel\Integration;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Middleware\HandleCors;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')->prefix('api/v1')->group(base_path('routes/employee.php'));
            Route::middleware('api')->prefix('api/v1')->group(base_path('routes/otp.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->use([
            HandleCors::class,
            SetLocale::class
        ]);

        $middleware->alias([
            'employee'      => EnsureEmployee::class,
            'employee-type' => EnsureEmployeeType::class,
            'customer'      => EnsureCustomer::class,
            'otpable'       => EnsureOtpableUser::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);
    })->create();
