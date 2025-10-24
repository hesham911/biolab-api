<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Dashboard\Phones\PhoneController;
use App\Http\Controllers\Api\V1\MobileApps\Sliders\SlidersController;
use App\Http\Controllers\Api\V1\TicketMessagesController;

require __DIR__.'/dashboard.php';
require __DIR__.'/customer.php';
require __DIR__.'/engineer.php';
require __DIR__.'/sale.php';
require __DIR__.'/stock.php';
require __DIR__.'/exhibition.php';
require __DIR__.'/delivery.php';

// Mobile Apps Routes
Route::prefix('v1/sliders')->group(function () {
    Route::get('/', [SlidersController::class, 'index']);
});

// Ticket messages - available to all authenticated users
Route::prefix('v1/tickets')->middleware('auth:sanctum')->group(function () {
    Route::get('/{ticket}/messages', [TicketMessagesController::class, 'index']);
    Route::post('/{ticket}/messages', [TicketMessagesController::class, 'store']);
});