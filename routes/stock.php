<?php

use App\Http\Controllers\Api\V1\MobileApps\Stockers\SalesTickets\SalesTicketsController as StockSalesTicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Stockers\SalesTickets\StockersWorkBranchController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/stock')->middleware(['auth:sanctum', 'ensure_active', 'abilities:stocker'])->group(function () {
    Route::prefix('branches')->controller(StockersWorkBranchController::class)->group(function () {
        Route::get('/', 'branches');
        Route::post('/select', 'select');
        Route::get('/selected', 'selected');
        Route::post('toggle-available', 'toggleAvailable');
    });

    Route::prefix('sales-tickets')->controller(StockSalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('{order}/assign-serials', 'assignSerials');
        Route::post('{order}/forward-to-delivery', 'forwardToDelivery');
    });

    Route::prefix('products')->controller(StockSalesTicketsController::class)->group(function () {
        Route::get('/serials/{product_id}', 'getSerials');
        Route::post('/serials', 'createSerial');
    });

    Route::prefix('deliveries')->controller(StockSalesTicketsController::class)->group(function () {
        Route::get('/', 'getDeliveries');
    });
});
