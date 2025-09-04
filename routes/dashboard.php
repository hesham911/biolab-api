<?php

use App\Http\Controllers\Api\Dashboard\Geo\GeoController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Dashboard\Auth\AuthController;
use App\Http\Controllers\Api\Dashboard\Permissions\RoleController;

Route::prefix('dashboard')->group(function () {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('forgot-password', [AuthController::class, 'forgetPassword'])->name('password.email');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('password.update');

    Route::middleware(['auth:sanctum'])->group(function (){
        Route::prefix('roles')->controller(RoleController::class)->group(function (){
            // index
            Route::get('/', 'getAllRoles')->name('roles.index');
            Route::get('/permissions', 'getAllpermissions')->name('roles.index');

            // show
            Route::get('{role}', 'showRole')->name('roles.show');

            // store
            Route::post('/', 'storeRole')->name('roles.store');

            // update
            Route::put('{role}', 'update')->name('roles.update');
            Route::patch('{role}', 'update'); // لو محتاج دعم patch

            // delete
            Route::delete('{role}', 'destroy')->name('roles.destroy');
        });

        Route::prefix('geo')->controller(GeoController::class)->group(function (){
            Route::get('cities','cities');
        });
    });
});


