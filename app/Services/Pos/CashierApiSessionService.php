<?php

namespace App\Services\Pos;

use App\Models\CashierApiSession;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CashierApiSessionService
{
    /** @return array{session: CashierApiSession, token: string} */
    public function issue(User $user, PosMachine $machine): array
    {
        return DB::transaction(function () use ($user, $machine): array {
            CashierApiSession::query()
                ->where(function ($query) use ($user, $machine): void {
                    $query->where('user_id', $user->id)
                        ->orWhere('pos_machine_id', $machine->id);
                })
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $plainToken = 'pps_'.Str::random(64);
            $session = CashierApiSession::create([
                'business_id' => $machine->business_id,
                'location_id' => $machine->location_id,
                'user_id' => $user->id,
                'pos_machine_id' => $machine->id,
                'token_hash' => hash('sha256', $plainToken),
                'expires_at' => now()->addHours(24),
                'last_used_at' => now(),
            ]);

            return ['session' => $session, 'token' => $plainToken];
        });
    }
}
