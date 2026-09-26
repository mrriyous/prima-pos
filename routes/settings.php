<?php

use App\Http\Controllers\Settings\BusinessSettingsController;
use App\Http\Controllers\Settings\PaymentMethodController;
use App\Http\Controllers\Settings\PrinterController;
use App\Http\Controllers\Settings\SecurityController;
use App\Models\User;
use App\Support\Access;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::get('settings', function () {
        $user = auth()->user();

        if ($user instanceof User && $user->can(Access::MANAGE_STORE)) {
            return redirect()->route('business.edit');
        }

        return redirect()->route('security.edit');
    })->name('settings');

    Route::redirect('settings/profile', '/settings');
    Route::redirect('settings/appearance', '/settings')->name('appearance.edit');

    Route::get('settings/printer', [PrinterController::class, 'edit'])->name('printer.edit');
    Route::get('settings/business', [BusinessSettingsController::class, 'edit'])
        ->middleware('can:'.Access::MANAGE_STORE)
        ->name('business.edit');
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
