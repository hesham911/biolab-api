<?php

use App\Http\Controllers\Api\V1\Dashboard\Tickets\TicketsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\TicketReportsController;
use App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\PeriodicTicketsController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\EquipmentHistoryController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\ReportsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Ticket Management API Routes
|--------------------------------------------------------------------------
|
| Here are the API routes for the maintenance ticket management system.
| All routes are protected by authentication middleware.
|
*/

Route::middleware(['auth:api'])->group(function () {
    
    // ========================================
    // DASHBOARD ROUTES (Admins & Managers)
    // ========================================
    
    // Main Tickets Management (Dashboard)
    Route::prefix('dashboard/tickets')->group(function () {
        Route::get('/', [TicketsController::class, 'index']);
        Route::get('/{ticket}', [TicketsController::class, 'show']);
        Route::post('/{ticket}/assign', [TicketsController::class, 'assign']);
        Route::post('/{ticket}/transfer', [TicketsController::class, 'transfer']);
        
        // Helper routes
        Route::get('/available-engineers/{branchId}', [TicketsController::class, 'availableEngineers']);
        Route::get('/customer-branches/{customerId}', [TicketsController::class, 'customerBranches']);
    });

    // Dashboard Reports
    Route::prefix('dashboard/reports')->group(function () {
        // Metrics
        Route::get('/ticket-metrics', [ReportsController::class, 'ticketMetrics']);
        Route::get('/engineer-metrics/{engineerId}', [ReportsController::class, 'engineerMetrics']);
        Route::get('/branch-metrics/{branchId}', [ReportsController::class, 'branchMetrics']);
        Route::get('/dashboard-metrics', [ReportsController::class, 'dashboardMetrics']);
        Route::get('/maintenance-stats', [ReportsController::class, 'maintenanceStats']);
        
        // Downloads
        Route::get('/branch-report/{branchId}', [ReportsController::class, 'downloadBranchReport']);
        
        // Received by options management
        Route::get('/received-by-options', [ReportsController::class, 'receivedByOptions']);
        Route::post('/received-by-options', [ReportsController::class, 'updateReceivedByOptions']);
    });

    // Equipment History (Dashboard)
    Route::prefix('dashboard/equipment')->group(function () {
        Route::get('/{serialId}/tickets', [EquipmentHistoryController::class, 'tickets']);
        Route::get('/{serialId}/metrics', [EquipmentHistoryController::class, 'metrics']);
        Route::get('/{serialId}/download-report', [EquipmentHistoryController::class, 'downloadReport']);
        Route::get('/requiring-attention', [EquipmentHistoryController::class, 'requiringAttention']);
        Route::get('/trends', [EquipmentHistoryController::class, 'trends']);
    });

    // ========================================
    // MOBILE APP ROUTES (Customers)
    // ========================================
    
    // Customer Tickets
    Route::prefix('mobile/customers/tickets')->group(function () {
        Route::get('/', [TicketsController::class, 'index']); // Customer's own tickets
        Route::post('/', [TicketsController::class, 'store']); // Create client ticket
        Route::get('/{ticket}', [TicketsController::class, 'show']); // View own ticket
    });

    // ========================================
    // MOBILE APP ROUTES (Engineers)
    // ========================================
    
    // Engineer Tickets
    Route::prefix('mobile/engineers/tickets')->group(function () {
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

    // Periodic Tickets (Engineers)
    Route::prefix('mobile/engineers/periodic-tickets')->group(function () {
        Route::get('/', [PeriodicTicketsController::class, 'index']);
        Route::post('/', [PeriodicTicketsController::class, 'store']);
        Route::post('/schedule-multiple', [PeriodicTicketsController::class, 'scheduleMultiple']);
        
        // Helper routes
        Route::get('/customers', [PeriodicTicketsController::class, 'customers']);
        Route::get('/product-serials', [PeriodicTicketsController::class, 'productSerials']);
        Route::get('/schedule', [PeriodicTicketsController::class, 'schedule']);
    });

    // ========================================
    // LEGACY ROUTES (Backward Compatibility)
    // ========================================
    
    // Keep old routes for backward compatibility
    Route::prefix('tickets')->group(function () {
        Route::get('/', [TicketsController::class, 'index']);
        Route::post('/', [TicketsController::class, 'store']);
        Route::get('/{ticket}', [TicketsController::class, 'show']);
        Route::post('/{ticket}/assign', [TicketsController::class, 'assign']);
        Route::post('/{ticket}/transfer', [TicketsController::class, 'transfer']);
        
        // Helper routes
        Route::get('/available-engineers/{branchId}', [TicketsController::class, 'availableEngineers']);
        Route::get('/customer-branches/{customerId}', [TicketsController::class, 'customerBranches']);
    });

    // Legacy ticket reports
    Route::prefix('tickets/{ticket}')->group(function () {
        Route::post('/accept', [TicketReportsController::class, 'accept']);
        Route::post('/reject', [TicketReportsController::class, 'reject']);
        
        Route::post('/visits/start', [TicketReportsController::class, 'startVisit']);
        Route::post('/visits/{visit}/report', [TicketReportsController::class, 'submitReportForm']);
        Route::post('/visits/{visit}/signature', [TicketReportsController::class, 'addSignature']);
        Route::post('/visits/{visit}/finish', [TicketReportsController::class, 'finishVisit']);
        Route::get('/visits/{visit}/report', [TicketReportsController::class, 'getReportForm']);
        Route::get('/visits/{visit}/download', [TicketReportsController::class, 'downloadReport']);
    });

    // Legacy periodic tickets
    Route::prefix('periodic-tickets')->group(function () {
        Route::get('/', [PeriodicTicketsController::class, 'index']);
        Route::post('/', [PeriodicTicketsController::class, 'store']);
        Route::post('/schedule-multiple', [PeriodicTicketsController::class, 'scheduleMultiple']);
        
        Route::get('/customers', [PeriodicTicketsController::class, 'customers']);
        Route::get('/product-serials', [PeriodicTicketsController::class, 'productSerials']);
        Route::get('/schedule', [PeriodicTicketsController::class, 'schedule']);
    });

    // Legacy equipment routes
    Route::prefix('equipment')->group(function () {
        Route::get('/{serialId}/tickets', [EquipmentHistoryController::class, 'tickets']);
        Route::get('/{serialId}/metrics', [EquipmentHistoryController::class, 'metrics']);
        Route::get('/{serialId}/download-report', [EquipmentHistoryController::class, 'downloadReport']);
        Route::get('/requiring-attention', [EquipmentHistoryController::class, 'requiringAttention']);
        Route::get('/trends', [EquipmentHistoryController::class, 'trends']);
    });

    // Legacy reports
    Route::prefix('reports')->group(function () {
        Route::get('/ticket-metrics', [ReportsController::class, 'ticketMetrics']);
        Route::get('/engineer-metrics/{engineerId}', [ReportsController::class, 'engineerMetrics']);
        Route::get('/branch-metrics/{branchId}', [ReportsController::class, 'branchMetrics']);
        Route::get('/dashboard-metrics', [ReportsController::class, 'dashboardMetrics']);
        Route::get('/maintenance-stats', [ReportsController::class, 'maintenanceStats']);
        
        Route::get('/branch-report/{branchId}', [ReportsController::class, 'downloadBranchReport']);
        
        Route::get('/received-by-options', [ReportsController::class, 'receivedByOptions']);
        Route::post('/received-by-options', [ReportsController::class, 'updateReceivedByOptions']);
    });
});