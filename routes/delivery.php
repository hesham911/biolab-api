<?php

use App\Http\Controllers\Api\V1\MobileApps\Deliveries\SalesTickets\DeliveriesWorkBranchController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Deliveries\SalesTickets\SalesTicketsController as DeliverySalesTicketsController;

Route::prefix('v1/deliveries')->middleware(['auth:sanctum','abilities:delivery'])->group(function () {
    Route::prefix('sales-tickets')->controller(DeliverySalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('{order}/start', 'start');
        Route::post('{order}/complete', 'complete');
    });

    // Branch selection endpoints
    Route::prefix('branches')->controller(DeliveriesWorkBranchController::class)->group(function () {
        Route::get('/', 'branches'); // Get engineer's branches
        Route::post('/select', 'select'); // Select work branch
        Route::get('/selected', 'selected'); // Get currently selected branch
        Route::post('toggle-available','toggleAvailable');
    });
});
