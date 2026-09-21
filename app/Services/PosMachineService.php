<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosMachineService
{
    /** @param array{name: string, code: string} $data */
    public function create(User $actor, array $data): PosMachine
    {
        return DB::transaction(function () use ($actor, $data): PosMachine {
            $machine = PosMachine::create([
                'name' => $data['name'],
                'code' => $data['code'],
                'is_active' => true,
            ]);

            activity()->performedOn($machine)->causedBy($actor)->withProperties([
                'code' => $machine->code,
            ])->log('Mesin POS dibuat');

            return $machine;
        });
    }

    /** @param array{name: string, code: string, is_active: bool} $data */
    public function update(User $actor, PosMachine $machine, array $data): PosMachine
    {
        return DB::transaction(function () use ($actor, $machine, $data): PosMachine {
            $lockedMachine = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            $this->guardOpenShift($lockedMachine, $data['is_active']);

            $lockedMachine->update([
                'name' => $data['name'],
                'code' => $data['code'],
                'is_active' => $data['is_active'],
            ]);

            activity()->performedOn($lockedMachine)->causedBy($actor)->withProperties([
                'code' => $lockedMachine->code,
                'is_active' => $lockedMachine->is_active,
            ])->log('Mesin POS diperbarui');

            return $lockedMachine;
        });
    }

    public function archive(User $actor, PosMachine $machine): void
    {
        DB::transaction(function () use ($actor, $machine): void {
            $lockedMachine = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            $this->guardOpenShift($lockedMachine, false);

            activity()->performedOn($lockedMachine)->causedBy($actor)->log('Mesin POS diarsipkan');
            $lockedMachine->delete();
        });
    }

    private function guardOpenShift(PosMachine $machine, bool $willRemainActive): void
    {
        if ($willRemainActive) {
            return;
        }

        if ($machine->shifts()->where('status', CashierShift::STATUS_OPEN)->exists()) {
            throw ValidationException::withMessages([
                'is_active' => 'Tutup shift pada mesin ini sebelum menonaktifkan atau mengarsipkannya.',
            ]);
        }
    }
}
