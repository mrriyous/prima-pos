<?php

namespace App\Services\Inventory;

use App\Models\Business;
use App\Models\InventoryCostingPolicy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryCostingPolicyService
{
    /** Caller must already be in a transaction and retain this lock through posting. */
    public function lockedCurrent(int $businessId, ?int $userId = null): InventoryCostingPolicy
    {
        Business::query()->whereKey($businessId)->lockForUpdate()->firstOrFail();

        return InventoryCostingPolicy::withoutGlobalScopes()
            ->where('business_id', $businessId)->whereNull('deleted_at')->whereNull('ended_at')
            ->orderByDesc('id')->first()
            ?? InventoryCostingPolicy::create(['business_id' => $businessId, 'method' => 'mav', 'effective_at' => now(), 'created_by' => $userId]);
    }

    public function change(User $user, string $method): InventoryCostingPolicy
    {
        if (! in_array($method, InventoryCostingPolicy::METHODS, true)) {
            throw ValidationException::withMessages(['method' => 'Metode HPP tidak valid.']);
        }

        return DB::transaction(function () use ($user, $method): InventoryCostingPolicy {
            $current = $this->lockedCurrent($user->business_id, $user->id);
            if ($current->method === $method) {
                return $current;
            }
            $effectiveAt = now();
            $current->update(['ended_at' => $effectiveAt]);

            return InventoryCostingPolicy::create(['business_id' => $user->business_id, 'method' => $method, 'effective_at' => $effectiveAt, 'created_by' => $user->id]);
        });
    }
}
