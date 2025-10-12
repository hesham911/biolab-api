<?php

use App\Http\Controllers\Api\V1\Dashboard\Tickets\TicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\PeriodicTicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\TicketReportsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/engineers')->group(function () {

    Route::middleware(['auth:sanctum','abilities:engineer'])->group(function () {
        Route::prefix('tickets')->group(function () {
            Route::get('/', [TicketsController::class, 'index']); // Assigned tickets
            Route::get('/{ticket}', [TicketsController::class, 'show']); // View assigned ticket

            // Ticket actions
            Route::post('/{ticket}/accept', [TicketReportsController::class, 'accept']);
            Route::post('/{ticket}/reject', [TicketReportsController::class, 'reject']);

            // Visit management
            Route::post('/{ticket}/visits/start', [TicketReportsController::class, 'startVisit']);
            Route::post('/{ticket}/visits/{visit}/report', [TicketReportsController::class, 'submitReportForm']);
            Route::post('/{ticket}/visits/{visit}/signature', [TicketReportsController::class, 'addSignature']);
            Route::post('/{ticket}/visits/{visit}/finish', [TicketReportsController::class, 'finishVisit']);
            Route::get('/{ticket}/visits/{visit}/report', [TicketReportsController::class, 'getReportForm']);
            Route::get('/{ticket}/visits/{visit}/download', [TicketReportsController::class, 'downloadReport']);
        });

        Route::prefix('periodic-tickets')->group(function () {
            Route::get('/', [PeriodicTicketsController::class, 'index']);
            Route::post('/', [PeriodicTicketsController::class, 'store']);
            Route::post('/schedule-multiple', [PeriodicTicketsController::class, 'scheduleMultiple']);

            // Helper routes
            Route::get('/customers', [PeriodicTicketsController::class, 'customers']);
            Route::get('/product-serials', [PeriodicTicketsController::class, 'productSerials']);
            Route::get('/schedule', [PeriodicTicketsController::class, 'schedule']);
        });
    });
});