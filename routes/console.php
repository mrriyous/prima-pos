<?php

use App\Models\CashierApiSession;
use App\Services\Auth\AuthenticationRevocationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    CashierApiSession::query()
        ->with('cashier')
        ->whereNull('revoked_at')
        ->where('expires_at', '<=', now())
        ->each(function (CashierApiSession $session): void {
            if ($session->cashier) {
                app(AuthenticationRevocationService::class)->revokeCashier(
                    $session->cashier,
                    'Sesi kasir sudah kedaluwarsa.',
                );
            }
        });
})->everyMinute()->name('close-shifts-with-expired-cashier-sessions')->withoutOverlapping();

Schedule::command('sales:process-stock')
    ->everyMinute()
    ->name('process-sale-stock')
    ->withoutOverlapping();

// Schedule::command('payments:process-mayar-webhook')
//     ->everyMinute()
//     ->name('process-mayar-webhooks')
//     ->withoutOverlapping();
