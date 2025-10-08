<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Customers\Auth\AuthController;
use App\Http\Controllers\Api\V1\MobileApps\Customers\Tickets\TicketsController;

Route::prefix('v1/customers')->group(function () {
    Route::middleware(['auth:sanctum'])->group(function () {
        // Customer Tickets
        Route::prefix('tickets')->group(function () {
            Route::get('/', [TicketsController::class, 'index']); // Customer's own tickets
            Route::post('/', [TicketsController::class, 'store']); // Create client ticket
            Route::get('/{ticket}', [TicketsController::class, 'show']); // View own ticket
        });

    });
});



