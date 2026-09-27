<?php

namespace App\Services\Pos;

use App\Models\CashierApiSession;
use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type MachineData array{
 *     name: string, code: string, location_id: int|null, assigned_users_only: bool, user_ids: list<int>
 * }
 */
class PosMachineService
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /** @param MachineData $data */
    public function create(User $actor, array $data): PosMachine
    {
        return DB::transaction(function () use ($actor, $data): PosMachine {
            $this->guardActiveSeatAvailable($actor);

            $locationId = $data['location_id'] ?? $actor->location_id;
            $userIds = $this->assignedUserIds($data, $locationId);

            $machine = PosMachine::create([
                'business_id' => $actor->business_id,
                'location_id' => $locationId,
                'name' => $data['name'],
                'code' => $data['code'],
                'is_active' => true,
                'assigned_users_only' => $data['assigned_users_only'],
            ]);
            $machine->users()->sync($userIds);

            activity()->performedOn($machine)->causedBy($actor)->withProperties([
                'code' => $machine->code,
                'assigned_users_only' => $machine->assigned_users_only,
                'user_ids' => $userIds,
            ])->log('Mesin POS dibuat');

            return $machine;
        });
    }

    /** @param MachineData $data */
    public function update(User $actor, PosMachine $machine, array $data): PosMachine
    {
        return DB::transaction(function () use ($actor, $machine, $data): PosMachine {
            $lockedMachine = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);

            $locationId = $data['location_id'] ?? $lockedMachine->location_id;
            $userIds = $this->assignedUserIds($data, $locationId);
            $revokedUserIds = $this->usersLosingAccess($lockedMachine, $locationId, $data['assigned_users_only'], $userIds);

            $lockedMachine->update([
                'name' => $data['name'],
                'code' => $data['code'],
                'location_id' => $locationId,
                'is_active' => true,
                'assigned_users_only' => $data['assigned_users_only'],
            ]);
            $lockedMachine->users()->sync($userIds);
            app(AuthenticationRevocationService::class)->revokeMachineAccess($lockedMachine, $revokedUserIds);

            activity()->performedOn($lockedMachine)->causedBy($actor)->withProperties([
                'code' => $lockedMachine->code,
                'assigned_users_only' => $lockedMachine->assigned_users_only,
                'user_ids' => $userIds,
                'revoked_user_ids' => $revokedUserIds,
            ])->log('Mesin POS diperbarui');

            return $lockedMachine;
        });
    }

    public function delete(User $actor, PosMachine $machine): void
    {
        DB::transaction(function () use ($actor, $machine): void {
            $lockedMachine = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            app(AuthenticationRevocationService::class)->revokeMachine(
                $lockedMachine,
                'Mesin POS dihapus oleh admin.',
                $actor,
            );

            activity()->performedOn($lockedMachine)->causedBy($actor)->log('Mesin POS dihapus');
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

    /**
     * @param  MachineData  $data
     * @return list<int>
     */
    private function assignedUserIds(array $data, ?int $locationId): array
    {
        if (! $data['assigned_users_only']) {
            return [];
        }

        $userIds = array_values(array_unique($data['user_ids']));
        if ($userIds === []) {
            throw ValidationException::withMessages(['user_ids' => 'Pilih minimal satu kasir yang boleh memakai mesin ini.']);
        }

        $eligibleCount = User::query()
            ->whereKey($userIds)
            ->where('role', User::ROLE_CASHIER)
            ->where('location_id', $locationId)
            ->count();
        if ($eligibleCount !== count($userIds)) {
            throw ValidationException::withMessages(['user_ids' => 'Kasir yang dipilih harus bertugas di lokasi mesin ini.']);
        }

        return $userIds;
    }

    /**
     * Cashiers signed in to the machine who will no longer be allowed on it after the save.
     * A cashier with an open Shift blocks the change: auto-closing would record the system
     * balance as the counted cash and hide any discrepancy.
     *
     * @param  list<int>  $assignedUserIds
     * @return list<int>
     */
    private function usersLosingAccess(PosMachine $machine, ?int $locationId, bool $assignedOnly, array $assignedUserIds): array
    {
        $openShift = CashierShift::query()
            ->with('cashier:id,name')
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();
        $signedInUserIds = CashierApiSession::query()
            ->where('pos_machine_id', $machine->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->pluck('user_id');
        $candidateIds = $signedInUserIds
            ->when($openShift, fn ($ids) => $ids->push($openShift->user_id))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        if ($candidateIds === []) {
            return [];
        }

        $stillAllowedIds = User::query()
            ->whereKey($candidateIds)
            ->where('role', User::ROLE_CASHIER)
            ->where('location_id', $locationId)
            ->when($assignedOnly, fn ($query) => $query->whereKey($assignedUserIds))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $losingIds = array_values(array_diff($candidateIds, $stillAllowedIds));

        if ($openShift && in_array((int) $openShift->user_id, $losingIds, true)) {
            throw ValidationException::withMessages($machine->location_id !== $locationId
                ? ['location_id' => 'Mesin ini masih memiliki Shift berjalan. Tutup Shift dulu sebelum memindahkan lokasi.']
                : ['user_ids' => "{$openShift->cashier->name} masih memiliki Shift berjalan di mesin ini. Tutup Shift dulu sebelum mencabut aksesnya."]);
        }

        return $losingIds;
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
