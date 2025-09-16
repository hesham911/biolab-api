<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Customers\Auth\AuthController;

Route::prefix('engineers')->group(function () {
    Route::post('login',           [AuthController::class, 'login']);
    Route::post('password/forgot', [AuthController::class, 'forgotPassword']);
    Route::post('password/reset',  [AuthController::class, 'resetPassword']);

    Route::middleware(['auth:sanctum','engineers'])->group(function () {
        Route::get('me',               [AuthController::class, 'me']);
        Route::post('logout',          [AuthController::class, 'logout']);
        Route::post('password/update', [AuthController::class, 'updatePassword']);
    });
});