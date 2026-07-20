<?php

use App\Http\Controllers\Api\V1\MobileApps\Engineers\ReceivedByOption\ReceivedByOptionController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\EngineerReportsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\EngineerTicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\EngineerWorkBranchController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\PeriodicTicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\TicketReportsController;
use App\Http\Controllers\Api\V1\TicketConversationsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/engineers')->group(function () {

    Route::middleware(['auth:sanctum', 'ensure_active', 'abilities:engineer'])->group(function () {
        // Branch selection endpoints
        Route::prefix('branches')->controller(EngineerWorkBranchController::class)->group(function () {
            Route::get('/', 'branches'); // Get engineer's branches
            Route::post('/select', 'select'); // Select work branch
            Route::get('/selected', 'selected'); // Get currently selected branch
            Route::post('toggle-available', 'toggleAvailable');
        });

        Route::prefix('tickets')->group(function () {
            Route::get('/', [EngineerTicketsController::class, 'index']); // Assigned tickets
            Route::get('/{ticket}', [EngineerTicketsController::class, 'show']); // View assigned ticket

            // Ticket actions
            Route::post('/{ticket}/accept', [TicketReportsController::class, 'accept']);
            Route::post('/{ticket}/reject', [TicketReportsController::class, 'reject']);

            // Visit management
            Route::post('/{ticket}/visits', [TicketReportsController::class, 'createRevisit']); // Create revisit

            // The ticket/visit relationship is verified explicitly in the
            // controller (returns a localized 422 on mismatch) rather than via
            // scoped bindings, so the two mechanisms cannot diverge.
            Route::post('/{ticket}/visits/{visit}/report', [TicketReportsController::class, 'submitReportForm']);
            Route::post('/{ticket}/visits/{visit}/signature', [TicketReportsController::class, 'addSignature']); // Customer or engineer, via signed_by_role
            Route::post('/{ticket}/visits/{visit}/mark-revisit', [TicketReportsController::class, 'markRevisit']);
            Route::get('/{ticket}/visits/{visit}/report', [TicketReportsController::class, 'getReportForm']);
            Route::get('/{ticket}/visits/{visit}/download', [TicketReportsController::class, 'downloadReport']);

            // Ticket operations
            Route::post('/{ticket}/request-transfer', [TicketReportsController::class, 'requestTransfer']);
            Route::get('/{ticket}/timeline', [TicketReportsController::class, 'timeline']);
            Route::patch('/{ticket}/archive', [TicketReportsController::class, 'archive']);

            // Equipment history
            Route::get('/{ticket}/equipment-history', [EngineerTicketsController::class, 'equipmentHistory']);

            // Conversations
            Route::get('/{ticket}/conversations', [TicketConversationsController::class, 'index']);
            Route::post('/{ticket}/conversations', [TicketConversationsController::class, 'store']);
            Route::post('/{ticket}/conversations/{conversation}/messages', [TicketConversationsController::class, 'addMessage']);
            Route::post('/{ticket}/conversations/{conversation}/close', [TicketConversationsController::class, 'close']);
        });
        Route::prefix('ReceivedByOption')->controller(ReceivedByOptionController::class)->group(function () {
            Route::get('/', 'index');
        });
        // Engineer reports listing
        Route::prefix('reports')->controller(EngineerReportsController::class)->group(function () {
            Route::get('/', 'index'); // List all PDF reports
            Route::get('/{visit}/download', [TicketReportsController::class, 'downloadReport']); // Download report
            // New endpoints: customers, visits by customer, PDFs by visit
            Route::get('/customers', 'customers');
            Route::get('/customers/customer/{customer}', 'customer');
            Route::get('/customers/{customer}/visits', 'customerVisits');
            Route::get('/customers/{visit}/pdfs', 'visitPdfs');
        });

        Route::prefix('periodic-tickets')->group(function () {
            Route::get('/', [PeriodicTicketsController::class, 'index']);
            Route::post('/', [PeriodicTicketsController::class, 'store']);
            Route::post('/schedule-multiple', [PeriodicTicketsController::class, 'scheduleMultiple']);

            Route::prefix('tickets-customers')->controller(PeriodicTicketsController::class)->group(function () {
                Route::get('/', 'customersHavePeriodicTickets');
                Route::get('tickets/{customer}/', 'customerPeriodicTickets');
                Route::get('tickets/{ticket}/visits', 'customerPeriodicTicketVisits');
            });
            // Helper routes
            Route::get('/customers', [PeriodicTicketsController::class, 'customers']);
            Route::get('/product-serials', [PeriodicTicketsController::class, 'productSerials']);
            Route::get('/schedule', [PeriodicTicketsController::class, 'schedule']);
        });
    });
});
