<?php

namespace App\Services\Pos;

use App\Models\CashierApiSession;
use App\Models\CashierShift;
use App\Models\CashierTerminalSession;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashierSessionService
{
    public function assertCanLogin(User $user, PosMachine $machine): void
    {
        $openOnMachine = CashierShift::query()
            ->with('cashier')
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();

        if ($openOnMachine && $openOnMachine->user_id !== $user->id) {
            throw ValidationException::withMessages([
                'pos_machine_code' => 'Mesin POS sedang digunakan. Shift harus ditutup atau dihentikan admin dulu.',
            ]);
        }

        $openForCashier = CashierShift::query()
            ->with('posMachine')
            ->where('user_id', $user->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();

        if ($openForCashier && $openForCashier->pos_machine_id !== $machine->id) {
            $machineName = $openForCashier->posMachine?->name ?? 'mesin lain';
            throw ValidationException::withMessages([
                'username' => 'Akun kasir ini masih memiliki Shift berjalan di '.$machineName.'.',
            ]);
        }
    }

    public function claim(User $user, PosMachine $machine, string $sessionId): void
    {
        DB::transaction(function () use ($user, $machine, $sessionId): void {
            $this->dropOccupants($user, $machine, $sessionId);

            CashierTerminalSession::query()->create([
                'business_id' => $machine->business_id,
                'location_id' => $machine->location_id,
                'user_id' => $user->id,
                'pos_machine_id' => $machine->id,
                'session_id' => $sessionId,
            ]);
        });
    }

    public function release(string $sessionId): void
    {
        CashierTerminalSession::query()->where('session_id', $sessionId)->delete();
    }

    public function invalidateOccupants(User $user, PosMachine $machine): void
    {
        DB::transaction(function () use ($user, $machine): void {
            $this->dropOccupants($user, $machine);
            CashierApiSession::query()
                ->where(function ($query) use ($user, $machine): void {
                    $query->where('user_id', $user->id)
                        ->orWhere('pos_machine_id', $machine->id);
                })
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });
    }

    private function dropOccupants(User $user, PosMachine $machine, ?string $keepSessionId = null): void
    {
        $occupancies = CashierTerminalSession::query()
            ->where(function ($query) use ($user, $machine): void {
                $query->where('user_id', $user->id)
                    ->orWhere('pos_machine_id', $machine->id);
            })
            ->lockForUpdate()
            ->get();

        $userIds = $occupancies->pluck('user_id')->push($user->id)->unique()->all();

        CashierTerminalSession::query()
            ->whereIn('user_id', $userIds)
            ->lockForUpdate()
            ->get();

        CashierTerminalSession::query()
            ->where(function ($query) use ($userIds, $machine): void {
                $query->whereIn('user_id', $userIds)
                    ->orWhere('pos_machine_id', $machine->id);
            })
            ->delete();

        $this->forgetSessions($userIds, $keepSessionId);
    }

    /** @param list<int> $userIds */
    private function forgetSessions(array $userIds, ?string $keepSessionId = null): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return;
        }

        User::query()->whereIn('id', $userIds)->get()->each(function (User $user): void {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        });

        if (config('session.driver') !== 'database') {
            return;
        }

        $query = DB::table(config('session.table', 'sessions'))
            ->whereIn('user_id', $userIds);

        if ($keepSessionId) {
            $query->where('id', '!=', $keepSessionId);
        }

        $query->delete();
    }
}
