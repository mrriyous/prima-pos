<?php

namespace App\Services\Business;

use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use App\Support\StoreTimezone;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreSetupService
{
    public function __construct(private SubscriptionService $subscriptions) {}

    /**
     * @param  array{business_name: string, location_name: string, location_code: string, address: string, city: string, zip_code: string, country: string, phone?: string|null, timezone: string}  $data
     */
    public function provision(User $owner, array $data): Business
    {
        $timezone = StoreTimezone::matchClient($data['timezone']);
        if ($timezone === null) {
            throw ValidationException::withMessages([
                'timezone' => 'Pilih WIB, WITA, atau WIT.',
            ]);
        }

        return DB::transaction(function () use ($owner, $data, $timezone): Business {
            $businessName = trim($data['business_name']);
            $business = Business::create([
                'name' => $businessName,
                'slug' => $this->uniqueSlug($businessName),
                'status' => Business::STATUS_ACTIVE,
            ]);
            app(TenantContext::class)->set($business, null, false);

            $location = Location::withoutGlobalScopes()->create([
                'business_id' => $business->id,
                'name' => trim($data['location_name']),
                'code' => $data['location_code'],
                'address' => trim($data['address']),
                'city' => trim($data['city']),
                'zip_code' => trim($data['zip_code']),
                'country' => trim($data['country']),
                'phone' => $this->blankToNull($data['phone'] ?? null),
                'timezone' => $timezone,
                'timezone_offset' => StoreTimezone::offsetMinutes($timezone),
                'is_active' => true,
            ]);
            app(TenantContext::class)->set($business, $location, false);

            $this->subscriptions->startTrial($business);
            BusinessSetting::create([
                'business_id' => $business->id,
                'name' => $business->name,
                'address' => $location->formattedAddress(),
                'phone' => $location->phone,
                'location_code' => $location->code,
            ]);
            InventoryLocation::create([
                'business_id' => $business->id,
                'location_id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'type' => 'store',
                'is_default' => true,
                'is_active' => true,
            ]);
            $this->createDefaultPaymentMethods($business->id);
            PosMachine::create([
                'business_id' => $business->id,
                'location_id' => $location->id,
                'name' => 'Mesin POS 01',
                'code' => 'POS-01',
                'is_active' => true,
            ]);

            $owner->forceFill([
                'business_id' => $business->id,
                'location_id' => $location->id,
                'assigned_to_all_locations' => true,
            ])->save();

            return $business;
        });
    }

    private function uniqueSlug(string $businessName): string
    {
        $slugBase = Str::slug($businessName) ?: 'business';
        $slug = $slugBase;
        $suffix = 2;
        while (Business::withTrashed()->where('slug', $slug)->exists()) {
            $slug = Str::limit($slugBase, 220, '').'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function blankToNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function createDefaultPaymentMethods(int $businessId): void
    {
        foreach ([
            [PaymentMethod::CODE_CASH, 'Tunai', true, 1, []],
            [PaymentMethod::CODE_QRIS, 'QRIS', false, 2, [['key' => 'referensi', 'label' => 'Referensi', 'required' => true]]],
            [PaymentMethod::CODE_TRANSFER, 'Transfer', false, 3, [['key' => 'referensi', 'label' => 'Referensi', 'required' => true]]],
        ] as [$code, $name, $cashDrawer, $sortOrder, $fields]) {
            PaymentMethod::create([
                'business_id' => $businessId,
                'code' => $code,
                'name' => $name,
                'is_system' => true,
                'affects_cash_drawer' => $cashDrawer,
                'is_active' => true,
                'sort_order' => $sortOrder,
                'fields' => $fields,
            ]);
        }
    }
}
