<?php

use App\Http\Controllers\Api\V1\Dashboard\Admins\AdminsController;
use App\Http\Controllers\Api\V1\Dashboard\Auth\AuthController;
use App\Http\Controllers\Api\V1\Dashboard\Auth\DashboardOtpController;
use App\Http\Controllers\Api\V1\Dashboard\Branches\BranchController;
use App\Http\Controllers\Api\V1\Dashboard\Customer\CustomerController;
use App\Http\Controllers\Api\V1\Dashboard\Deliveries\DeliveryController;
use App\Http\Controllers\Api\V1\Dashboard\Engineers\EngineerController;
use App\Http\Controllers\Api\V1\Dashboard\Exhibitions\ExhibitionController;
use App\Http\Controllers\Api\V1\Dashboard\Geo\CityController;
use App\Http\Controllers\Api\V1\Dashboard\Geo\GeoController;
use App\Http\Controllers\Api\V1\Dashboard\Home\HomeController;
use App\Http\Controllers\Api\V1\Dashboard\Manufacturers\ManufacturerController;
use App\Http\Controllers\Api\V1\Dashboard\Notifications\NotificationsController;
use App\Http\Controllers\Api\V1\Dashboard\Organizations\OrganizationBranchController;
use App\Http\Controllers\Api\V1\Dashboard\Organizations\OrganizationController;
use App\Http\Controllers\Api\V1\Dashboard\Organizations\OrganizationTypeController;
use App\Http\Controllers\Api\V1\Dashboard\Permissions\RoleController;
use App\Http\Controllers\Api\V1\Dashboard\Products\ProductController;
use App\Http\Controllers\Api\V1\Dashboard\Products\ProductSerialController;
use App\Http\Controllers\Api\V1\Dashboard\ReceivedByOption\ReceivedByOptionController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\CustomerMaintenanceOverviewController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\EquipmentHistoryController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\ManufacturerMaintenanceOverviewController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\OldReportsController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\OperationalReportsController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\ReportsController;
use App\Http\Controllers\Api\V1\Dashboard\SalesTickets\SalesTicketsController as DSalesTicketsController;
use App\Http\Controllers\Api\V1\Dashboard\SalesTickets\SalesTicketsReportsController as DSalesTicketsReportsController;
use App\Http\Controllers\Api\V1\Dashboard\Sellers\SellerController;
use App\Http\Controllers\Api\V1\Dashboard\Sliders\SliderController;
use App\Http\Controllers\Api\V1\Dashboard\Stockers\StockerController;
use App\Http\Controllers\Api\V1\Dashboard\Tickets\TicketsController;
use App\Http\Controllers\Api\V1\TicketConversationsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/dashboard')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('update/profile/', [AuthController::class, 'updateProfile']);
    Route::post('forgot-password', [AuthController::class, 'forgetPassword'])->name('password.emails');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.update');

    // Dashboard User OTP (forgot/change password via code)
    Route::prefix('otp')->group(function () {
        Route::post('request', [DashboardOtpController::class, 'requestGuest']);
        Route::post('verify', [DashboardOtpController::class, 'verifyGuest']);
        Route::post('reset', [DashboardOtpController::class, 'resetWithToken']);
    });

    Route::middleware(['auth:sanctum', 'ensure_active'])->group(function () {

        Route::get('/my-profile/', [AuthController::class, 'myProfile']);

        // Dashboard Home
        Route::get('home', [HomeController::class, 'index'])->name('dashboard.home');

        // Dashboard User OTP for authenticated users (change password)
        Route::prefix('otp')->group(function () {
            Route::post('request-auth', [DashboardOtpController::class, 'requestAuth']);
            Route::post('verify-auth', [DashboardOtpController::class, 'verifyAuth']);
            Route::post('change', [DashboardOtpController::class, 'changeWithToken']);
        });
        // Start Roles routes
        Route::prefix('roles')->controller(RoleController::class)->group(function () {
            Route::get('/', 'getAllRoles')->name('roles.index');
            Route::get('/permissions', 'getAllpermissions')->name('roles.permissions');
            Route::get('{role}', 'showRole')->name('roles.show');
            Route::post('/', 'storeRole')->name('roles.store');
            Route::put('{role}', 'update')->name('roles.update');
            Route::patch('{role}', 'update'); // لو محتاج دعم patch
        });
        // Start Admins routes
        Route::prefix('admins')->controller(AdminsController::class)->group(function () {
            Route::get('/', 'index')->name('admins.index');
            Route::post('/', 'store')->name('admin.store');
            Route::post('/select-branch', 'selectBranch')->name('admins.select-branch');
            Route::get('/{admin}', 'show')->name('admin.show');
            Route::post('/{admin}', 'update')->name('admin.update');
            Route::patch('/status/{admin}', 'updateStatus')->name('admin.update.status');
            Route::post('/{admin}/send-password', 'sendPassword')->name('admins.send-password');
            Route::delete('/{admin}', 'destroy')->name('admins.destroy');
        });
        // Start Engineers routes
        Route::prefix('engineers')->controller(EngineerController::class)->group(function () {
            Route::get('/', 'index')->name('engineers.index');
            Route::get('/{engineer}', 'show')->name('engineers.show');
            Route::post('/', 'store')->name('engineers.store');
            Route::post('/{engineer}', 'update')->name('engineers.update');
            Route::post('status/{engineer}', 'updateStatus')->name('engineers.update-status');
            Route::post('/{engineer}/send-password', 'sendPassword')->name('engineers.send-password');
            Route::delete('/{engineer}', 'destroy')->name('engineers.destroy');
        });

        // Start Deliveries routes
        Route::prefix('deliveries')->controller(DeliveryController::class)->group(function () {
            Route::get('/', 'index')->name('deliveries.index');
            Route::get('/{delivery}', 'show')->name('deliveries.show');
            Route::post('/', 'store')->name('deliveries.store');
            Route::post('/{delivery}', 'update')->name('deliveries.update');
            Route::post('status/{delivery}', 'updateStatus')->name('deliveries.update-status');
            Route::post('/{delivery}/send-password', 'sendPassword')->name('deliveries.send-password');
            Route::delete('/{delivery}', 'destroy')->name('deliveries.destroy');
        });

        // Start Sellers routes
        Route::prefix('sellers')->controller(SellerController::class)->group(function () {
            Route::get('/', 'index')->name('sellers.index');
            Route::get('/{seller}', 'show')->name('sellers.show');
            Route::post('/', 'store')->name('sellers.store');
            Route::post('/{seller}', 'update')->name('sellers.update');
            Route::post('status/{seller}', 'updateStatus')->name('sellers.update-status');
            Route::post('/{seller}/send-password', 'sendPassword')->name('sellers.send-password');
            Route::delete('/{seller}', 'destroy')->name('sellers.destroy');
        });

        // Start exhibitions routes
        Route::prefix('exhibitions')->controller(ExhibitionController::class)->group(function () {
            Route::get('/', 'index')->name('exhibitions.index');
            Route::get('/{exhibition}', 'show')->name('exhibitions.show');
            Route::post('/', 'store')->name('exhibitions.store');
            Route::post('/{exhibition}', 'update')->name('exhibitions.update');
            Route::post('status/{exhibition}', 'updateStatus')->name('exhibitions.update-status');
            Route::post('/{exhibition}/send-password', 'sendPassword')->name('exhibitions.send-password');
            Route::delete('/{exhibition}', 'destroy')->name('exhibitions.destroy');
        });

        // Start stockers routes
        Route::prefix('stockers')->controller(StockerController::class)->group(function () {
            Route::get('/', 'index')->name('stockers.index');
            Route::get('/{stocker}', 'show')->name('stockers.show');
            Route::post('/', 'store')->name('stockers.store');
            Route::post('/{stocker}', 'update')->name('stockers.update');
            Route::post('status/{stocker}', 'updateStatus')->name('stockers.update-status');
            Route::post('/{stocker}/send-password', 'sendPassword')->name('stockers.send-password');
            Route::delete('/{stocker}', 'destroy')->name('stockers.destroy');
        });

        // Sales Tickets
        Route::prefix('sales-tickets')->controller(DSalesTicketsController::class)->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store');
            Route::get('{order}', 'show');
            Route::post('{order}/assign-delivery', 'assignDelivery');
            Route::delete('{order}', 'destroy');
        });

        Route::prefix('sales-tickets/reports')->controller(DSalesTicketsReportsController::class)->group(function () {
            Route::get('status-summary', 'statusSummary');
            Route::get('timeline', 'timeline');
            Route::get('cycle-time', 'cycleTime');
        });

        // Start Branches routes
        Route::prefix('branches')->controller(BranchController::class)->group(function () {
            Route::get('/', 'index')->name('branches.index');
            Route::get('/{branch}', 'show')->name('branches.show');
            Route::post('/', 'store')->name('branches.store');
            Route::post('/{branch}', 'update')->name('branches.update');
            Route::patch('{branch}', 'update');
            Route::patch('/status/{branch}', 'updateStatus')->name('branch.update.status');
            Route::delete('/{branch}', 'destroy')->name('branches.destroy');
        });
        // Start Manufacturers routes
        Route::prefix('manufacturers')->controller(ManufacturerController::class)->group(function () {
            Route::get('/', 'index')->name('manufacturers.index');
            Route::get('/{manufacturer}', 'show')->name('manufacturers.show');
            Route::post('/', 'store')->name('manufacturers.store');
            Route::post('/{manufacturer}', 'update')->name('manufacturers.update');
            Route::patch('/status/{manufacturer}', 'updateStatus')->name('manufacturers.update.status');
        });
        // Start Products routes
        Route::prefix('products')->controller(ProductController::class)->group(function () {
            Route::get('/', 'index')->name('products.index');
            Route::get('/{product}', 'show')->name('products.show');
            Route::post('/', 'store')->name('products.store');
            Route::post('/{product}', 'update')->name('products.update');
            Route::patch('/status/{product}', 'updateStatus')->name('products.update.status');
        });
        // Start Product Serials routes
        Route::prefix('serials')->controller(ProductSerialController::class)->group(function () {
            Route::get('/', 'index')->name('products.serials.index');
            Route::get('/branch/{branch_id}', 'indexBarBranch')->name('products.serials.branch.index');
            Route::get('/organization/{organization_id}', 'indexBarOrganization')->name('products.serials.organization.index');
            Route::get('product/{product}', 'indexBerProduct')->name('products.product.serials.index');
            Route::get('/{productSerial}', 'show')->name('products.serials.show');
            Route::post('/', 'store')->name('products.serials.store');
            Route::post('/{productSerial}', 'update')->name('products.serials.update');
            Route::post('/{productSerial}/assign', 'assign')->name('products.serials.assign');
            Route::post('/block/{productSerial}', 'block')->name('products.serials.block');
            Route::delete('/{productSerial}', 'destroy')->name('products.serials.destroy');
        });

        // Start Geo routes
        Route::prefix('geo')->controller(GeoController::class)->group(function () {
            Route::get('cities', 'cities');
            Route::get('countries', 'countries');
            Route::get('states', 'states');
        });

        // Start Cities management routes
        Route::prefix('cities')->controller(CityController::class)->group(function () {
            Route::get('/', 'index')->name('dashboard.cities.index');
            Route::get('/{city}', 'show')->name('dashboard.cities.show');
            Route::post('/', 'store')->name('dashboard.cities.store');
            Route::post('/{city}', 'update')->name('dashboard.cities.update');
        });

        // Start Organizations routes
        Route::prefix('organizations')->controller(OrganizationController::class)->group(function () {
            Route::get('/', 'index')->name('organizations.index');
            Route::get('/biolab-branches', 'biolabBranches')->name('organizations.biolab-branches');
            Route::get('/{organization}', 'show')->name('organizations.show');
            Route::post('/', 'store')->name('organizations.store');
            Route::post('/{organization}', 'update')->name('organizations.update');
            Route::patch('/status/{organization}', 'updateStatus')->name('organizations.update.status');
            Route::delete('/{organization}', 'destroy')->name('organizations.destroy');
            // Start Organizations Branches routes
            Route::prefix('branches')->controller(OrganizationBranchController::class)->group(function () {
                Route::get('/{organization}', 'index')->name('organization.branches.index');
                Route::get('/{branch}/show', 'show')->name('organization.branches.show');
                Route::post('/{organization}', 'store')->name('organization.branches.store');
                Route::post('/{branch}/update', 'update')->name('organization.branches.update');
                Route::patch('/status/{branch}', 'updateStatus')->name('organizations.branches.update.status');
                // Start organizations Customers routes
                Route::prefix('customers')->controller(CustomerController::class)->group(function () {
                    Route::post('/{branch}', 'storeBarBranch')->name('organizations.branches.customer.store');
                    Route::get('/{customer}', 'show')->name('organizations.branches.customer.show');
                    Route::post('/{customer}/update', 'updateBarBranch')->name('organizations.branches.customer.update');
                    Route::post('/{customer}/send-password', 'sendPassword')->name('organizations.branches.customer.sendPassword');
                    Route::delete('/{customer}', 'destroy')->name('organizations.branches.customer.destroy');
                });
            });
        });

        // Start Organization Types routes
        Route::prefix('organization-types')->controller(OrganizationTypeController::class)->group(function () {
            Route::get('/', 'index')->name('organization-types.index');
            Route::post('/', 'store')->name('organization-types.store');
            Route::post('/{organizationType}', 'update')->name('organization-types.update');
            Route::patch('/status/{organizationType}', 'updateStatus')->name('organization-types.update.status');
            Route::delete('/{organizationType}', 'destroy')->name('organization-types.destroy');
        });

        // Received By Options CRUD
        Route::prefix('received-by-options')->controller(ReceivedByOptionController::class)->group(function () {
            Route::get('/', 'index')->name('received-by-options.index');
            Route::post('/', 'store')->name('received-by-options.store');
            Route::put('/{receivedByOption}', 'update')->name('received-by-options.update');
            Route::patch('/{receivedByOption}', 'update');
            Route::delete('/{receivedByOption}', 'destroy')->name('received-by-options.destroy');
        });

        // Sliders CRUD
        Route::prefix('sliders')->controller(SliderController::class)->group(function () {
            Route::get('/', 'index')->name('sliders.index');
            Route::get('/{slider}', 'show')->name('sliders.show');
            Route::post('/', 'store')->name('sliders.store');
            Route::put('/{slider}', 'update')->name('sliders.update');
            Route::patch('/{slider}', 'update');
            Route::patch('/status/{slider}', 'updateStatus')->name('sliders.update.status');
            Route::delete('/{slider}', 'destroy')->name('sliders.destroy');
        });

        // Consolidated Tickets routes (Dashboard)
        Route::prefix('tickets')->group(function () {
            Route::get('/', [TicketsController::class, 'index']);
            Route::get('/{ticket}', [TicketsController::class, 'show']);
            Route::post('/{ticket}/assign', [TicketsController::class, 'assign']);
            Route::post('/{ticket}/transfer', [TicketsController::class, 'transfer']);
            Route::delete('/{ticket}', [TicketsController::class, 'destroy']);

            // Helper routes
            Route::get('/available-engineers/{branchId}', [TicketsController::class, 'availableEngineers']);
            Route::get('/customer-branches/{customerId}', [TicketsController::class, 'customerBranches']);
            Route::get('/filter/customers', [TicketsController::class, 'filterCustomers']);
            Route::get('/filter/products', [TicketsController::class, 'filterProducts']);
            Route::get('/filter/branches', [TicketsController::class, 'filterBranches']);
            Route::get('/filter/engineers', [TicketsController::class, 'filterEngineers']);

            // Timeline (dashboard view uses same endpoint as engineer)
            Route::get('/{ticket}/timeline', [\App\Http\Controllers\Api\V1\MobileApps\Engineers\Tickets\TicketReportsController::class, 'timeline']);

            // Visit PDF download
            Route::get('/{ticket}/visits/{visit}/download', [TicketsController::class, 'downloadVisitReport']);

            // Conversations (dashboard view)
            Route::get('/{ticket}/conversations', [TicketConversationsController::class, 'index']);
            Route::post('/{ticket}/conversations/{conversation}/close', [TicketConversationsController::class, 'close']);
        });

        // Consolidated Reports routes (Dashboard)
        Route::prefix('reports')->group(function () {
            // Overview and KPIs
            Route::get('/overview', [ReportsController::class, 'overview']);
            Route::get('/tickets-over-time', [ReportsController::class, 'ticketsOverTime']);
            Route::get('/awaiting-signature-queue', [ReportsController::class, 'awaitingSignatureQueue']);
            Route::get('/engineer-performance', [ReportsController::class, 'engineerPerformance']);
            Route::get('/branch-workload', [ReportsController::class, 'branchWorkload']);
            Route::get('/customer-maintenance-summary', [ReportsController::class, 'customerMaintenanceSummary']);
            Route::get('/equipment-history', [ReportsController::class, 'equipmentHistory']);
            Route::get('/reject-transfer-analysis', [ReportsController::class, 'rejectTransferAnalysis']);
            Route::get('/sla-compliance', [ReportsController::class, 'slaCompliance']);
            Route::get('/urgent-tickets-performance', [ReportsController::class, 'urgentTicketsPerformance']);
            Route::get('/periodic-coverage', [ReportsController::class, 'periodicCoverage']);
            Route::get('/reports-archive', [ReportsController::class, 'reportsArchive']);
            Route::get('/maintenance-quality', [ReportsController::class, 'maintenanceQuality']);
            Route::get('/timeline-audit', [ReportsController::class, 'timelineAudit']);
            Route::get('/assignment-effectiveness', [ReportsController::class, 'assignmentEffectiveness']);
            Route::get('/customer-satisfaction-proxy', [ReportsController::class, 'customerSatisfactionProxy']);

            // Operational reports module (11 reports, JSON + Excel export)
            Route::controller(OperationalReportsController::class)->group(function () {
                // Report-safe filter options (usable with report-show alone)
                Route::get('/filter-options/branches', 'filterOptionsBranches');
                Route::get('/emergency', 'emergency');
                Route::get('/emergency/export', 'emergencyExport');
                Route::get('/visitforque', 'visitforque');
                Route::get('/visitforque/export', 'visitforqueExport');
                Route::get('/installation', 'installation');
                Route::get('/installation/export', 'installationExport');
                Route::get('/ppm', 'ppm');
                Route::get('/ppm/export', 'ppmExport');
                Route::get('/workshop', 'workshop');
                Route::get('/workshop/export', 'workshopExport');
                Route::get('/bycall', 'bycall');
                Route::get('/bycall/export', 'bycallExport');
                Route::get('/labor-hours', 'laborHours');
                Route::get('/labor-hours/export', 'laborHoursExport');
                Route::get('/accomplished-less-labor', 'accomplishedLessLabor');
                Route::get('/accomplished-less-labor/export', 'accomplishedLessLaborExport');
                Route::get('/unaccomplished', 'unaccomplished');
                Route::get('/unaccomplished/export', 'unaccomplishedExport');
                Route::get('/customer-devices', 'customerDevices');
                Route::get('/customer-devices/export', 'customerDevicesExport');
                Route::get('/customers-data', 'customersData');
                Route::get('/customers-data/export', 'customersDataExport');
                Route::get('/customers-data/{branch}/export', 'customersDataBranchExport');
            });

            // Customer Maintenance Summary & Details. Registered under
            // `customer-maintenance-overview` because the legacy
            // `/customer-maintenance-summary` above is a different report with
            // customers.id semantics and must keep working untouched.
            Route::controller(CustomerMaintenanceOverviewController::class)->group(function () {
                Route::get('/customer-maintenance-overview', 'index');
                Route::get('/customer-maintenance-overview/export', 'export');
                Route::get('/customer-maintenance-overview/{organization}/details', 'details');
                Route::get('/customer-maintenance-overview/{organization}/details/export', 'detailsExport');
            });

            // Manufacturer Maintenance Summary & Details. Summary row per
            // manufacturer of the serviced device, with a per-manufacturer
            // details export behind each row.
            Route::controller(ManufacturerMaintenanceOverviewController::class)->group(function () {
                // Report-safe filter options (usable with report-show alone).
                Route::get('/filter-options/manufacturers', 'filterOptionsManufacturers');
                Route::get('/manufacturer-maintenance-summary', 'index');
                Route::get('/manufacturer-maintenance-summary/export', 'export');
                Route::get('/manufacturer-maintenance-summary/{manufacturer}/details/export', 'detailsExport');
            });

            // Old Reports routes
            Route::prefix('old-reports')->controller(OldReportsController::class)->group(function () {
                Route::get('/visit-tickets', 'VisitTicketsReport');
                Route::get('/visit-tickets/export', 'exportVisitTicketsReport');
                Route::get('/sales-orders', 'salesOrdersReport');
                Route::get('/sales-orders/export', 'exportSalesOrdersReport');
            });
        });

        // Consolidated Equipment History (Dashboard)
        Route::prefix('equipment')->group(function () {
            Route::get('/{serialId}/tickets', [EquipmentHistoryController::class, 'tickets']);
            Route::get('/{serialId}/metrics', [EquipmentHistoryController::class, 'metrics']);
            Route::get('/{serialId}/download-report', [EquipmentHistoryController::class, 'downloadReport']);
            Route::get('/requiring-attention', [EquipmentHistoryController::class, 'requiringAttention']);
            Route::get('/trends', [EquipmentHistoryController::class, 'trends']);
        });

        // Notifications routes
        Route::prefix('notifications')->controller(NotificationsController::class)->group(function () {
            Route::get('/unread', 'unread');
            Route::get('/unread-count', 'unreadCount');
            Route::get('/', 'index');
            Route::post('/{id}/read', 'markAsRead');
            Route::post('/read-all', 'markAllAsRead');
        });
    });
});
