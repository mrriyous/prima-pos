<?php

use App\Http\Controllers\Api\CashierDeviceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:120,1', 'pos.device'])->group(function () {
    Route::get('health', [CashierDeviceController::class, 'health']);
    Route::post('cashier/login', [CashierDeviceController::class, 'login'])->middleware('throttle:10,1');

    Route::middleware('cashier.api')->prefix('cashier')->group(function () {
        Route::get('products/export', [CashierDeviceController::class, 'exportProducts']);
        Route::get('products/lookup', [CashierDeviceController::class, 'lookupProduct']);
        Route::post('sales/sync', [CashierDeviceController::class, 'syncSale']);
        Route::post('shifts/open', [CashierDeviceController::class, 'openShift']);
        Route::post('shifts/{shift}/close', [CashierDeviceController::class, 'closeShift']);
    });
});
