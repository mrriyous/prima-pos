<?php

namespace App\Services;

use App\Models\CashierApiSession;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosDeviceCredentialService
{
    public function rotate(User $actor, PosMachine $machine): string
    {
        return DB::transaction(function () use ($actor, $machine): string {
            $locked = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            $plainToken = 'ppd_'.Str::random(48);

            $locked->update([
                'device_token_hash' => hash('sha256', $plainToken),
                'device_token_hint' => substr($plainToken, -8),
                'device_token_rotated_at' => now(),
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
}
