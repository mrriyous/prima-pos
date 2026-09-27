<?php

namespace App\Services\Pos;

use App\Models\CashierApiSession;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosDeviceCredentialService
{
    public function rotate(User $actor, PosMachine $machine): string
    {
        return DB::transaction(function () use ($actor, $machine): string {
            $locked = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            if ($locked->device_token_hash) {
                app(AuthenticationRevocationService::class)->revokeMachine(
                    $locked,
                    'Akses perangkat Mesin POS diganti oleh admin.',
                    $actor,
                );
            }
            $plainToken = 'ppd_'.Str::random(48);

            $locked->update([
                'device_token_hash' => hash('sha256', $plainToken),
                'device_token_hint' => substr($plainToken, -8),
                'device_installation_hash' => null,
                'device_token_rotated_at' => now(),
                'device_token_expires_at' => now()->addDays((int) config('pos.device_token_lifetime_days', 90)),
                'device_assigned_at' => null,
                'device_last_used_at' => null,
            ]);

            CashierApiSession::query()
                ->where('pos_machine_id', $locked->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            activity()->performedOn($locked)->causedBy($actor)->log('Token perangkat Mesin POS diganti');

            return $plainToken;
        });
    }

    public function revoke(User $actor, PosMachine $machine): void
    {
        DB::transaction(function () use ($actor, $machine): void {
            $locked = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            app(AuthenticationRevocationService::class)->revokeMachine(
                $locked,
                'Akses perangkat Mesin POS dicabut oleh admin.',
                $actor,
            );
            $locked->update([
                'device_token_hash' => null,
                'device_token_hint' => null,
                'device_installation_hash' => null,
                'device_token_expires_at' => null,
                'device_assigned_at' => null,
                'device_last_used_at' => null,
            ]);
            activity()->performedOn($locked)->causedBy($actor)->log('Akses perangkat Mesin POS dicabut');
        });
    }
}
