<?php

namespace App\Support;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;

class TenantContext
{
    private ?Business $business = null;

    private ?Location $location = null;

    private bool $locationScoped = false;

    public function set(Business $business, ?Location $location = null, bool $scopeLocation = true): void
    {
        $this->business = $business;
        $this->location = $location;
        $this->locationScoped = $scopeLocation;
    }

    public function setFromUser(User $user): void
    {
        $business = $user->business;
        if (! $business instanceof Business) {
            return;
        }

        $this->set($business, $user->location, $user->role !== User::ROLE_ADMIN);
    }

    public function business(): ?Business
    {
        return $this->business;
    }

    public function businessId(): ?int
    {
        return $this->business?->getKey();
    }

    public function location(): ?Location
    {
        return $this->location;
    }

    public function locationId(): ?int
    {
        return $this->location?->getKey();
    }

    public function shouldScopeLocation(): bool
    {
        return $this->locationScoped && $this->location !== null;
    }
}
