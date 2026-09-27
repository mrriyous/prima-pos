<?php

namespace App\Services\Auth;

use App\Models\CashierApiSession;
use App\Models\CashierShift;
use App\Models\CashierTerminalSession;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthenticationRevocationService
{
    public function revokeMachine(PosMachine $machine, string $reason, ?User $actor = null): void
    {
        DB::transaction(function () use ($machine, $reason, $actor): void {
            $lockedMachine = PosMachine::withTrashed()->lockForUpdate()->findOrFail($machine->id);
            $shifts = CashierShift::query()
                ->where('pos_machine_id', $lockedMachine->id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->get();

            foreach ($shifts as $shift) {
                $this->closeShift($shift, $reason, $actor);
            }

            CashierApiSession::query()
                ->where('pos_machine_id', $lockedMachine->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $userIds = CashierTerminalSession::query()
                ->where('pos_machine_id', $lockedMachine->id)
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            CashierTerminalSession::query()->where('pos_machine_id', $lockedMachine->id)->delete();
            $this->invalidateWebSessions($userIds);
        });
    }

    public function revokeCashier(User $cashier, string $reason, ?User $actor = null): void
    {
        DB::transaction(function () use ($cashier, $reason, $actor): void {
            $lockedCashier = User::withTrashed()->lockForUpdate()->findOrFail($cashier->id);
            $shifts = CashierShift::query()
                ->where('user_id', $lockedCashier->id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->get();

            foreach ($shifts as $shift) {
                $this->closeShift($shift, $reason, $actor);
            }

            CashierApiSession::query()
                ->where('user_id', $lockedCashier->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            CashierTerminalSession::query()->where('user_id', $lockedCashier->id)->delete();
            $this->invalidateWebSessions([$lockedCashier->id]);
        });
    }

    /**
     * Signs the given cashiers out of one machine without touching their sessions elsewhere.
     *
     * @param  list<int>  $userIds
     */
    public function revokeMachineAccess(PosMachine $machine, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        DB::transaction(function () use ($machine, $userIds): void {
            CashierApiSession::query()
                ->where('pos_machine_id', $machine->id)
                ->whereIn('user_id', $userIds)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            CashierTerminalSession::query()
                ->where('pos_machine_id', $machine->id)
                ->whereIn('user_id', $userIds)
                ->delete();
        });
    }

    private function closeShift(CashierShift $shift, string $reason, ?User $actor): void
    {
        $expected = $shift->expected_balance;
        $shift->update([
            'status' => CashierShift::STATUS_CLOSED,
            'active_machine_key' => null,
            'closing_counted_balance' => $expected,
            'expected_closing_balance' => $expected,
            'difference' => 0,
            'closing_notes' => $reason,
            'closed_at' => now(),
        ]);

        $activity = activity()->performedOn($shift)->withProperties([
            'expected_balance' => $expected,
            'authentication_revoked' => true,
            'reason' => $reason,
        ]);
        if ($actor instanceof User) {
            $activity->causedBy($actor);
        }
        $activity->log('Shift ditutup otomatis');
    }

    /** @param list<int> $userIds */
    private function invalidateWebSessions(array $userIds): void
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        if ($userIds === []) {
            return;
        }

        User::withTrashed()->whereIn('id', $userIds)->get()->each(function (User $user): void {
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        });

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->whereIn('user_id', $userIds)->delete();
        }
    }
}
