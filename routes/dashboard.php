<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Dashboard\Auth\AuthController;

Route::prefix('dashboard')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgetPassword'])->name('password.email');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});


