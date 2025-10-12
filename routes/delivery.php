<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Deliveries\SalesTickets\SalesTicketsController as DeliverySalesTicketsController;

Route::prefix('v1/deliveries')->middleware(['auth:sanctum','employee','employee-type:delivery'])->group(function () {
    Route::prefix('sales-tickets')->controller(DeliverySalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('{order}/start', 'start');
        Route::post('{order}/complete', 'complete');
    });
});
