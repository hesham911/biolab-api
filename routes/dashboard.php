<?php

use App\Http\Controllers\Api\Dashboard\Branches\BranchController;
use App\Http\Controllers\Api\Dashboard\Geo\GeoController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Dashboard\Auth\AuthController;
use App\Http\Controllers\Api\Dashboard\Permissions\RoleController;

Route::prefix('dashboard')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgetPassword'])->name('password.email');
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

        //Start Branches routes
        Route::prefix('branches')->controller(BranchController::class)->group(function (){
            Route::get('/','index')->name('branches.index');
            Route::get('/{branch}','show')->name('branches.show');
            Route::post('/','store')->name('branches.store');
            Route::post('/{branch}','update')->name('branches.update');
            Route::patch('{branch}', 'update');
        });

        //Start Geo routes
        Route::prefix('geo')->controller(GeoController::class)->group(function (){
            Route::get('cities','cities');
        });
    });
});


