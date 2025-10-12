<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Stockers\SalesTickets\SalesTicketsController as StockSalesTicketsController;

Route::prefix('v1/stock')->middleware(['auth:sanctum','employee','employee-type:stocker'])->group(function () {
    Route::prefix('sales-tickets')->controller(StockSalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('{order}/assign-serials', 'assignSerials');
        Route::post('{order}/forward-to-delivery', 'forwardToDelivery');
    });
});
