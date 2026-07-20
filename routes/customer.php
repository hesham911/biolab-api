<?php

use App\Http\Controllers\Api\V1\MobileApps\Customers\Organizations\OrganizationsController;
use App\Http\Controllers\Api\V1\MobileApps\Customers\Tickets\CustomerTicketReportsController;
use App\Http\Controllers\Api\V1\MobileApps\Customers\Tickets\TicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\ReceivedByOption\ReceivedByOptionController;
use App\Http\Controllers\Api\V1\TicketConversationsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/customers')->group(function () {
    Route::middleware(['auth:sanctum', 'ensure_active', 'abilities:customer'])->group(function () {
        // Customer Tickets
        Route::prefix('tickets')->group(function () {
            Route::get('/', [TicketsController::class, 'index']); // Customer's own tickets
            Route::post('/', [TicketsController::class, 'store']); // Create client ticket
            Route::get('/{ticket}', [TicketsController::class, 'show']); // View own ticket

            // Visit report and signatures (customer). The ticket/visit
            // relationship is verified explicitly in the controller (localized
            // 422 on mismatch) rather than via scoped bindings.
            Route::post('/{ticket}/visits/{visit}/signature', [CustomerTicketReportsController::class, 'addSignature']);
            Route::get('/{ticket}/visits/{visit}/report', [CustomerTicketReportsController::class, 'getReportForm']);
            Route::get('/{ticket}/visits/{visit}/download', [CustomerTicketReportsController::class, 'downloadReport']);

            // Conversations (customer)
            Route::get('/{ticket}/conversations', [TicketConversationsController::class, 'index']);
            Route::post('/{ticket}/conversations', [TicketConversationsController::class, 'store']);
            Route::post('/{ticket}/conversations/{conversation}/messages', [TicketConversationsController::class, 'addMessage']);
        });
        Route::prefix('organizations')->controller(OrganizationsController::class)->group(function () {
            Route::get('/', 'show');
            Route::get('/types', 'getOrganizationTypes');
            Route::post('/update', 'update');
            // Route::post('users/update/{branchId?}','updateUsersBranch');
        });
        Route::prefix('products')->controller(TicketsController::class)->group(function () {
            Route::get('/', 'getProducts');
            Route::get('/product/{product}', 'getSerials');
        });
        Route::prefix('ReceivedByOption')->controller(ReceivedByOptionController::class)->group(function () {
            Route::get('/', 'index');
        });
    });
});
