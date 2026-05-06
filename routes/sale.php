<?php

use App\Http\Controllers\Api\V1\MobileApps\Sellers\SalesTickets\EngineerWorkBranchController;
use App\Http\Controllers\Api\V1\MobileApps\Sellers\SalesTickets\SalesTicketsController as SellerSalesTicketsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/sellers')->middleware(['auth:sanctum', 'ensure_active', 'abilities:seller'])->group(function () {
    Route::prefix('branches')->controller(EngineerWorkBranchController::class)->group(function () {
        Route::get('/', 'branches');
        Route::post('/select', 'select');
        Route::get('/selected', 'selected');
        Route::post('toggle-available', 'toggleAvailable');
    });

    Route::prefix('sales-tickets')->controller(SellerSalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{order}', 'show');
    });

    Route::prefix('products')->controller(SellerSalesTicketsController::class)->group(function () {
        Route::get('/', 'getProducts');
        Route::get('/serials/{product_id}', 'getSerials');
    });

    Route::prefix('exhibitions')->controller(SellerSalesTicketsController::class)->group(function () {
        Route::get('/', 'getExhibitions');
    });

    Route::prefix('stockers')->controller(SellerSalesTicketsController::class)->group(function () {
        Route::get('/', 'getStockers');
    });

    Route::prefix('customers')->controller(SellerSalesTicketsController::class)->group(function () {
        Route::get('/', 'getCustomers');
    });
});
