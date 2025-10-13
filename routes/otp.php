<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\OtpController;

// Guest
Route::prefix('otp')->middleware('throttle:otp')->group(function () {
    Route::post('request', [OtpController::class, 'requestGuest']);
    Route::post('verify',  [OtpController::class, 'verifyGuest']);
    Route::post('reset',   [OtpController::class, 'resetWithToken']);
});

Route::prefix('otp')->middleware(['auth:sanctum','otpable','throttle:otp'])->group(function () {
    Route::post('request-auth', [OtpController::class, 'requestAuth']);
    Route::post('verify-auth',  [OtpController::class, 'verifyAuth']);
    Route::post('change',       [OtpController::class, 'changeWithToken']);
});
