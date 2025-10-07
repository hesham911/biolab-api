<?php

use App\Http\Controllers\Api\V1\Dashboard\Admins\AdminsController;
use App\Http\Controllers\Api\V1\Dashboard\Auth\AuthController;
use App\Http\Controllers\Api\V1\Dashboard\Branches\BranchController;
use App\Http\Controllers\Api\V1\Dashboard\Customer\CustomerController;
use App\Http\Controllers\Api\V1\Dashboard\Deliveries\DeliveryController;
use App\Http\Controllers\Api\V1\Dashboard\Engineers\EngineerController;
use App\Http\Controllers\Api\V1\Dashboard\Exhibitions\ExhibitionController;
use App\Http\Controllers\Api\V1\Dashboard\Geo\GeoController;
use App\Http\Controllers\Api\V1\Dashboard\Organizations\OrganizationBranchController;
use App\Http\Controllers\Api\V1\Dashboard\Permissions\RoleController;
use App\Http\Controllers\Api\V1\Dashboard\Products\ProductController;
use App\Http\Controllers\Api\V1\Dashboard\Organizations\OrganizationController;
use App\Http\Controllers\Api\V1\Dashboard\Organizations\OrganizationTypeController;
use App\Http\Controllers\Api\V1\Dashboard\Products\ProductSerialController;
use App\Http\Controllers\Api\V1\Dashboard\Sellers\SellerController;
use App\Http\Controllers\Api\V1\Dashboard\Stockers\StockerController;
use App\Http\Controllers\Api\V1\Dashboard\Tickets\TicketsController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\ReportsController;
use App\Http\Controllers\Api\V1\Dashboard\Reports\EquipmentHistoryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/dashboard')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgetPassword'])->name('password.emails');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.update');

    Route::middleware(['auth:sanctum'])->group(function (){
        //Start Roles routes
        Route::prefix('roles')->controller(RoleController::class)->group(function (){
            Route::get('/', 'getAllRoles')->name('roles.index');
            Route::get('/permissions', 'getAllpermissions')->name('roles.index');
            Route::get('{role}', 'showRole')->name('roles.show');
            Route::post('/', 'storeRole')->name('roles.store');
            Route::put('{role}', 'update')->name('roles.update');
            Route::patch('{role}', 'update'); // لو محتاج دعم patch
        });
        //Start Admins routes
        Route::prefix('admins')->controller(AdminsController::class)->group(function (){
            Route::get('/','index')->name('admins.index');
            Route::get('/{admin}','show')->name('admin.show');
            Route::post('/','store')->name('admin.store');
            Route::post('/{admin}','update')->name('admin.update');
            Route::patch('/status/{admin}', 'updateStatus')->name('admin.update.status');
        });
        //Start Engineers routes
        Route::prefix('engineers')->controller(EngineerController::class)->group(function (){
            Route::get('/','index')->name('engineers.index');
            Route::get('/{engineer}','show')->name('engineers.index');
            Route::post('/','store')->name('engineers.store');
            Route::post('/{engineer}','update')->name('engineers.update');
            Route::post('status/{engineer}','updateStatus')->name('engineers.update');
            Route::post('/{engineer}/send-password','sendPassword')->name('engineers.send-password');
        });

        //Start Deliveries routes
        Route::prefix('deliveries')->controller(DeliveryController::class)->group(function (){
            Route::get('/','index')->name('deliveries.index');
            Route::get('/{delivery}','show')->name('deliveries.index');
            Route::post('/','store')->name('deliveries.store');
            Route::post('/{delivery}','update')->name('deliveries.update');
            Route::post('status/{delivery}','updateStatus')->name('deliveries.update');
            Route::post('/{delivery}/send-password','sendPassword')->name('deliveries.send-password');
        });

        //Start Sellers routes
        Route::prefix('sellers')->controller(SellerController::class)->group(function (){
            Route::get('/','index')->name('sellers.index');
            Route::get('/{seller}','show')->name('sellers.index');
            Route::post('/','store')->name('sellers.store');
            Route::post('/{seller}','update')->name('sellers.update');
            Route::post('status/{seller}','updateStatus')->name('sellers.update');
            Route::post('/{seller}/send-password','sendPassword')->name('sellers.send-password');
        });

        //Start exhibitions routes
        Route::prefix('exhibitions')->controller(ExhibitionController::class)->group(function (){
            Route::get('/','index')->name('exhibitions.index');
            Route::get('/{exhibition}','show')->name('exhibitions.index');
            Route::post('/','store')->name('exhibitions.store');
            Route::post('/{exhibition}','update')->name('exhibitions.update');
            Route::post('status/{exhibition}','updateStatus')->name('exhibitions.update');
            Route::post('/{exhibition}/send-password','sendPassword')->name('exhibitions.send-password');
        });

        //Start stockers routes
        Route::prefix('stockers')->controller(StockerController::class)->group(function (){
            Route::get('/','index')->name('stockers.index');
            Route::get('/{stocker}','show')->name('stockers.index');
            Route::post('/','store')->name('stockers.store');
            Route::post('/{stocker}','update')->name('stockers.update');
            Route::post('status/{stocker}','updateStatus')->name('stockers.update');
            Route::post('/{stocker}/send-password','sendPassword')->name('stockers.send-password');
        });

        //Start Branches routes
        Route::prefix('branches')->controller(BranchController::class)->group(function (){
            Route::get('/','index')->name('branches.index');
            Route::get('/{branch}','show')->name('branches.show');
            Route::post('/','store')->name('branches.store');
            Route::post('/{branch}','update')->name('branches.update');
            Route::patch('{branch}', 'update');
            Route::patch('/status/{branch}', 'updateStatus')->name('branch.update.status');
        });
        //Start Products routes
        Route::prefix('products')->controller(ProductController::class)->group(function (){
            Route::get('/','index')->name('products.index');
            Route::get('/{product}','show')->name('products.show');
            Route::post('/','store')->name('products.store');
            Route::post('/{product}','update')->name('products.update');
            Route::patch('/status/{product}', 'updateStatus')->name('products.update.status');
        });
        //Start Product Serials routes
        Route::prefix('serials')->controller(ProductSerialController::class)->group(function (){
            Route::get('/','index')->name('products.serials.index');
            Route::get('/branch/{branch_id}','indexBarBranch')->name('products.serials.branch.index');
            Route::get('/organization/{organization_id}','indexBarOrganization')->name('products.serials.organization.index');
            Route::get('product/{product}','indexBerProduct')->name('products.product.serials.index');
            Route::get('/{productSerial}','show')->name('products.serials.show');
            Route::post('/','store')->name('products.serials.store');
            Route::post('/{productSerial}','update')->name('products.serials.update');
            Route::post('/block/{productSerial}','block')->name('products.serials.block');
        });

        //Start Geo routes
        Route::prefix('geo')->controller(GeoController::class)->group(function (){
            Route::get('cities','cities');
        });

        // Start Organizations routes
        Route::prefix('organizations')->controller(OrganizationController::class)->group(function (){
            Route::get('/','index')->name('organizations.index');
            Route::get('/{organization}','show')->name('organizations.show');
            Route::post('/','store')->name('organizations.store');
            Route::post('/{organization}','update')->name('organizations.update');
            Route::patch('/status/{organization}', 'updateStatus')->name('organizations.update.status');
            //Start Organizations Branches routes
            Route::prefix('branches')->controller(OrganizationBranchController::class)->group(function (){
                Route::get('/{organization}','index')->name('organization.branches.index');
                Route::get('/{branch}/show','show')->name('organization.branches.show');
                Route::post('/{organization}','store')->name('organization.branches.store');
                Route::post('/{branch}/update','update')->name('organization.branches.update');
                Route::patch('/status/{branch}', 'updateStatus')->name('organizations.branches.update.status');
                //Start organizations Customers routes
                Route::prefix('customers')->controller(CustomerController::class)->group(function (){
                    Route::post('/{branch}','storeBarBranch')->name('organizations.branches.customer.store');
                    Route::get('/{customer}','show')->name('organizations.branches.customer.show');
                    Route::post('/{customer}/update','updateBarBranch')->name('organizations.branches.customer.update');
                    Route::post('/{customer}/send-password','sendPassword')->name('organizations.branches.customer.sendPassword');
                });
            });
        });

        // Start Organization Types routes
        Route::prefix('organization-types')->controller(OrganizationTypeController::class)->group(function (){
            Route::get('/','index')->name('organization-types.index');
            Route::post('/','store')->name('organization-types.store');
            Route::post('/{organizationType}','update')->name('organization-types.update');
            Route::patch('/status/{organizationType}', 'updateStatus')->name('organization-types.update.status');
        });

        // Start Tickets routes
        Route::prefix('tickets')->controller(TicketsController::class)->group(function (){
            Route::get('/','index')->name('tickets.index');
            Route::get('/{ticket}','show')->name('tickets.show');
            Route::post('/{ticket}/assign','assign')->name('tickets.assign');
            Route::post('/{ticket}/transfer','transfer')->name('tickets.transfer');
            Route::get('/available-engineers/{branchId}','availableEngineers')->name('tickets.available-engineers');
            Route::get('/customer-branches/{customerId}','customerBranches')->name('tickets.customer-branches');
        });

        // Start Reports routes
        Route::prefix('reports')->controller(ReportsController::class)->group(function (){
            Route::get('/ticket-metrics','ticketMetrics')->name('reports.ticket-metrics');
            Route::get('/engineer-metrics/{engineerId}','engineerMetrics')->name('reports.engineer-metrics');
            Route::get('/branch-metrics/{branchId}','branchMetrics')->name('reports.branch-metrics');
            Route::get('/dashboard-metrics','dashboardMetrics')->name('reports.dashboard-metrics');
            Route::get('/maintenance-stats','maintenanceStats')->name('reports.maintenance-stats');
            Route::get('/branch-report/{branchId}','downloadBranchReport')->name('reports.branch-report');
            Route::get('/received-by-options','receivedByOptions')->name('reports.received-by-options');
            Route::post('/received-by-options','updateReceivedByOptions')->name('reports.update-received-by-options');
        });

        // Start Equipment History routes
        Route::prefix('equipment')->controller(EquipmentHistoryController::class)->group(function (){
            Route::get('/{serialId}/tickets','tickets')->name('equipment.tickets');
            Route::get('/{serialId}/metrics','metrics')->name('equipment.metrics');
            Route::get('/{serialId}/download-report','downloadReport')->name('equipment.download-report');
            Route::get('/requiring-attention','requiringAttention')->name('equipment.requiring-attention');
            Route::get('/trends','trends')->name('equipment.trends');
        });

    });
});


