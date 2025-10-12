<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MobileApps\Exhibitions\SalesTickets\SalesTicketsController as ExhibitionSalesTicketsController;

Route::prefix('v1/exhibitions')->middleware(['auth:sanctum','employee','employee-type:exhibition'])->group(function () {
    Route::prefix('sales-tickets')->controller(ExhibitionSalesTicketsController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('{order}/forward-to-store', 'forwardToStore');
    });
});
