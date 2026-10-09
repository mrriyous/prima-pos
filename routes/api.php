<?php

use App\Http\Controllers\Api\CashierDeviceController;
use App\Http\Controllers\Api\CashierInventoryController;
use App\Http\Controllers\Api\CashierStockOpnameController;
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
        Route::get('inventory/operations', [CashierInventoryController::class, 'index']);
        Route::get('inventory/products', [CashierInventoryController::class, 'products']);
        Route::post('inventory/receivings', [CashierInventoryController::class, 'receive']);
        Route::get('inventory/receivings/{stockReceiving}', [CashierInventoryController::class, 'showReceiving']);
        Route::put('inventory/receivings/{stockReceiving}', [CashierInventoryController::class, 'updateReceiving']);
        Route::delete('inventory/receivings/{stockReceiving}', [CashierInventoryController::class, 'deleteReceiving']);
        Route::post('inventory/adjustments', [CashierInventoryController::class, 'adjust']);
        Route::get('inventory/adjustments/{stockAdjustment}', [CashierInventoryController::class, 'showAdjustment']);
        Route::put('inventory/adjustments/{stockAdjustment}', [CashierInventoryController::class, 'updateAdjustment']);
        Route::delete('inventory/adjustments/{stockAdjustment}', [CashierInventoryController::class, 'deleteAdjustment']);
        Route::get('inventory/stock-opnames', [CashierStockOpnameController::class, 'index']);
        Route::get('inventory/stock-opnames/{assignment}', [CashierStockOpnameController::class, 'show']);
        Route::post('inventory/stock-opnames/{assignment}/scan', [CashierStockOpnameController::class, 'scan']);
        Route::put('inventory/stock-opnames/{assignment}/items/{assignmentItem}', [CashierStockOpnameController::class, 'setQuantity']);
        Route::post('inventory/stock-opnames/{assignment}/items/{assignmentItem}/exclude', [CashierStockOpnameController::class, 'exclude']);
        Route::post('inventory/stock-opnames/{assignment}/submit', [CashierStockOpnameController::class, 'submit']);
        Route::post('session/end-for-device-change', [CashierDeviceController::class, 'endSessionForDeviceChange']);
    });
});
