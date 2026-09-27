<?php

use App\Models\CashierApiSession;
use App\Models\PosMachine;
use App\Services\Auth\AuthenticationRevocationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    PosMachine::query()
        ->whereNotNull('device_token_hash')
        ->where('device_token_expires_at', '<=', now())
        ->whereHas('shifts', fn ($query) => $query->where('status', 'open'))
        ->each(fn (PosMachine $machine) => app(AuthenticationRevocationService::class)->revokeMachine(
            $machine,
            'Akses perangkat Mesin POS sudah kedaluwarsa.',
        ));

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
})->everyMinute()->name('close-shifts-with-expired-auth')->withoutOverlapping();

Schedule::command('payments:process-mayar-webhook')
    ->everyMinute()
    ->name('process-mayar-webhooks')
    ->withoutOverlapping();
