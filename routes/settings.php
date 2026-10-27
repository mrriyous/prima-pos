<?php

use App\Http\Controllers\Settings\BackupController;
use App\Http\Controllers\Settings\BusinessSettingsController;
use App\Http\Controllers\Settings\DataImportController;
use App\Http\Controllers\Settings\InventorySettingsController;
use App\Http\Controllers\Settings\PaymentMethodController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SubscriptionController;
use App\Support\Access;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('settings', fn () => Inertia::render('settings/Index'))->name('settings');

    Route::get('settings/inventory', [InventorySettingsController::class, 'edit'])
        ->middleware('can:'.Access::MANAGE_STORE)->name('inventory-settings.edit');
    Route::patch('settings/inventory', [InventorySettingsController::class, 'update'])
        ->middleware('can:'.Access::MANAGE_STORE)->name('inventory-settings.update');

    Route::redirect('settings/profile', '/settings');
    Route::redirect('settings/appearance', '/settings')->name('appearance.edit');

    Route::get('settings/subscription', [SubscriptionController::class, 'edit'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('subscription.edit');
    Route::get('settings/subscription/quote', [SubscriptionController::class, 'quote'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('subscription.quote');
    Route::post('settings/subscription', [SubscriptionController::class, 'checkout'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('subscription.checkout');
    Route::get('settings/subscription/purchase/{transactionNumber}', [SubscriptionController::class, 'purchase'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('subscription.purchase');
    Route::post('settings/subscription/purchase/{transactionNumber}/pay', [SubscriptionController::class, 'pay'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('subscription.purchase.pay');
    Route::get('settings/subscription/purchase/{transactionNumber}/proof', [SubscriptionController::class, 'proof'])
        ->middleware('can:'.Access::MANAGE_STORE)->name('subscription.purchase.proof');
    Route::get('settings/business', [BusinessSettingsController::class, 'edit'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('business.edit');
    Route::redirect('settings/business/lokasi', '/settings/business/locations');
    Route::get('settings/business/locations', [BusinessSettingsController::class, 'locations'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('business.locations');
    Route::patch('settings/business', [BusinessSettingsController::class, 'update'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('business.update');
    Route::get('settings/receipt', [BusinessSettingsController::class, 'receipt'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('receipt.edit');
    Route::patch('settings/receipt', [BusinessSettingsController::class, 'updateReceipt'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('receipt.update');
    Route::get('settings/payment-methods', [PaymentMethodController::class, 'index'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('payment-methods.index');
    Route::post('settings/payment-methods', [PaymentMethodController::class, 'store'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('payment-methods.store');
    Route::put('settings/payment-methods/{payment_method}', [PaymentMethodController::class, 'update'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('payment-methods.update');
    Route::delete('settings/payment-methods/{payment_method}', [PaymentMethodController::class, 'destroy'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('payment-methods.destroy');
    Route::get('settings/backup', [BackupController::class, 'index'])
        ->middleware(['can:'.Access::MANAGE_STORE, RequirePassword::class])
        ->name('backup.index');
    Route::get('settings/backup/download', [BackupController::class, 'download'])
        ->middleware(['can:'.Access::MANAGE_STORE, RequirePassword::class, 'throttle:3,1'])
        ->name('backup.download');
    Route::get('settings/import-data', [DataImportController::class, 'index'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('data-imports.index');
    Route::post('settings/import-data', [DataImportController::class, 'store'])
        ->middleware(['can:'.Access::MANAGE_STORE, 'throttle:10,1'])
        ->name('data-imports.store');
    Route::get('settings/import-data/templates/products', [DataImportController::class, 'productTemplate'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('data-imports.templates.products');
    Route::get('settings/import-data/templates/opening-stock', [DataImportController::class, 'openingStockTemplate'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('data-imports.templates.opening-stock');
});

Route::middleware(['auth', 'verified', 'tenant'])->group(function () {
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
