<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Sellers\SalesTickets\SalesTicketsController as SellerSalesTicketsController;

Route::prefix('v1/sellers')->middleware(['auth:sanctum','employee','employee-type:seller'])->group(function () {
    Route::prefix('sales-tickets')->controller(SellerSalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{order}', 'show');
    });
});
