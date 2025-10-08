<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Dashboard\Phones\PhoneController;
use App\Http\Controllers\Api\V1\MobileApps\Sliders\SlidersController;

require __DIR__.'/dashboard.php';
require __DIR__.'/customer.php';
require __DIR__.'/engineer.php';

// Mobile Apps Routes
Route::prefix('v1/mobile/sliders')->group(function () {
    Route::get('/', [SlidersController::class, 'index']);
});