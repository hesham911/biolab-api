<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Employees\Auth\AuthController;

Route::prefix('auth')->group(function () {
    Route::post('login',                [AuthController::class, 'login']);
    Route::post('password/forgot',      [AuthController::class, 'forgotPassword']);
    Route::post('password/verify-otp',  [AuthController::class, 'verifyResetOtp']);
    Route::post('password/reset',       [AuthController::class, 'resetPassword']);

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('me',               [AuthController::class, 'me']);
        Route::post('logout',          [AuthController::class, 'logout']);
        Route::post('password/otp',    [AuthController::class, 'requestPasswordOtp']);
        Route::post('password/update', [AuthController::class, 'updatePassword']);
    });
});
