<?php

use App\Http\Controllers\Api\V1\Dashboard\Admins\AdminsController;
use App\Http\Controllers\Api\V1\Dashboard\Auth\AuthController;
use App\Http\Controllers\Api\V1\Dashboard\Branches\BranchController;
use App\Http\Controllers\Api\V1\Dashboard\Geo\GeoController;
use App\Http\Controllers\Api\V1\Dashboard\Permissions\RoleController;
use App\Http\Controllers\Api\V1\Dashboard\Products\ProductController;
use Illuminate\Support\Facades\Route;

Route::prefix('dashboard')->group(function () {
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

        Route::prefix('admins')->controller(AdminsController::class)->group(function (){
            Route::get('/','index')->name('admins.index');
            Route::get('/{admin}','show')->name('admin.show');
            Route::post('/','store')->name('admin.store');
            Route::post('/{admin}','update')->name('admin.update');
            Route::patch('/status/{admin}', 'updateStatus')->name('admin.update.status');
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

        Route::prefix('products')->controller(ProductController::class)->group(function (){
            Route::get('/','index')->name('products.index');
            Route::get('/{product}','show')->name('products.show');
            Route::post('/','store')->name('products.store');
            Route::post('/{product}','update')->name('products.update');
            Route::patch('{product}', 'update');
            Route::patch('/status/{product}', 'updateStatus')->name('products.update.status');
        });

        //Start Geo routes
        Route::prefix('geo')->controller(GeoController::class)->group(function (){
            Route::get('cities','cities');
        });
    });
});


