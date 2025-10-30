<?php

use App\Http\Controllers\Api\V1\MobileApps\Exhibitions\SalesTickets\ExhibitionWorkBranchController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Exhibitions\SalesTickets\SalesTicketsController as ExhibitionSalesTicketsController;

Route::prefix('v1/exhibitions')->middleware(['auth:sanctum','abilities:exhibition'])->group(function () {
    Route::prefix('sales-tickets')->controller(ExhibitionSalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('{order}/forward-to-store', 'forwardToStore');
    });

    Route::prefix('branches')->controller(ExhibitionWorkBranchController::class)->group(function () {
        Route::get('/', 'branches');
        Route::post('/select', 'select');
        Route::get('/selected', 'selected');
        Route::post('toggle-available','toggleAvailable');
    });

    Route::prefix('stockers')->controller(ExhibitionSalesTicketsController::class)->group(function (){
        Route::get('/', 'getStockers');
    });
});
