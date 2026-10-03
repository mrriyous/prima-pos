<?php

use App\Http\Controllers\Api\CashierDeviceController;
use App\Http\Controllers\Webhooks\MayarWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhook/mayar', MayarWebhookController::class)->name('webhooks.mayar');

Route::post('device/assign', [CashierDeviceController::class, 'assignDevice'])->middleware('throttle:10,1');

Route::middleware(['pos.device'])->group(function () {
    Route::get('health', [CashierDeviceController::class, 'health']);
    Route::get('bootstrap', [CashierDeviceController::class, 'bootstrap']);
    Route::get('payment-methods', [CashierDeviceController::class, 'paymentMethods']);
    Route::post('cashier/login', [CashierDeviceController::class, 'login'])->middleware('throttle:10,1');
    Route::post('cashier/sales/sync', [CashierDeviceController::class, 'syncSale']);

    Route::middleware('cashier.api')->prefix('cashier')->group(function () {
        Route::get('products/export', [CashierDeviceController::class, 'exportProducts']);
        Route::get('products/barcodes/export', [CashierDeviceController::class, 'exportProductBarcodes']);
        Route::get('products/search', [CashierDeviceController::class, 'searchProducts']);
        Route::get('products/lookup', [CashierDeviceController::class, 'lookupProduct']);
        Route::get('sales', [CashierDeviceController::class, 'sales']);
        Route::get('invoice-sequence', [CashierDeviceController::class, 'invoiceSequence']);
        Route::post('sales/{sale}/refund', [CashierDeviceController::class, 'refundSale']);
        Route::get('shifts/overview', [CashierDeviceController::class, 'shiftOverview']);
        Route::get('shifts/z-reports', [CashierDeviceController::class, 'zReports']);
        Route::post('shifts/{shift}/z-report-preview', [CashierDeviceController::class, 'zReportPreview']);
        Route::post('shifts/open', [CashierDeviceController::class, 'openShift']);
        Route::post('shifts/{shift}/movements', [CashierDeviceController::class, 'storeShiftMovement']);
        Route::post('shifts/{shift}/close', [CashierDeviceController::class, 'closeShift']);
        Route::get('held-transactions', [CashierDeviceController::class, 'heldTransactions']);
        Route::post('held-transactions', [CashierDeviceController::class, 'storeHeldTransaction']);
        Route::post('held-transactions/{heldTransaction}/recall', [CashierDeviceController::class, 'recallHeldTransaction']);
        Route::post('session/end-for-device-change', [CashierDeviceController::class, 'endSessionForDeviceChange']);
    });
});
