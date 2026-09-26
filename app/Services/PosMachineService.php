<?php

namespace App\Services;

use App\Models\PosMachine;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosMachineService
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /** @param array{name: string, code: string, location_id?: int} $data */
    public function create(User $actor, array $data): PosMachine
    {
        return DB::transaction(function () use ($actor, $data): PosMachine {
            $this->guardActiveSeatAvailable($actor);

            $machine = PosMachine::create([
                'business_id' => $actor->business_id,
                'location_id' => $data['location_id'] ?? $actor->location_id,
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

    /** @param array{name: string, code: string, location_id?: int} $data */
    public function update(User $actor, PosMachine $machine, array $data): PosMachine
    {
        return DB::transaction(function () use ($actor, $machine, $data): PosMachine {
            $lockedMachine = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);

            $lockedMachine->update([
                'name' => $data['name'],
                'code' => $data['code'],
                'location_id' => $data['location_id'] ?? $lockedMachine->location_id,
                'is_active' => true,
            ]);

            activity()->performedOn($lockedMachine)->causedBy($actor)->withProperties([
                'code' => $lockedMachine->code,
            ])->log('Mesin POS diperbarui');

            return $lockedMachine;
        });
    }

    public function archive(User $actor, PosMachine $machine): void
    {
        DB::transaction(function () use ($actor, $machine): void {
            $lockedMachine = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            app(AuthenticationRevocationService::class)->revokeMachine(
                $lockedMachine,
                'Mesin POS dihapus oleh admin.',
                $actor,
            );

            activity()->performedOn($lockedMachine)->causedBy($actor)->log('Mesin POS diarsipkan');
            $lockedMachine->delete();
        });
    }

    public function maxActiveMachines(): int
    {
        $business = app(TenantContext::class)->business();
        if ($business) {
            return $this->subscriptions->seatLimit($business);
        }

        return (int) config('pos.max_active_pos_machines', 2);
    }

    public function activeCount(): int
    {
        return PosMachine::query()->count();
    }

    public function seatLimitMessage(): string
    {
        $business = app(TenantContext::class)->business();
        if ($business) {
            return $this->subscriptions->seatLimitMessage($business);
        }

        $max = $this->maxActiveMachines();

        return "Paket Anda mencakup {$max} mesin POS aktif. Hubungi developer untuk menambah mesin.";
    }

    public function hasAvailableSeat(): bool
    {
        return $this->activeCount() < $this->maxActiveMachines();
    }

    private function guardActiveSeatAvailable(User $actor): void
    {
        if ($actor->business) {
            $this->subscriptions->assertSeatAvailable($actor->business);

            return;
        }

        if ($this->hasAvailableSeat()) {
            return;
        }

        throw ValidationException::withMessages([
            'code' => $this->seatLimitMessage(),
        ]);
    }
}
