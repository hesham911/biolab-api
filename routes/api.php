<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Dashboard\Phones\PhoneController;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

require __DIR__.'/dashboard.php';

Route::prefix('v1')->group(function () {
    // أنماط القيود العامة
    Route::pattern('owner', '[0-9]+');
    Route::pattern('phone', '[0-9]+');

    // phones nested تحت أي مالك (branch/customer/employee...)
    Route::prefix('{type}/{owner}/phones')
        ->whereIn('type', ['branches', /*'customers','employees'*/]) // ضيف أنواع الموديلات اللي عندك
        ->group(function () {

            // عرض كل الأرقام للمالك
            Route::get('/', [PhoneController::class, 'index'])
                ->name('phones.index');

            // إضافة رقم/أكثر (single أو array)
            Route::post('/', [PhoneController::class, 'store'])
                ->name('phones.store');

            // تحديث رقم محدد
            Route::put('{phone}', [PhoneController::class, 'update'])
                ->name('phones.update');

            // تعيين رقم كأساسي
            Route::post('{phone}/primary', [PhoneController::class, 'setPrimary'])
                ->name('phones.primary');

            // حذف رقم
            Route::delete('{phone}', [PhoneController::class, 'destroy'])
                ->name('phones.destroy');
        });
});