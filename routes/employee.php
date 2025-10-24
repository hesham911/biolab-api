<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Employees\Auth\AuthController;

Route::prefix('auth')->group(function () {
    Route::post('login',                [AuthController::class, 'login']);

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::get('me',               [AuthController::class, 'me']);
        Route::post('update',          [AuthController::class, 'updateProfile']);
        Route::post('logout',          [AuthController::class, 'logout']);
        Route::post('password/otp',    [AuthController::class, 'requestPasswordOtp']);
        Route::post('password/update', [AuthController::class, 'updatePassword']);
    });
});
