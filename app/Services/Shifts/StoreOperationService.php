<?php

namespace App\Services\Shifts;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Pos\CashierSessionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreOperationService
{
    public function openShift(User $user, float $openingBalance): CashierShift
    {
        try {
            return DB::transaction(function () use ($user, $openingBalance): CashierShift {
                $machine = $this->currentPosMachine();

                $existingShift = CashierShift::query()
                    ->where('pos_machine_id', $machine->id)
                    ->where('status', CashierShift::STATUS_OPEN)
                    ->lockForUpdate()
                    ->first();

                if ($existingShift) {
                    throw ValidationException::withMessages(['opening_balance' => $machine->name.' masih memiliki shift yang berjalan.']);
                }

                return CashierShift::create([
                    'business_id' => $machine->business_id,
                    'location_id' => $machine->location_id,
                    'pos_machine_id' => $machine->id,
                    'user_id' => $user->id,
                    'status' => CashierShift::STATUS_OPEN,
                    'active_machine_key' => 'pos-machine:'.$machine->id,
                    'opening_balance' => $openingBalance,
                    'opened_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if (CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->exists()) {
                throw ValidationException::withMessages(['opening_balance' => 'Mesin POS Utama baru saja dibuka oleh operator lain.']);
            }

            throw $exception;
        }
    }

    public function currentPosMachine(): PosMachine
    {
        $requestMachine = request()->attributes->get('pos_machine');
        if ($requestMachine instanceof PosMachine && $requestMachine->is_active) {
            return $requestMachine;
        }

        $selectedMachineId = session('pos_machine_id');

        if ($selectedMachineId !== null) {
            $machine = PosMachine::query()
                ->whereKey($selectedMachineId)
                ->where('is_active', true)
                ->first();

            if (! $machine) {
                throw ValidationException::withMessages([
                    'pos_machine' => 'Mesin POS tidak lagi aktif. Keluar lalu masuk kembali.',
                ]);
            }

            return $machine;
        }

        return PosMachine::withTrashed()->firstOrCreate(
            ['code' => 'POS1'],
            ['name' => 'POS1', 'is_active' => true],
        );
    }

    /** @param array{type: string, amount: int|float|string, reason: string, client_movement_id?: string, occurred_at?: string} $data */
    public function addMovement(User $user, array $data): CashMovement
    {
        return DB::transaction(function () use ($user, $data): CashMovement {
            $shift = $this->lockOpenShift($user);
            $clientMovementId = $data['client_movement_id'] ?? null;
            if ($clientMovementId !== null) {
                $existing = CashMovement::query()->where('client_movement_id', $clientMovementId)->first();
                if ($existing) {
                    if ((int) $existing->cashier_shift_id !== (int) $shift->id) {
                        throw ValidationException::withMessages(['client_movement_id' => 'Pergerakan kas tidak sesuai dengan Shift ini.']);
                    }

                    return $existing;
                }
            }
            $isCashOut = $data['type'] === CashMovement::TYPE_CASH_OUT;

            if ($isCashOut && (float) $data['amount'] > $shift->expected_balance) {
                throw ValidationException::withMessages([
                    'amount' => 'Kas keluar tidak boleh melebihi saldo kas sistem.',
                ]);
            }

            return CashMovement::create([
                'client_movement_id' => $clientMovementId,
                'cashier_shift_id' => $shift->id,
                'user_id' => $user->id,
                'type' => $data['type'],
                'amount' => $data['amount'],
                'reason' => $data['reason'],
                'occurred_at' => $data['occurred_at'] ?? now(),
            ]);
        });
    }

    public function forceCloseShift(User $actor, CashierShift $shift, string $notes): CashierShift
    {
        return DB::transaction(function () use ($actor, $shift, $notes): CashierShift {
            $locked = CashierShift::query()
                ->whereKey($shift->id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                throw ValidationException::withMessages([
                    'shift' => 'Shift ini sudah tidak berjalan.',
                ]);
            }

            $expected = $locked->expected_balance;
            $locked->update([
                'status' => CashierShift::STATUS_CLOSED,
                'active_machine_key' => null,
                'closing_counted_balance' => $expected,
                'expected_closing_balance' => $expected,
                'difference' => 0,
                'closing_notes' => $notes,
                'closed_at' => now(),
            ]);

            activity()->performedOn($locked)->causedBy($actor)->withProperties([
                'expected_balance' => $expected,
                'force_closed' => true,
            ])->log('Shift dihentikan');

            $locked->loadMissing(['cashier', 'posMachine']);
            $cashier = $locked->cashier;
            $machine = $locked->posMachine;
            if ($cashier instanceof User && $machine instanceof PosMachine) {
                app(CashierSessionService::class)->invalidateOccupants($cashier, $machine);
            }

            return $locked->refresh();
        });
    }

    public function closeShift(User $user, float $countedBalance, ?string $notes, ?string $revision = null, int $width = 32): CashierShift
    {
        return DB::transaction(function () use ($user, $countedBalance, $notes, $revision, $width): CashierShift {
            $shift = $this->lockOpenShift($user);
            $reports = app(ZReportService::class);
            $snapshot = $reports->snapshot($shift);
            if ($revision !== null && ! hash_equals($reports->revision($snapshot), $revision)) {
                throw ValidationException::withMessages(['report_revision' => 'Data Shift berubah. Tinjau kembali Z-Report sebelum menutup Shift.']);
            }
            $expected = $shift->expected_balance;

            if ((int) round($countedBalance - $expected) !== 0 && blank($notes)) {
                throw ValidationException::withMessages([
                    'closing_notes' => 'Isi alasan selisih kas.',
                ]);
            }

            $shift->update([
                'status' => CashierShift::STATUS_CLOSED,
                'active_machine_key' => null,
                'closing_counted_balance' => $countedBalance,
                'expected_closing_balance' => $expected,
                'difference' => $countedBalance - $expected,
                'closing_notes' => $notes,
                'closed_at' => now(),
            ]);
            $shift->forceFill(['z_report' => $reports->render($snapshot, $countedBalance, $notes, $shift->closed_at->toIso8601String(), $width)])->save();

            activity()->performedOn($shift)->causedBy($user)->withProperties([
                'expected_balance' => $expected,
                'counted_balance' => $countedBalance,
                'difference' => $countedBalance - $expected,
            ])->log('Shift ditutup');

            return $shift->refresh();
        });
    }

    private function lockOpenShift(User $user): CashierShift
    {
        $machine = $this->currentPosMachine();
        $query = CashierShift::query()
            ->where('status', CashierShift::STATUS_OPEN)
            ->where('user_id', $user->id)
            ->where('pos_machine_id', $machine->id)
            ->lockForUpdate();
        $shift = $query->first();

        if (! $shift) {
            throw ValidationException::withMessages(['shift' => 'Buka Shift dulu.']);
        }

        return $shift;
    }
}
